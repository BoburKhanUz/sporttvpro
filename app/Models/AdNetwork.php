<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdNetwork extends Model
{
    protected $fillable = [
        'name',
        'network_name',
        'country_codes',
        'is_fallback',
        'is_active',
        'priority',
        'starts_at',
        'ends_at',
        'rpm_estimate',
        'notes',
    ];

    protected $casts = [
        'country_codes' => 'array',
        'is_fallback'   => 'boolean',
        'is_active'     => 'boolean',
        'priority'      => 'integer',
        'starts_at'     => 'datetime',
        'ends_at'       => 'datetime',
        'rpm_estimate'  => 'decimal:4',
    ];

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            });
    }

    public function scopeForCountry($query, ?string $countryCode)
    {
        return $query->where(function ($q) use ($countryCode) {
            if ($countryCode) {
                $q->whereJsonContains('country_codes', strtoupper($countryCode))
                  ->orWhere('is_fallback', true)
                  ->orWhereNull('country_codes');
            } else {
                $q->where('is_fallback', true)
                  ->orWhereNull('country_codes');
            }
        });
    }

    /* ── Relations ── */

    public function placements(): HasMany
    {
        return $this->hasMany(AdPlacement::class);
    }

    public function slots(): BelongsToMany
    {
        return $this->belongsToMany(AdSlot::class, 'ad_placements')
            ->withPivot(['ad_code', 'is_active', 'id'])
            ->withTimestamps();
    }

    /* ── Helpers ── */

    public function getTypeDisplayNameAttribute(): string
    {
        return $this->network_name;
    }

    public function getCountriesLabelAttribute(): string
    {
        if ($this->is_fallback) {
            return '🛡️ Fallback';
        }

        if (empty($this->country_codes)) {
            return '🌍 Barcha davlatlar';
        }

        return implode(', ', $this->country_codes);
    }

    /**
     * Check if this network targets a specific country.
     */
    public function targetsCountry(string $countryCode): bool
    {
        if ($this->is_fallback || empty($this->country_codes)) {
            return true;
        }

        return in_array(strtoupper($countryCode), $this->country_codes, true);
    }
}
