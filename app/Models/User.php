<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'avatar',
        'bio',
        'status',
        'is_admin',
        'last_active_at',
        'banned_at',
        'ban_reason',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'last_active_at' => 'datetime',
            'banned_at' => 'datetime',
        ];
    }

    /* ── Relations ── */

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    /* ── Role helpers ── */

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }

    public function hasAnyRole(string ...$slugs): bool
    {
        return $this->roles->whereIn('slug', $slugs)->isNotEmpty();
    }

    public function assignRole(string ...$slugs): void
    {
        $ids = Role::whereIn('slug', $slugs)->pluck('id');
        $this->roles()->syncWithoutDetaching($ids);
    }

    public function removeRole(string ...$slugs): void
    {
        $ids = Role::whereIn('slug', $slugs)->pluck('id');
        $this->roles()->detach($ids);
    }

    /* ── Permission helpers ── */

    public function hasPermission(string $slug): bool
    {
        return $this->roles->flatMap->permissions->contains('slug', $slug);
    }

    public function hasAnyPermission(string ...$slugs): bool
    {
        return $this->roles->flatMap->permissions->whereIn('slug', $slugs)->isNotEmpty();
    }

    public function getAllPermissions(): Collection
    {
        return $this->roles->flatMap->permissions->unique('id');
    }

    /* ── Status helpers ── */

    public function isAdmin(): bool
    {
        // Check is_admin column (legacy)
        if (! empty($this->attributes['is_admin'])) {
            return true;
        }

        // Check role (new system) — safely handle missing tables
        try {
            return $this->hasRole('admin');
        } catch (\Exception $e) {
            return false;
        }
    }

    public function isModerator(): bool
    {
        return $this->hasAnyRole('admin', 'moderator');
    }

    public function isBanned(): bool
    {
        // Ikkala belgi ham: admin formasi `status` ni 'active' ga qaytarishi
        // mumkin, lekin ban faqat unban() bilan yechiladi.
        return $this->status === 'banned' || $this->banned_at !== null;
    }

    /**
     * Panelga kira olmaydigan foydalanuvchi. Faqat aniq belgilar to'sadi:
     * notanish yoki bo'sh status adminni o'z panelidan qulflab qo'ymasin.
     */
    public function isBlocked(): bool
    {
        return $this->isBanned() || $this->status === 'inactive';
    }

    /** isBlocked() ning SQL dagi teskarisi — ikkalasi birga o'zgarsin. */
    public function scopeNotBlocked(Builder $query): void
    {
        // whereNull alohida: SQL da `NULL NOT IN (...)` rost emas.
        $query->whereNull('banned_at')->where(fn (Builder $q) => $q
            ->whereNull('status')
            ->orWhereNotIn('status', ['inactive', 'banned']));
    }

    /** Hozir panelga kira oladiganlar. Adminlik ikki manbadan: ustun yoki rol. */
    public function scopeActiveAdmins(Builder $query): void
    {
        $query->notBlocked()->where(fn (Builder $q) => $q
            ->where('is_admin', true)
            ->orWhereHas('roles', fn (Builder $r) => $r->where('slug', 'admin')));
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function ban(?string $reason = null): void
    {
        $this->update([
            'status' => 'banned',
            'banned_at' => now(),
            'ban_reason' => $reason,
        ]);
    }

    public function unban(): void
    {
        $this->update([
            'status' => 'active',
            'banned_at' => null,
            'ban_reason' => null,
        ]);
    }
}
