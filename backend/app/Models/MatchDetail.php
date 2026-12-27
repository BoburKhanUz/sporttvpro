<?php

namespace App\Models;

use App\Services\SportsData\DTO\MatchDetailData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O'yinning batafsil ma'lumoti — sostav, forma, H2H, voqealar.
 *
 * `matches` dan alohida saqlanadi, chunki hajmi katta (bitta o'yin uchun
 * ~40 KB JSON) va faqat match sahifasida kerak. Sabab migratsiya izohida.
 */
class MatchDetail extends Model
{
    protected $fillable = [
        'match_id',
        'lineups',
        'last_five_games',
        'h2h',
        'events',
        'broadcasts',
        'standings',
        'odds',
        'source',
        'synced_at',
    ];

    protected $casts = [
        'lineups' => 'array',
        'last_five_games' => 'array',
        'h2h' => 'array',
        'events' => 'array',
        'broadcasts' => 'array',
        'standings' => 'array',
        'odds' => 'array',
        'synced_at' => 'datetime',
    ];

    /* ── Relations ── */

    public function match(): BelongsTo
    {
        return $this->belongsTo(SportMatch::class, 'match_id');
    }

    /* ── Scopes ── */

    /** Belgilangan daqiqadan ko'proq vaqt oldin yangilangan (eskirgan) yozuvlar. */
    public function scopeStale($query, int $minutes)
    {
        return $query->where(fn ($q) => $q->whereNull('synced_at')
            ->orWhere('synced_at', '<', now()->subMinutes($minutes))
        );
    }

    /* ── DTO bilan ko'prik ── */

    /** Saqlangan ustunlardan DTO yasaydi (view'lar DTO bilan ishlaydi). */
    public function toData(): MatchDetailData
    {
        return MatchDetailData::fromArray([
            'lineups' => $this->lineups ?? [],
            'last_five_games' => $this->last_five_games ?? [],
            'h2h' => $this->h2h ?? [],
            'events' => $this->events ?? [],
            'broadcasts' => $this->broadcasts ?? [],
            'standings' => $this->standings ?? [],
            'odds' => $this->odds,
        ]);
    }

    /**
     * DTO dan ustun qiymatlarini yasaydi — upsert uchun.
     *
     * @return array<string, mixed>
     */
    public static function columnsFrom(MatchDetailData $data, string $source): array
    {
        return array_merge($data->toArray(), [
            'source' => $source,
            'synced_at' => now(),
        ]);
    }
}
