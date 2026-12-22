<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Eski `matches.score` matn ustunini (`"2-1"`) `home_score` / `away_score`
 * butun sonlariga ajratadi.
 *
 * Nega kerak: `standings:compute` jadvalni o'z `matches` jadvalimizdan
 * hisoblaydi va buning uchun SONLI hisob kerak. ESPN `form` ustunini
 * bermaydi, shuning uchun u faqat shu buyruq ishlagandan keyin to'ladi.
 *
 * Eski `score` matn ustuni O'CHIRILMAYDI — o'tish davri, view'lar hali
 * unga tayanishi mumkin (`SportMatch::getScoreDisplayAttribute()` ikkalasini
 * ham biladi).
 */
class SplitMatchScoresCommand extends Command
{
    protected $signature = 'matches:split-scores
                            {--dry-run : Bazaga yozmaydi, faqat nima bo\'lishini ko\'rsatadi}
                            {--chunk=500 : Bir martada nechta yozuv o\'qilsin}';

    protected $description = 'matches.score matn ustunini home_score/away_score sonlariga ajratadi';

    private bool $dryRun = false;

    private int $scanned = 0;

    private int $updated = 0;

    private int $unparsed = 0;

    private int $failed = 0;

    /** @var array<string, int> Ajratib bo'lmagan qiymatlar → nechta uchradi */
    private array $samples = [];

    /**
     * Buyruq nusxasi Artisan tomonidan qayta ishlatiladi, shuning uchun
     * holatni har ishga tushishda tozalaymiz. Aks holda hisoblagichlar
     * qo'shilib ketadi va hisobot yolg'on bo'ladi.
     */
    private function resetState(): void
    {
        $this->dryRun = false;
        $this->scanned = 0;
        $this->updated = 0;
        $this->unparsed = 0;
        $this->failed = 0;
        $this->samples = [];
    }

    public function handle(): int
    {
        $this->resetState();

        $this->dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        // Faqat score matni bor, lekin sonli ustunlari hali bo'sh yozuvlar
        $query = SportMatch::query()
            ->whereNotNull('score')
            ->where('score', '!=', '')
            ->where(fn ($q) => $q->whereNull('home_score')->orWhereNull('away_score'))
            ->orderBy('id');

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Ajratish kerak bo\'lgan hisob topilmadi.');

            return self::SUCCESS;
        }

        $this->info(($this->dryRun ? '[DRY-RUN] ' : '')."{$total} ta yozuv tekshiriladi...");

        $query->chunkById($chunk, function (EloquentCollection $matches) {
            foreach ($matches as $match) {
                try {
                    $this->processMatch($match);
                } catch (Throwable $e) {
                    $this->failed++;

                    // Xatoni YUTMAYMIZ
                    Log::error('matches:split-scores — hisob ajratilmadi', [
                        'match_id' => $match->getKey(),
                        'score' => $match->score,
                        'error' => $e->getMessage(),
                        'exception' => $e::class,
                    ]);

                    $this->error("  ✖ #{$match->getKey()}: {$e->getMessage()}");
                }
            }
        });

        $this->report();

        return $this->failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function processMatch(SportMatch $match): void
    {
        $this->scanned++;

        $parsed = self::parseScore((string) $match->score);

        if ($parsed === null) {
            $this->unparsed++;
            $key = trim((string) $match->score);
            $this->samples[$key] = ($this->samples[$key] ?? 0) + 1;

            Log::info('matches:split-scores — hisob formati tanilmadi, o\'tkazildi', [
                'match_id' => $match->getKey(),
                'score' => $match->score,
            ]);

            return;
        }

        [$home, $away] = $parsed;

        // Allaqachon to'ldirilgan ustunga TEGMAYMIZ — tashqi manba
        // (matches:fetch) aniqroq ma'lumot bergan bo'lishi mumkin
        if ($match->home_score === null) {
            $match->home_score = $home;
        }

        if ($match->away_score === null) {
            $match->away_score = $away;
        }

        if (! $match->isDirty()) {
            return;
        }

        $this->updated++;

        if ($this->dryRun) {
            return;
        }

        // Mass update() EMAS — save() kerak, aks holda SitemapCacheObserver
        // ishga tushmaydi va cache eskirib qoladi (FinishMatchesCommand da
        // aynan shu xato bor edi).
        $match->save();
    }

    /**
     * Hisob matnini ikkita songa ajratadi.
     *
     * Qo'llab-quvvatlanadigan formatlar:
     *   "2-1"  "2 - 1"  "2:1"  "2 – 1" (en dash)  "2 — 1" (em dash)
     *   "2−1" (unicode minus)  "3 - 2 (AET)"  "4:2 pen."
     * Qaytmaydi (null): bo'sh, "—", "vs", "? - ?", "TBD" va h.k.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function parseScore(string $raw): ?array
    {
        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        // Qavs ichidagi izohni olib tashlaymiz: "3 - 2 (AET)" -> "3 - 2"
        $value = trim(preg_replace('/\([^)]*\)/u', '', $value) ?? $value);

        // Barcha tire/ikki nuqta variantlarini bitta ajratgichga keltiramiz
        $value = str_replace(
            ["\u{2013}", "\u{2014}", "\u{2212}", "\u{FF1A}", ':'],
            '-',
            $value
        );

        if (! preg_match('/^\s*(\d{1,3})\s*-\s*(\d{1,3})/u', $value, $m)) {
            return null;
        }

        return [(int) $m[1], (int) $m[2]];
    }

    private function report(): void
    {
        $this->newLine();
        $this->table(
            ['Ko\'rsatkich', 'Soni'],
            [
                ['Tekshirilgan yozuv', $this->scanned],
                ['Hisob ajratildi', $this->updated],
                ['Format tanilmadi (o\'tkazildi)', $this->unparsed],
                ['Xato', $this->failed],
            ],
        );

        if ($this->samples !== []) {
            arsort($this->samples);
            $this->newLine();
            $this->warn('Tanilmagan hisob formatlari:');
            $this->table(
                ['matches.score', 'Yozuvlar'],
                collect($this->samples)->take(10)->map(fn ($n, $v) => [$v, $n])->values()->all(),
            );
        }

        if ($this->dryRun) {
            $this->newLine();
            $this->comment('[DRY-RUN] Bazaga hech narsa yozilmadi.');
        }
    }
}
