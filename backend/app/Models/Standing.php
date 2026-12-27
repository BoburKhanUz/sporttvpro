<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Standing extends Model
{
    protected $fillable = [
        'league_id',
        'team_id',
        'season',
        'group',
        'position',
        'played',
        'won',
        'drawn',
        'lost',
        'ot_lost',
        'goals_for',
        'goals_against',
        'goal_diff',
        'points',
        'form',
        'note',
        'source',
        'synced_at',
    ];

    protected $casts = [
        'position' => 'integer',
        'played' => 'integer',
        'won' => 'integer',
        'drawn' => 'integer',
        'lost' => 'integer',
        'ot_lost' => 'integer',
        'goals_for' => 'integer',
        'goals_against' => 'integer',
        'goal_diff' => 'integer',
        'points' => 'integer',
        'synced_at' => 'datetime',
    ];

    /* ── Scopes ── */

    public function scopeForSeason($query, string $season)
    {
        return $query->where('season', $season);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('group')->orderBy('position');
    }

    /* ── Relations ── */

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /* ── Accessors ── */

    /**
     * G'alaba foizi: "86.7%". Durang yarim g'alaba hisoblanadi (NFL qoidasi).
     */
    public function getWinPercentAttribute(): string
    {
        $games = $this->won + $this->drawn + $this->lost;

        return number_format($games ? ($this->won + $this->drawn / 2) / $games * 100 : 0, 1).'%';
    }

    /**
     * "WWDLW" → ['W','W','D','L','W'] — view'da rangli nuqtalar uchun.
     */
    public function getFormArrayAttribute(): array
    {
        if (blank($this->form)) {
            return [];
        }

        return array_values(array_filter(
            str_split(Str::upper($this->form)),
            fn (string $char) => in_array($char, ['W', 'D', 'L'], true),
        ));
    }

    /**
     * note matnidan zona aniqlanadi — jadvalda rangli chap chegara uchun.
     * 'promotion' | 'relegation' | null
     */
    public function getZoneAttribute(): ?string
    {
        if (blank($this->note)) {
            return null;
        }

        $note = Str::lower($this->note);

        // Relegation avval tekshiriladi: "Relegation Play-off" ham promotion
        // kalit so'zlariga tushib ketmasligi uchun.
        foreach (['relegation', 'relegated', 'demoted'] as $needle) {
            if (str_contains($note, $needle)) {
                return 'relegation';
            }
        }

        $promotionNeedles = [
            'champions league',
            'europa',
            'conference',
            'promotion',
            'promoted',
            'qualification',
            'playoff',
            'play-off',
            'clinched',
        ];

        foreach ($promotionNeedles as $needle) {
            if (str_contains($note, $needle)) {
                return 'promotion';
            }
        }

        return null;
    }
}
