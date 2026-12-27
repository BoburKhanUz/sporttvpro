<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Channel extends Model
{
    protected $fillable = [
        'sports_category_id',
        'slug',
        'name',
        'logo_path',
        'description',
        'country_code',
        'country_name',
        'broadcast_language',
        'is_active',
        'is_featured',
        'priority',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'priority' => 'integer',
    ];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (Channel $channel) {
            if (empty($channel->slug)) {
                $channel->slug = static::generateUniqueSlug($channel->name);
            }
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $original = $slug;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $original.'-'.$i++;
        }

        return $slug;
    }

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Ro'yxatlar uchun: oqimsiz kanal chiqmaydi (sahifasi 404), hamma oqimi
     * o'lgani esa oxirida turadi. `is_online` — kamida bitta sog'lom oqim bor.
     */
    public function scopeWatchable($query)
    {
        return $query->active()
            ->whereHas('activeStreams')
            ->withExists(['activeStreams as is_online' => fn ($q) => $q->where('health_status', 1)])
            ->orderByDesc('is_online')
            ->orderByDesc('priority')
            ->orderBy('name');
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function streams(): HasMany
    {
        return $this->hasMany(Stream::class)->orderBy('priority');
    }

    public function activeStreams(): HasMany
    {
        return $this->streams()->where('is_active', true);
    }

    /* ── Helpers ── */

    /**
     * Pleyerga beriladigan oqimlar, ijro tartibida.
     *
     * Salomatlik BARCHA kanallar bo'ylab birga hisoblanadi: asosiy kanal o'lik,
     * boshqasi sog'lom bo'lsa, o'lik oqim umuman chiqmaydi. Sog'lomi hech
     * qayerda bo'lmasa hammasi qaytadi — tekshiruv yanglishgan bo'lishi mumkin.
     *
     * `activeStreams` oldindan yuklangan bo'lishi shart.
     *
     * @param  iterable<Channel|null>  $channels  ustuvorlik tartibida
     * @return Collection<int, Stream>
     */
    public static function playableStreamsAcross(iterable $channels): Collection
    {
        $streams = collect($channels)
            ->filter()
            ->flatMap(fn (Channel $channel) => $channel->activeStreams->sortBy([
                ['is_primary', 'desc'],
                ['priority', 'asc'],
                ['id', 'asc'],
            ]))
            ->values();

        $healthy = $streams->where('health_status', 1)->values();

        return $healthy->isNotEmpty() ? $healthy : $streams;
    }

    /** @return Collection<int, Stream> */
    public function playableStreams(): Collection
    {
        return static::playableStreamsAcross([$this]);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return match (true) {
            str_starts_with($this->logo_path, 'http') => $this->logo_path,
            // Repodagi logolar; admin yuklaganlari `storage` da
            str_starts_with($this->logo_path, 'images/') => asset($this->logo_path),
            default => asset('storage/'.$this->logo_path),
        };
    }
}
