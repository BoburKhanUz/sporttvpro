<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class SportMatch extends Model
{
    protected $table = 'matches';

    protected $fillable = [
        'external_id',
        'external_source',
        'sports_category_id',
        'channel_id',
        'slug',
        'home_team',
        'away_team',
        'home_team_logo',
        'away_team_logo',
        'league',
        'league_logo',
        'venue',
        'kickoff_at',
        'status',
        'score',
        'description',
        'meta_title',
        'meta_description',
        'is_featured',
    ];

    protected $casts = [
        'kickoff_at' => 'datetime',
        'is_featured' => 'boolean',
    ];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (self $match) {
            if (empty($match->slug)) {
                $match->slug = static::generateUniqueSlug($match);
            }
        });
    }

    public static function generateUniqueSlug(self $match): string
    {
        $base = Str::slug("{$match->home_team}-vs-{$match->away_team}-live-stream");
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /* ── Scopes ── */

    public function scopeLive($query)
    {
        return $query->where('status', 'live');
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', 'scheduled')
            ->where('kickoff_at', '>', now());
    }

    public function scopeToday($query)
    {
        return $query->whereDate('kickoff_at', today());
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['scheduled', 'live']);
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function primaryChannel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'channel_match', 'match_id', 'channel_id');
    }

    /* ── Helpers ── */

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'live' => ['label' => 'LIVE', 'class' => 'bg-red-600/20 text-red-400'],
            'scheduled' => ['label' => 'Upcoming', 'class' => 'bg-blue-600/20 text-blue-400'],
            'finished' => ['label' => 'Finished', 'class' => 'bg-slate-600/20 text-slate-400'],
            'postponed' => ['label' => 'Postponed', 'class' => 'bg-amber-600/20 text-amber-400'],
            'cancelled' => ['label' => 'Cancelled', 'class' => 'bg-red-600/20 text-red-400'],
            default => ['label' => ucfirst($this->status), 'class' => 'bg-slate-600/20 text-slate-400'],
        };
    }

    public function getHomeTeamLogoUrlAttribute(): ?string
    {
        if (! $this->home_team_logo) return null;
        return str_starts_with($this->home_team_logo, 'http')
            ? $this->home_team_logo
            : asset('storage/' . $this->home_team_logo);
    }

    public function getAwayTeamLogoUrlAttribute(): ?string
    {
        if (! $this->away_team_logo) return null;
        return str_starts_with($this->away_team_logo, 'http')
            ? $this->away_team_logo
            : asset('storage/' . $this->away_team_logo);
    }
}
