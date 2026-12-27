<?php

namespace App\Console\Commands;

use App\Models\NewsImport;
use App\Models\TranslationBatch;
use App\Services\Monitoring\AlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 'processing' holatida qotib qolgan news_imports qatorlarini tiklaydi.
 *
 * ──────────────────────── QANDAY BO'SHLIQNI YOPADI ────────────────────────
 * Qator 'processing' ga o'tgandan keyin uni ishlayotgan tomon (ilgari n8n,
 * endi queue job) yiqilsa — qator NA 'pending' (hech kim olmaydi), NA 'failed'
 * (hech kim ko'rmaydi) bo'lib ABADIY osilib qoladi. Auditda topilgan real
 * bo'shliq aynan shu: markFailed() retry_count ni oshiradi, lekin uni HECH KIM
 * o'qimas edi — ya'ni qayta urinish mantig'i umuman yo'q edi.
 *
 * ──────────────────────── RETRY_COUNT NEGA OSHADI ────────────────────────
 * Qotgan qatorni shunchaki 'pending' ga qaytarsak va sabab doimiy bo'lsa
 * (masalan maqola matni modelni har safar yiqitadi), zanjir
 *   pending → processing → qotdi → pending → ...
 * cheksiz aylanaveradi va har aylanish Claude'ga pul. Shuning uchun har
 * qaytarishda retry_count oshiriladi va chegaraga yetganda qator 'failed'
 * bo'lib TO'XTAYDI — admin panelda ko'rinadi, pul sarflanmaydi.
 *
 * ──────────────────────── NEGA OGOHLANTIRISH ────────────────────────
 * Bitta qotgan qator — tasodif. O'nta qotgan qator — queue worker yoki n8n
 * O'LGAN. Bu "pipeline o'lgan"ligining eng aniq signali, shuning uchun
 * chegaradan oshsa AlertService ishga tushadi.
 */
class ReapStuckImportsCommand extends Command
{
    protected $signature = 'imports:reap
                            {--stuck= : Necha daqiqadan keyin "qotgan" deb hisoblansin (sukut 30, lokal tarjimonda uzunroq)}
                            {--dry-run : Hech narsa o\'zgartirmaydi, faqat ko\'rsatadi}';

    protected $description = '"processing" holatida qotib qolgan news_imports qatorlarini qaytaradi yoki failed qiladi';

    /** config('translation.retry.max_attempts') bo'lmasa ishlatiladigan qiymat. */
    private const DEFAULT_MAX_ATTEMPTS = 3;

    /** Shuncha qotgan qator topilsa — ogohlantirish yuboriladi. */
    private const DEFAULT_ALERT_THRESHOLD = 5;

    /** Bir yurishda ishlanadigan maksimal qator (bazani cho'ktirmaslik uchun). */
    private const MAX_ROWS = 500;

    private int $requeued = 0;

    private int $exhausted = 0;

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> */
    private array $rows = [];

    /** Artisan nusxani qayta ishlatadi — hisoblagichlarni har yurishda tozalaymiz. */
    private function resetState(): void
    {
        $this->requeued = 0;
        $this->exhausted = 0;
        $this->rows = [];
    }

    public function handle(AlertService $alerts): int
    {
        $this->resetState();

        $stuckMinutes = max(1, (int) ($this->option('stuck') ?? $this->defaultStuckMinutes()));
        $dryRun = (bool) $this->option('dry-run');
        $maxAttempts = max(1, (int) config('translation.retry.max_attempts', self::DEFAULT_MAX_ATTEMPTS));

        $threshold = now()->subMinutes($stuckMinutes);

        // source_content longText — bu yerda kerak emas, tortmaymiz
        $stuck = NewsImport::query()
            ->select(['id', 'source_name', 'source_title', 'status', 'retry_count', 'updated_at'])
            ->where('status', 'processing')
            ->where('updated_at', '<', $threshold)
            // Batch natijasi 24 soatgacha kutiladi va puli TO'LANGAN: 'pending' ga
            // qaytarilsa o'sha maqola uchun ikkinchi marta to'lanardi.
            ->whereNotIn('id', $this->awaitingBatch())
            ->orderBy('updated_at')
            ->limit(self::MAX_ROWS)
            ->get();

        if ($stuck->isEmpty()) {
            $this->info("Qotib qolgan import yo'q ({$stuckMinutes} daqiqadan eski 'processing' qator topilmadi).");

            return self::SUCCESS;
        }

        $this->warn("Qotib qolgan import: {$stuck->count()} ta (>{$stuckMinutes} daqiqa 'processing')");

        foreach ($stuck as $import) {
            // Yangilashdan OLDIN hisoblaymiz — update() updated_at ni o'zgartiradi
            $minutes = (int) $import->updated_at?->diffInMinutes(now());

            if ($import->retry_count < $maxAttempts) {
                $this->requeue($import, $stuckMinutes, $minutes, $dryRun);
            } else {
                $this->exhaust($import, $maxAttempts, $minutes, $dryRun);
            }
        }

        $this->report($dryRun);

        // Ogohlantirish faqat haqiqiy yurishda: --dry-run yon ta'sirsiz bo'lsin
        if (! $dryRun) {
            $this->alertIfNeeded($alerts, $stuck->count(), $stuckMinutes);
        }

        // Qotgan qatorni topish va tiklash — bu buyruqning ISHI, nosozlik emas
        return self::SUCCESS;
    }

    /* ─────────────────────────── qatorlar ──────────────────────────────── */

    /** Lokal tarjimonda bitta maqola qonuniy ravishda soatlab 'processing' da turadi. */
    private function defaultStuckMinutes(): int
    {
        return config('translation.driver') === 'local'
            ? intdiv((int) config('translation.local.job_timeout', 7200), 60) + 30
            : 30;
    }

    /** @return list<int> */
    private function awaitingBatch(): array
    {
        return TranslationBatch::unresolved()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->get(['id', 'import_map'])
            ->flatMap(fn (TranslationBatch $batch): array => $batch->importIds())
            ->all();
    }

    /** Qatorni 'pending' ga qaytaradi va urinishlar sonini oshiradi. */
    private function requeue(NewsImport $import, int $stuckMinutes, int $minutes, bool $dryRun): void
    {
        $next = $import->retry_count + 1;

        if (! $dryRun) {
            $import->update([
                'status' => 'pending',
                'retry_count' => $next,
                'error_message' => "reaper: {$stuckMinutes} daqiqadan ko'p 'processing' holatida qotdi, qayta navbatga qo'yildi",
            ]);
        }

        $this->requeued++;
        $this->rows[] = [
            (string) $import->id,
            Str::limit((string) ($import->source_name ?? '—'), 20),
            "{$minutes} daq",
            ($dryRun ? '[dry-run] ' : '')."pending ga qaytarildi (urinish {$next})",
        ];

        Log::warning('imports:reap — qotgan import pending ga qaytarildi', [
            'import_id' => (int) $import->id,
            'stuck_minutes' => $minutes,
            'retry_count' => $next,
            'dry_run' => $dryRun,
        ]);
    }

    /** Urinishlar tugagan qatorni 'failed' qiladi — tsikl shu yerda to'xtaydi. */
    private function exhaust(NewsImport $import, int $maxAttempts, int $minutes, bool $dryRun): void
    {
        if (! $dryRun) {
            // markFailed() retry_count ni o'zi oshiradi
            $import->markFailed("reaper: processing holatida qotdi, urinishlar tugadi ({$maxAttempts})");
        }

        $this->exhausted++;
        $this->rows[] = [
            (string) $import->id,
            Str::limit((string) ($import->source_name ?? '—'), 20),
            "{$minutes} daq",
            ($dryRun ? '[dry-run] ' : '')."failed (urinishlar tugadi: {$import->retry_count}/{$maxAttempts})",
        ];

        Log::warning('imports:reap — qotgan import failed deb belgilandi', [
            'import_id' => (int) $import->id,
            'stuck_minutes' => $minutes,
            'retry_count' => (int) $import->retry_count,
            'max_attempts' => $maxAttempts,
            'dry_run' => $dryRun,
        ]);
    }

    /* ─────────────────────────── hisobot va signal ─────────────────────── */

    private function report(bool $dryRun): void
    {
        $this->newLine();
        $this->table(['ID', 'Manba', 'Qotgan vaqt', 'Natija'], $this->rows);

        $prefix = $dryRun ? '[dry-run] ' : '';
        $this->info("{$prefix}Natija: {$this->requeued} qaytarildi  |  {$this->exhausted} failed");

        if ($dryRun) {
            $this->line('  --dry-run: baza O\'ZGARTIRILMADI.');
        }
    }

    /**
     * Ko'p qator birdan qotgan bo'lsa — bu tasodif emas, pipeline o'lgan.
     */
    private function alertIfNeeded(AlertService $alerts, int $count, int $stuckMinutes): void
    {
        $limit = max(1, (int) config('translation.reaper.alert_threshold', self::DEFAULT_ALERT_THRESHOLD));

        if ($count < $limit) {
            return;
        }

        $alerts->send(
            key: 'imports.reaper.stuck',
            title: "🧟 {$count} ta yangilik importi 'processing' holatida qotdi",
            body: "Ular {$stuckMinutes}+ daqiqa qimirlamadi. Queue worker yoki tashqi workflow o'lgan bo'lishi mumkin.",
            level: AlertService::LEVEL_CRITICAL,
            context: [
                'stuck' => $count,
                'requeued' => $this->requeued,
                'failed' => $this->exhausted,
                'stuck_minutes' => $stuckMinutes,
            ],
        );
    }
}
