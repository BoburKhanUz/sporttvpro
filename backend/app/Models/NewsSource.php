<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * RSS manba.
 *
 * Ilgari 63 ta manba `config/news_sources.php` da qattiq yozilgan edi —
 * har bir o'zgarish uchun deploy kerak bo'lardi. Ligalar bilan aynan shu
 * muammo bo'lgan va ular DB'ga ko'chirilgan; manbalar ham shu yo'lda.
 *
 * `FeedParser` massiv bilan ishlashda davom etadi (`toParserArray()`) —
 * shunda xizmat Eloquent'ga bog'lanmaydi va uni testda oddiy massiv bilan
 * chaqirish mumkin.
 */
class NewsSource extends Model
{
    protected $fillable = [
        'name',
        'rss',
        'language',
        'sports_category_id',
        'news_category_id',
        'default_tags',
        'enabled',
        'sort_order',
        'last_checked_at',
        'last_status',
        'last_error',
        'fail_count',
        'last_item_at',
    ];

    protected $casts = [
        'default_tags' => 'array',
        'enabled' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_item_at' => 'datetime',
    ];

    /**
     * Manba necha marta ketma-ket yiqilsa "nosog'lom" deb belgilanadi.
     *
     * BIR MARTA yiqilgani yetarli EMAS: RSS hostlari vaqtincha yiqilib
     * turishi odatiy hol va bir martalik 500 uchun manbani o'chirib
     * qo'ysak, ertasi kuni tiklanganini hech kim sezmasdi.
     * `streams.fail_count` bilan bir xil naqsh.
     */
    public const UNHEALTHY_AFTER = 3;

    /* ── Relations ── */

    public function sportsCategory(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class);
    }

    public function newsCategory(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class);
    }

    /* ── Scopes ── */

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Ketma-ket nosozliklar chegarasidan oshganlar. */
    public function scopeUnhealthy(Builder $query): Builder
    {
        return $query->where('fail_count', '>=', self::UNHEALTHY_AFTER);
    }

    /* ── Accessors ── */

    public function getIsHealthyAttribute(): bool
    {
        return $this->fail_count < self::UNHEALTHY_AFTER;
    }

    /**
     * Oxirgi maqoladan beri necha kun o'tgani.
     *
     * Manba texnik jihatdan 200 qaytarib, lekin oylab yangi maqola
     * bermasligi mumkin — bu ham nosozlik, faqat JIM turadigani.
     * `null` — hali hech qachon maqola kelmagan.
     */
    public function getStaleDaysAttribute(): ?int
    {
        if ($this->last_item_at === null) {
            return null;
        }

        // `(int)` ATAYLAB: Carbon 3 da `diffInDays()` FLOAT qaytaradi
        // (masalan 0.23), oshkor o'girmasak PHP 8.3 "Implicit conversion
        // from float ... loses precision" deb ogohlantiradi va production
        // loglarini shu bilan to'ldiradi. `floor` — yarim kunni to'liq kun
        // deb ko'rsatmaslik uchun.
        return (int) floor($this->last_item_at->diffInDays(now()));
    }

    /* ── FeedParser bilan ko'prik ── */

    /**
     * `FeedParser` kutadigan massiv.
     *
     * NEGA MODELNI O'ZINI UZATMAYMIZ: `FeedParser` Eloquent'ga
     * bog'lanmasligi kerak — uni testda oddiy massiv bilan chaqirish
     * mumkin bo'lsin va config'dan DB'ga ko'chish xizmat kodiga umuman
     * tegmasin. Kalitlar ESKI config shakli bilan bir xil.
     *
     * @return array<string, mixed>
     */
    public function toParserArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'rss' => $this->rss,
            'language' => $this->language,
            'sports_category_id' => $this->sports_category_id,
            'news_category_id' => $this->news_category_id,
            'default_tags' => $this->default_tags ?? [],
            'enabled' => $this->enabled,
        ];
    }
}
