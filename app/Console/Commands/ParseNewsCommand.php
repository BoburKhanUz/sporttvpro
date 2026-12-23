<?php

namespace App\Console\Commands;

use App\Jobs\ParseFeedJob;
use App\Models\NewsSource;
use App\Services\News\FeedParser;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * RSS manbalarni o'qishni boshqaradi.
 *
 * ──────────────────── NEGA DISPATCHER ────────────────────
 * Ilgari bu buyruq 63 ta manbani O'ZI, KETMA-KET aylanib chiqardi. Har
 * manba uchun RSS so'rovi + 5 tagacha maqolaning to'liq HTML'i, ya'ni eng
 * yomon holatda ~106 daqiqa. Cron oynasi esa 30 daqiqa, demak
 * `withoutOverlapping()` keyingi yurishlarni JIMGINA o'tkazib yuborardi:
 * nosozlik yozilmasdi, shunchaki yangilik kelmay qolardi.
 *
 * Endi har manba — alohida `ParseFeedJob`. Worker'lar parallel ishlaydi,
 * sekin manba boshqalarini to'smaydi va bitta manbaning yiqilishi qolgan
 * 62 tasini to'xtatmaydi.
 *
 * O'qish mantig'ining o'zi `FeedParser` xizmatida — uni job ham, shu
 * buyruqning `--sync` rejimi ham ishlatadi, ya'ni kod takrorlanmaydi.
 */
class ParseNewsCommand extends Command
{
    protected $signature = 'news:parse
                            {--source=  : Faqat bitta manba nomi (masalan: "BBC Sport – Football")}
                            {--sync     : Navbatsiz, shu yerda ketma-ket bajaradi (debug uchun)}
                            {--dry-run  : DB ga yozmasdan nima topilishini ko\'rsatadi}';

    protected $description = 'RSS manbalarni o\'qishni navbatga uzatadi (--sync bilan shu yerda bajaradi)';

    public function handle(FeedParser $parser): int
    {
        // Manbalar BAZADAN o'qiladi, config'dan emas.
        //
        // Ilgari 63 ta manba `config/news_sources.php` da qattiq yozilgan edi,
        // ya'ni manba qo'shish yoki URL tuzatish uchun DEPLOY kerak bo'lardi.
        // Config fayli o'chirilmadi — u `NewsSourcesSeeder` uchun manba
        // bo'lib qoladi va yangi muhitni nolda ko'tarishga imkon beradi.
        $sources = NewsSource::query()
            ->enabled()
            ->when(
                $this->option('source'),
                fn ($q) => $q->where('name', $this->option('source')),
            )
            ->ordered()
            ->get()
            // `FeedParser` massiv bilan ishlaydi — u Eloquent'ga
            // bog'lanmasligi kerak (testda oddiy massiv bilan chaqiriladi).
            ->map(fn (NewsSource $source) => $source->toParserArray());

        if ($sources->isEmpty()) {
            $this->warn('Hech qanday manba topilmadi.');

            return self::SUCCESS;
        }

        // --dry-run va --sync navbatdan o'tmaydi: ikkalasi ham natijani
        // SHU YERDA ko'rsatish uchun, navbatda esa konsol yo'q.
        $inline = (bool) $this->option('sync') || (bool) $this->option('dry-run');

        return $inline
            ? $this->runInline($parser, $sources)
            : $this->dispatchJobs($sources);
    }

    /* ─────────────────────────── navbat yo'li ─────────────────────────── */

    /**
     * @param  Collection<int, array<string, mixed>>  $sources
     */
    private function dispatchJobs($sources): int
    {
        foreach ($sources as $source) {
            ParseFeedJob::dispatch($source);
        }

        $this->info("Navbatga uzatildi: {$sources->count()} ta manba.");
        $this->line('  Har manba alohida job — worker\'lar ularni parallel bajaradi.');
        $this->line('  Natija loglarda: "news:parse — manba o\'qildi".');

        return self::SUCCESS;
    }

    /* ─────────────────────────── ketma-ket yo'l ────────────────────────── */

    /**
     * @param  Collection<int, array<string, mixed>>  $sources
     */
    private function runInline(FeedParser $parser, $sources): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info(
            ($dryRun ? '[DRY-RUN] ' : '')
            ."Ketma-ket o'qilmoqda: {$sources->count()} ta manba..."
        );

        $totals = ['saved' => 0, 'duplicate' => 0, 'too_short' => 0, 'failed' => 0, 'empty' => 0];

        foreach ($sources as $source) {
            $name = (string) ($source['name'] ?? 'unknown');

            $stats = $parser->parse($source, $dryRun);

            if ($stats['discovered']) {
                $this->line("   ↻ RSS avtomatik topildi: {$stats['discovered']}");
            }

            if ($stats['rss_empty']) {
                $totals['empty']++;
                $this->warn("  ✖ {$name}: RSS bo'sh yoki o'qilmadi");

                continue;
            }

            foreach (['saved', 'duplicate', 'too_short', 'failed'] as $key) {
                $totals[$key] += $stats[$key];
            }

            $this->line(sprintf(
                '  ✔ %-34s %d yangi  (%d dublikat, %d qisqa, %d xato)',
                mb_substr($name, 0, 34),
                $stats['saved'],
                $stats['duplicate'],
                $stats['too_short'],
                $stats['failed'],
            ));

            foreach ($stats['titles'] as $title) {
                $this->line('       · '.mb_substr($title, 0, 70));
            }
        }

        $this->newLine();
        $this->table(
            ['Yangi', 'Dublikat', 'Qisqa', 'Xato', "Bo'sh manba"],
            [[$totals['saved'], $totals['duplicate'], $totals['too_short'], $totals['failed'], $totals['empty']]],
        );

        if ($dryRun) {
            $this->warn('[DRY-RUN] Bazaga hech narsa yozilmadi.');
        }

        // Hamma manba bo'sh qaytsa — bu nosozlik: tarmoq yo'q, User-Agent
        // bloklangan yoki config buzilgan. Cron qizarishi KERAK.
        return $totals['empty'] === $sources->count() ? self::FAILURE : self::SUCCESS;
    }
}
