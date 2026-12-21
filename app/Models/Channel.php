<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
            $slug = $original . '-' . $i++;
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

    public function getPrimaryStreamAttribute(): ?Stream
    {
        return $this->activeStreams
            ->sortByDesc('is_primary')
            ->sortBy('priority')
            ->first();
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? asset('storage/' . $this->logo_path) : null;
    }
}
