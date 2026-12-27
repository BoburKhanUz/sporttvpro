<?php

namespace App\Console\Commands;

use App\Models\NewsSource;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * RSS manbalarning salomatligini tekshiradi.
 *
 * ──────────────────── NEGA NATIJA ENDI SAQLANADI ────────────────────
 * Bu buyruq 63 ta URL ni tekshirar, lekin natijani HECH QAYERGA
 * YOZMASDI — faqat konsolga chiqarardi. Ustiga-ustak u umuman schedule
 * QILINMAGAN edi. Ya'ni manba URL'i o'zgarsa yoki sayt bizni bloklasa,
 * buni faqat kimdir qo'lda tekshirgandagina bilardik.
 *
 * Endi natija `news_sources` jadvaliga yoziladi (last_checked_at,
 * last_status, last_error, fail_count) va admin panelda ko'rinadi.
 * Buyruq haftada bir marta avtomatik yuradi (routes/console.php).
 *
 * `fail_count` — `streams` jadvalidagi bilan bir xil naqsh: manba BIR
 * MARTA yiqilgani uchun nosog'lom deb belgilanmaydi (RSS hostlari
 * vaqtincha yiqilib turishi odatiy hol), faqat ketma-ket nosozliklardan
 * keyin.
 */
class CheckNewsSourcesCommand extends Command
{
    protected $signature = 'news:check-sources
                            {--fix     : Ishlamaydigan manbalar uchun auto-discover urinib ko\'radi}
                            {--all     : O\'chirilgan manbalarni ham tekshiradi}';

    protected $description = 'RSS manbalarni tekshiradi va salomatlik holatini bazaga yozadi';

    public function handle(): int
    {
        // Manbalar BAZADAN — config'dan emas (7.5 bilan birga ko'chirildi).
        $sources = NewsSource::query()
            ->when(! $this->option('all'), fn ($q) => $q->enabled())
            ->ordered()
            ->get();

        $userAgent = config('news_sources.user_agent');
        $headers = ['User-Agent' => $userAgent];

        $ok = 0;
        $failed = 0;
        $skipped = 0;

        $this->line(str_pad('Status', 7).str_pad('Code', 6).str_pad('Discovered RSS', 50).'Name');
        $this->line(str_repeat('─', 110));

        foreach ($sources as $source) {
            if (! $source->enabled) {
                $skipped++;
                $this->line('<fg=gray>'.str_pad('SKIP', 7).str_pad('—', 6).str_pad('', 50).$source->name.'</fg=gray>');

                continue;
            }

            try {
                $response = Http::withHeaders($headers)->timeout(10)->get($source->rss);
                $code = $response->status();

                if ($response->ok()) {
                    // XML parse qilinganligini tekshirish
                    $xml = @simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
                    $hasItems = $xml && (isset($xml->channel->item) || isset($xml->entry));

                    if ($hasItems) {
                        $ok++;
                        $this->recordSuccess($source, $code, $xml);
                        $this->line('<fg=green>'.str_pad('✓ OK', 7).str_pad($code, 6).str_pad('', 50).$source->name.'</fg=green>');
                    } else {
                        $failed++;
                        // 200 qaytardi, lekin ichida maqola YO'Q — bu ham
                        // nosozlik, faqat jim turadigani.
                        $this->recordFailure($source, $code, 'XML parse bo\'lmadi yoki maqola yo\'q');
                        $this->line('<fg=yellow>'.str_pad('? XML', 7).str_pad($code, 6).str_pad($source->rss, 50).$source->name.'</fg=yellow>');

                        if ($this->option('fix')) {
                            $this->tryDiscover($source->rss, $headers);
                        }
                    }
                } else {
                    $failed++;
                    $this->recordFailure($source, $code, "HTTP {$code}");
                    $this->line('<fg=red>'.str_pad('✗ FAIL', 7).str_pad($code, 6).str_pad($source->rss, 50).$source->name.'</fg=red>');

                    if ($this->option('fix')) {
                        $this->tryDiscover($source->rss, $headers);
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->recordFailure($source, null, $e->getMessage());
                $this->line('<fg=red>'.str_pad('✗ ERR', 7).str_pad('—', 6).str_pad($source->rss, 50).$source->name.'</fg=red>');
            }
        }

        $this->line('');
        $this->line("✓ {$ok} ishlaydi  |  ✗ {$failed} ishlamaydi  |  — {$skipped} o'chirilgan");

        $unhealthy = NewsSource::unhealthy()->count();

        if ($unhealthy > 0) {
            $this->warn("⚠ {$unhealthy} ta manba ketma-ket ".NewsSource::UNHEALTHY_AFTER.' marta yiqildi — admin panelda ko\'ring.');
        }

        // HAMMA manba yiqilsa — bu bizning tarafdagi nosozlik (tarmoq yo'q,
        // User-Agent bloklangan). Cron qizarishi KERAK, aks holda yangilik
        // oqimi to'xtaganini hech kim bilmaydi.
        if ($ok === 0 && $failed > 0) {
            $this->error('Birorta ham manba ishlamadi — tarmoq yoki User-Agent muammosi.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /* ─────────────────── salomatlikni bazaga yozish ─────────────────── */

    /**
     * Muvaffaqiyatli tekshiruv.
     *
     * `fail_count` NOLGA tushadi: manba tiklandi. Aks holda bir marta
     * yiqilgan manba abadiy "nosog'lom" bo'lib qolardi.
     */
    private function recordSuccess(NewsSource $source, int $code, \SimpleXMLElement $xml): void
    {
        $source->forceFill([
            'last_checked_at' => now(),
            'last_status' => $code,
            'last_error' => null,
            'fail_count' => 0,
            'last_item_at' => $this->latestItemDate($xml) ?? $source->last_item_at,
        ])->save();
    }

    /** `fail_count` ORTADI — bir martalik nosozlik manbani o'chirmaydi. */
    private function recordFailure(NewsSource $source, ?int $code, string $error): void
    {
        $source->forceFill([
            'last_checked_at' => now(),
            'last_status' => $code,
            // Ustun 500 belgi — uzun stack trace sig'masin.
            'last_error' => mb_substr($error, 0, 500),
            'fail_count' => $source->fail_count + 1,
        ])->save();
    }

    /**
     * Lentadagi eng so'nggi maqola sanasi.
     *
     * NEGA KERAK: manba texnik jihatdan 200 qaytarib, lekin OYLAB yangi
     * maqola bermasligi mumkin. Bu ham nosozlik, faqat jim turadigani —
     * HTTP status uni ko'rsatmaydi.
     */
    private function latestItemDate(\SimpleXMLElement $xml): ?Carbon
    {
        $dates = [];

        foreach (($xml->channel->item ?? []) as $item) {
            if (isset($item->pubDate)) {
                $dates[] = strtotime((string) $item->pubDate);
            }
        }

        foreach (($xml->entry ?? []) as $entry) {
            if (isset($entry->published)) {
                $dates[] = strtotime((string) $entry->published);
            }
        }

        $dates = array_filter($dates);

        return $dates === [] ? null : Carbon::createFromTimestamp(max($dates));
    }

    private function tryDiscover(string $failedUrl, array $headers): void
    {
        $base = preg_replace('#(https?://[^/]+).*#', '$1', $failedUrl);

        try {
            $resp = Http::withHeaders($headers)->timeout(10)->get($base);
            if (! $resp->ok()) {
                return;
            }

            preg_match_all('/<link[^>]+type=["\']application\/(rss|atom)\+xml["\'][^>]*>/i', $resp->body(), $m);

            foreach ($m[0] as $tag) {
                if (preg_match('/href=["\']([^"\']+)["\']/', $tag, $href)) {
                    $url = $href[1];
                    if (str_starts_with($url, '/')) {
                        $parsed = parse_url($base);
                        $url = $parsed['scheme'].'://'.$parsed['host'].$url;
                    }
                    $this->line("         <fg=cyan>→ Topildi: {$url}</fg=cyan>");

                    return;
                }
            }

            $this->line('         <fg=gray>→ RSS topilmadi</fg=gray>');
        } catch (\Throwable) {
            $this->line('         <fg=gray>→ Saytga ham ulanib bo\'lmadi</fg=gray>');
        }
    }
}
