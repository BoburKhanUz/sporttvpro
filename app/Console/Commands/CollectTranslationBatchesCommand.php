<?php

namespace App\Console\Commands;

use App\Models\TranslationBatch;
use App\Services\Translation\BatchTranslationService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Yuborilgan Claude batch'larini tekshiradi va tugaganlarining natijasini
 * bazaga yozadi.
 *
 * NEGA ALOHIDA BUYRUQ: Batch API asinxron. `news:translate --batch` so'rovni
 * yuboradi va darhol qaytadi; natija odatda 1 soat ichida (kafolat — 24 soat)
 * tayyor bo'ladi. Shu buyruq cron orqali tugaganlarini yig'ib oladi.
 *
 * MUHIM: batch yuborilgandan keyin PUL KETGAN. Natijani yig'ib olmasak ham
 * to'langan. Shuning uchun yig'ish xatoga uchrasa topshiriq `pending` qoladi
 * va keyingi yurishda QAYTA o'qiladi — Claude natijani 29 kun saqlaydi.
 */
class CollectTranslationBatchesCommand extends Command
{
    protected $signature = 'translation:collect-batches
                            {--batch= : Faqat bitta batch — translation_batches.id yoki external_id}
                            {--limit=10 : Bitta yurishda nechta batch tekshirilsin}';

    protected $description = 'Tugagan Claude batch\'larining tarjima natijasini bazaga yozadi';

    private int $checked = 0;

    private int $completed = 0;

    private int $pending = 0;

    private int $failed = 0;

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    /**
     * Artisan buyruq nusxasini qayta ishlatadi — holat tozalanmasa hisoblagichlar
     * qo'shilib ketadi va hisobot yolg'on bo'ladi (`teams:backfill` da aynan
     * shu xato jonli sinovda topilgan).
     */
    private function resetState(): void
    {
        $this->checked = 0;
        $this->completed = 0;
        $this->pending = 0;
        $this->failed = 0;
        $this->rows = [];
    }

    public function handle(BatchTranslationService $batches): int
    {
        $this->resetState();

        if (! (bool) config('translation.enabled', false)) {
            $this->warn('Tarjima o\'chirilgan (TRANSLATION_ENABLED=false) — batch yig\'ilmaydi.');

            return self::SUCCESS;
        }

        $records = $this->resolveBatches();

        if ($records === null) {
            return self::FAILURE;
        }

        if ($records->isEmpty()) {
            $this->info('Yig\'ib olinadigan batch yo\'q.');

            return self::SUCCESS;
        }

        $this->info("Tekshirilmoqda: {$records->count()} ta batch...");

        foreach ($records as $record) {
            $this->checked++;

            // Claude batch natijasini 29 kundan keyin o'chiradi — undan keyin
            // poll qilish bekor, topshiriqni yopamiz.
            if ($record->expires_at !== null && $record->expires_at->isPast()) {
                $record->update([
                    'status' => TranslationBatch::STATUS_EXPIRED,
                    'error_message' => 'Claude natijani o\'chirgan (expires_at o\'tdi)',
                ]);

                $this->failed++;
                $this->rows[] = [$record->external_id, '—', 'muddati o\'tgan'];

                Log::error('Batch muddati o\'tdi — natija yo\'qoldi, puli to\'langan', [
                    'batch_id' => $record->external_id,
                    'import_ids' => $record->importIds(),
                ]);

                continue;
            }

            try {
                $stats = $batches->collect($record->fresh());

                if ($record->fresh()->status === TranslationBatch::STATUS_COMPLETED) {
                    $this->completed++;
                    $this->rows[] = [
                        $record->external_id,
                        "{$stats['succeeded']} ✔ / {$stats['errored']} ✖ / {$stats['skipped']} —",
                        'yig\'ib olindi',
                    ];
                } else {
                    $this->pending++;
                    $this->rows[] = [$record->external_id, '—', 'hali tayyor emas'];
                }
            } catch (Throwable $e) {
                $this->failed++;
                $this->rows[] = [$record->external_id, '—', 'XATO: '.Str::limit($e->getMessage(), 50)];

                // Topshiriq `pending` QOLADI — keyingi yurishda qayta urinadi.
                // Xatoni yutmaymiz.
                Log::error('translation:collect-batches — batch yig\'ilmadi', [
                    'batch_id' => $record->external_id,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);
            }
        }

        $this->report();

        return $this->failed > 0 && $this->completed === 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return Collection<int, TranslationBatch>|null */
    private function resolveBatches()
    {
        if ($needle = $this->option('batch')) {
            $records = TranslationBatch::query()
                ->where(fn ($q) => $q->where('id', (int) $needle)->orWhere('external_id', $needle))
                ->get();

            if ($records->isEmpty()) {
                $this->error("Batch topilmadi: {$needle}");

                return null;
            }

            return $records;
        }

        return TranslationBatch::query()
            ->unresolved()
            ->orderBy('submitted_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();
    }

    private function report(): void
    {
        $this->newLine();
        $this->table(['Batch', 'Natija', 'Holat'], $this->rows);

        $this->info(
            "Tekshirildi: {$this->checked}  |  {$this->completed} yig'ildi  |  "
            ."{$this->pending} kutilmoqda  |  {$this->failed} xato"
        );

        if ($this->pending > 0) {
            $this->line('  Kutilayotganlar normal: batch odatda 1 soat ichida tugaydi (kafolat 24 soat).');
        }
    }
}
