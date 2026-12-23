<?php

namespace App\Models;

use Database\Factories\LeagueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class League extends Model
{
    /** @use HasFactory<LeagueFactory> */
    use HasFactory;

    protected $fillable = [
        'external_id',
        'sports_category_id',
        'slug',
        'name',
        'short_name',
        'aliases',
        'country_code',
        'logo',
        'current_season',
        'provider',
        'provider_code',
        'tiebreakers',
        'has_standings',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        // `teams.aliases` bilan bir xil shakl — qidirish mantig'i ham bir xil.
        'aliases' => 'array',
        'tiebreakers' => 'array',
        'has_standings' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (self $league) {
            if (empty($league->slug)) {
                $league->slug = static::generateUniqueSlug($league->name);
            }
        });
    }

    /**
     * DIQQAT: bu yerda atayin `name` xom qiymati ishlatiladi.
     * SportsCategory'da `name` accessor'i __() orqali tarjima qiladi va slug
     * joriy tildan yasalib ketadi — League'da bunday accessor YO'Q, shuning
     * uchun slug har doim bir xil (tildan mustaqil) chiqadi.
     */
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

    public function scopeWithStandings($query)
    {
        return $query->where('has_standings', true);
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(SportMatch::class, 'league_id');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(Standing::class, 'league_id');
    }

    /* ── Helpers ── */

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        // Provider'dan kelgan logo to'liq URL bo'lishi mumkin
        return str_starts_with($this->logo, 'http')
            ? $this->logo
            : asset('storage/'.$this->logo);
    }
}
