<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Claude Batch API topshirig'i.
 *
 * Batch asinxron: yuborilgach id qaytadi, natija keyinroq (odatda 1 soat
 * ichida, kafolat 24 soat) tayyor bo'ladi. Shuning uchun topshiriq diskda
 * saqlanadi — konteyner qayta ishga tushsa ham yuborilgan (puli to'langan)
 * batch yo'qolmasin.
 */
class TranslationBatch extends Model
{
    protected $fillable = [
        'external_id',
        'processing_status',
        'status',
        'import_map',
        'model',
        'request_count',
        'succeeded_count',
        'errored_count',
        'error_message',
        'submitted_at',
        'polled_at',
        'completed_at',
        'expires_at',
    ];

    protected $casts = [
        'import_map' => 'array',
        'submitted_at' => 'datetime',
        'polled_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /** Bizning holatlar. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    /** Claude tomonidagi yakuniy holat. */
    public const PROCESSING_ENDED = 'ended';

    /* ── Scopes ── */

    /** Hali natijasi yig'ilmagan topshiriqlar. */
    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Claude tomonidan o'chirilgan (29 kundan eski) topshiriqlar — poll
     * qilish bekor.
     */
    public function scopeStale(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')->where('expires_at', '<', now());
    }

    /* ── Helpers ── */

    /** `custom_id` bo'yicha `news_imports.id`. */
    public function importIdFor(string $customId): ?int
    {
        $id = ($this->import_map ?? [])[$customId] ?? null;

        return $id === null ? null : (int) $id;
    }

    /** Topshiriqdagi barcha import id'lari. */
    public function importIds(): array
    {
        return array_values(array_map('intval', $this->import_map ?? []));
    }

    /**
     * `news_imports.id` dan `custom_id`.
     *
     * Batch javobi faqat `custom_id` ni qaytaradi, shuning uchun format
     * barqaror bo'lishi SHART — prefiks o'zgarsa eski, hali yig'ilmagan
     * batch'lar xaritasi buziladi.
     */
    public static function customIdFor(int $importId): string
    {
        return 'import-'.$importId;
    }
}
