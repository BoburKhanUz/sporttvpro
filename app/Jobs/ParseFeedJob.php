<?php

namespace App\Jobs;

use App\Services\News\FeedParser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

/**
 * BITTA RSS manbani o'qiydi.
 *
 * ──────────────────── NEGA BU JOB BOR ────────────────────
 * `news:parse` 63 ta manbani KETMA-KET aylanib chiqardi. Har manba uchun:
 * RSS so'rovi + 5 tagacha maqolaning to'liq HTML'i. Eng yomon holatda
 * ~106 daqiqa, cron oynasi esa 30 daqiqa — ya'ni `withoutOverlapping()`
 * keyingi yurishlarni JIMGINA o'tkazib yuborardi. Nosozlik emas, shunchaki
 * yangiliklar kelmay qolardi va buni hech kim sezmasdi.
 *
 * Endi dispatcher har manba uchun alohida job tashlaydi. Worker'lar
 * parallel ishlaydi, sekin manba boshqalarini to'smaydi, va bitta manba
 * yiqilsa qolgan 62 tasi baribir o'qiladi.
 *
 * ──────────────────── USTMA-UST TUSHISH ────────────────────
 * `WithoutOverlapping` MANBA bo'yicha: bitta manba bir vaqtda faqat bitta
 * worker'da ishlanadi. Aks holda ikki yurish ustma-ust tushib, bir xil
 * maqola uchun ikki marta tashqi so'rov yuborilardi (dublikat yozuv
 * bo'lmasdi — `source_url` tekshiriladi — lekin trafik bekorga ketardi).
 */
class ParseFeedJob implements ShouldQueue
{
    use Queueable;

    /**
     * Uchta urinish: RSS hostlari vaqtincha yiqilib turishi odatiy hol.
     */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    /**
     * Bitta manba = 1 RSS + 5 tagacha maqola so'rovi. Har biri
     * `news_sources.fetch_timeout` (sukut 20s) bo'lishi mumkin, ya'ni eng
     * yomon holatda ~2 daqiqa. Zaxira bilan 300s.
     */
    public int $timeout = 300;

    /**
     * @param  array<string, mixed>  $source  config('news_sources.sources') qatori
     */
    public function __construct(public array $source) {}

    /**
     * Qulf kaliti manba NOMI bo'yicha — `$this->source` butun massiv
     * bo'lgani uchun uni kalit sifatida ishlatib bo'lmaydi.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        $name = (string) ($this->source['name'] ?? 'unknown');

        return [
            (new WithoutOverlapping('news.feed.'.md5($name)))
                // Worker o'lsa qulf abadiy qolib ketmasin.
                ->expireAfter(600)
                // Band bo'lsa kutib o'tirmaymiz — keyingi cron yurishi oladi.
                ->dontRelease(),
        ];
    }

    public function handle(FeedParser $parser): void
    {
        $name = (string) ($this->source['name'] ?? 'unknown');

        $stats = $parser->parse($this->source);

        // Bo'sh RSS — bu NOSOZLIK bo'lishi mumkin (manba URL o'zgargan,
        // sayt bloklagan). Jim qolmaymiz: `news:check-sources` buyrug'i
        // va loglar shu yozuvga tayanadi.
        if ($stats['rss_empty']) {
            Log::warning('news:parse — manba bo\'sh yoki o\'qilmadi', [
                'source' => $name,
                'rss' => $this->source['rss'] ?? null,
            ]);

            return;
        }

        Log::info('news:parse — manba o\'qildi', [
            'source' => $name,
            'saved' => $stats['saved'],
            'duplicate' => $stats['duplicate'],
            'too_short' => $stats['too_short'],
            'failed' => $stats['failed'],
        ]);
    }

    /**
     * Qayta urinishlar tugaganda. Bitta manbaning yiqilishi butun
     * yangilik oqimini to'xtatmaydi, lekin ko'rinmay ham qolmasligi kerak.
     */
    public function failed(?\Throwable $e): void
    {
        Log::error('ParseFeedJob — manba o\'qilmadi, urinishlar tugadi', [
            'source' => $this->source['name'] ?? 'unknown',
            'rss' => $this->source['rss'] ?? null,
            'error' => $e?->getMessage(),
        ]);
    }
}
