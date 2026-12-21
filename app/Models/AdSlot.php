<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdSlot extends Model
{
    protected $fillable = [
        'key',
        'name',
        'description',
        'type',
        'max_width',
        'max_height',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'max_width'  => 'integer',
        'max_height' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * Predefined slot keys used in templates.
     */
    public const SLOTS = [
        'header_banner' => 'Header Banner',
        'footer_banner' => 'Footer Banner',
        'sidebar_ad'    => 'Sidebar',
        'player_below'  => 'Below Player',
        'in_article'    => 'In-Article',
        'home_mid'      => 'Home Page Mid',
    ];

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /* ── Relations ── */

    public function placements(): HasMany
    {
        return $this->hasMany(AdPlacement::class);
    }

    public function networks(): BelongsToMany
    {
        return $this->belongsToMany(AdNetwork::class, 'ad_placements')
            ->withPivot(['ad_code', 'is_active', 'id'])
            ->withTimestamps();
    }
}
