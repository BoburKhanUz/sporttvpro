<?php

namespace App\Services\Translation;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Models\NewsImport;
use App\Models\TranslationBatch;
use App\Services\LanguageService;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Claude Batch API orkestratsiyasi — 50% arzon tarjima.
 *
 * ──────────────────────── NEGA BATCH ────────────────────────
 * Batch API barcha token narxini YARMIGA tushiradi. Yangilik tarjimasi uchun
 * latency muhim emas: `news:parse` baribir 30 daqiqalik tsiklda ishlaydi,
 * batch esa odatda 1 soat ichida tugaydi (kafolat — 24 soat).
 *
 * ──────────────────────── IKKI BOSQICHLI ────────────────────────
 * Sync yo'ldan FARQI: jarayon ikkiga bo'linadi va ORASIDA KONTEYNER QAYTA
 * ISHGA TUSHISHI MUMKIN.
 *
 *   1. submit()  — importlarni da'vo qiladi, batch yuboradi, `translation_batches`
 *                  ga YOZADI. Shu yozuvsiz yuborilgan (va PULI TO'LANGAN)
 *                  batch yo'qoladi, importlar esa abadiy 'processing' da qoladi.
 *   2. collect()  — tugagan batch natijasini o'qib News + NewsTranslation yozadi.
 *
 * ──────────────────────── NIMA TO'LANADI ────────────────────────
 * Batch yuborilgandan keyin PUL KETADI, natijani yig'ib olsak ham, olmasak
 * ham. Shuning uchun `collect()` xatoga uchrasa ham topshiriq `pending`
 * qoladi va keyingi yurishda QAYTA o'qiladi — natija 29 kun saqlanadi.
 */
class BatchTranslationService
{
    public function __construct(
        private readonly Client $client,
        private readonly ClaudeTranslator $translator,
        private readonly TranslationWriter $writer,
        private readonly LanguageService $languages,
    ) {}

    /* ─────────────────────── 1. YUBORISH ─────────────────────── */

    /**
     * Berilgan importlarni bitta batch qilib yuboradi.
     *
     * Importlar ATOMAR da'vo qilinadi (`pending` → `processing`): batch
     * yuborilgach ularni sync yo'l ham olib ketmasligi kerak, aks holda
     * bir maqola uchun ikki marta to'laymiz.
     *
     * @param  list<int>  $importIds
     *
     * @throws TranslationException
     */
    public function submit(array $importIds): ?TranslationBatch
    {
        $claimed = [];
        $requests = [];
        $map = [];

        foreach ($importIds as $importId) {
            $import = NewsImport::find($importId);

            if ($import === null) {
                continue;
            }

            // ATOMAR da'vo — sync yo'l bilan bir xil shart.
            $taken = NewsImport::query()
                ->whereKey($importId)
                ->where('status', 'pending')
                ->update(['status' => 'processing']);

            if ($taken === 0) {
                continue;
            }

            try {
                $customId = TranslationBatch::customIdFor((int) $importId);
                $requests[] = $this->translator->batchRequestFor(
                    $this->buildRequestOrFail($import->fresh()),
                    $customId,
                );
                $map[$customId] = (int) $importId;
                $claimed[] = (int) $importId;
            } catch (TranslationException $e) {
                // Bu import batch'ga qo'shilmaydi. 'pending' ga QAYTARILMAYDI:
                // sabab doimiy (juda uzun, bo'sh matn), va navbat eng eskidan
                // olingani uchun bunday qatorlar har yurishda yana birinchi
                // chiqib, batch'ning o'rnini egallab turardi.
                // buildRequest() sababni allaqachon yozgan bo'lsa ustidan yozmaymiz.
                $import->refresh();

                if ($import->status === 'processing') {
                    $import->markFailed(Str::limit($e->getMessage(), 1000));
                }

                Log::warning('Batch: import so\'rovga aylantirilmadi', [
                    'import_id' => $importId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($requests === []) {
            return null;
        }

        $model = (string) config('translation.model', 'claude-haiku-5-5');

        try {
            $batch = $this->client->messages->batches->create(requests: $requests);
        } catch (Throwable $e) {
            // Yuborilmadi — da'vo qilingan importlarni QAYTARAMIZ.
            NewsImport::query()->whereIn('id', $claimed)->update(['status' => 'pending']);

            Log::error('Batch: yuborilmadi, importlar pending ga qaytarildi', [
                'import_ids' => $claimed,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            throw TranslationException::serverError(
                $model,
                $e instanceof APIStatusException ? ($e->status ?? 0) : 0,
                'batch yuborilmadi: '.$e->getMessage(),
                $e,
            );
        }

        $record = TranslationBatch::create([
            'external_id' => $batch->id,
            'processing_status' => $batch->processingStatus,
            'status' => TranslationBatch::STATUS_PENDING,
            'import_map' => $map,
            'model' => $model,
            'request_count' => count($requests),
            'submitted_at' => now(),
            'expires_at' => $batch->expiresAt,
        ]);

        Log::info('Batch yuborildi', [
            'batch_id' => $batch->id,
            'requests' => count($requests),
            'import_ids' => $claimed,
            'model' => $model,
        ]);

        return $record;
    }

    /* ─────────────────────── 2. YIG'IB OLISH ─────────────────────── */

    /**
     * Tugagan batch natijasini o'qib bazaga yozadi.
     *
     * @return array{succeeded: int, errored: int, skipped: int}
     */
    public function collect(TranslationBatch $record): array
    {
        $stats = ['succeeded' => 0, 'errored' => 0, 'skipped' => 0];

        $batch = $this->client->messages->batches->retrieve($record->external_id);

        $record->update([
            'processing_status' => $batch->processingStatus,
            'polled_at' => now(),
        ]);

        if ($batch->processingStatus !== TranslationBatch::PROCESSING_ENDED) {
            return $stats;
        }

        foreach ($this->client->messages->batches->resultsStream($record->external_id) as $response) {
            $importId = $record->importIdFor($response->customID);

            if ($importId === null) {
                // Xaritada yo'q — `customIdFor()` formati o'zgargan bo'lishi
                // mumkin. Jimgina o'tkazmaymiz: bu tarjima PULI TO'LANGAN,
                // lekin bog'lanmagan natija.
                $stats['skipped']++;
                Log::error('Batch: custom_id xaritada topilmadi', [
                    'batch_id' => $record->external_id,
                    'custom_id' => $response->customID,
                ]);

                continue;
            }

            $import = NewsImport::find($importId);

            if ($import === null) {
                $stats['skipped']++;

                continue;
            }

            if ($response->result->type !== 'succeeded') {
                $stats['errored']++;
                $import->markFailed('batch natijasi: '.$response->result->type);

                Log::warning('Batch: so\'rov muvaffaqiyatsiz', [
                    'batch_id' => $record->external_id,
                    'import_id' => $importId,
                    'result_type' => $response->result->type,
                ]);

                continue;
            }

            try {
                $request = $this->buildRequestOrFail($import);

                $article = $this->translator->parseBatchMessage(
                    $response->result->message,
                    $request,
                );

                // Yozishdan OLDIN diskka. Batch natijasi Claude'da 29 kun
                // turadi, lekin batch yozuvi `completed` bo'lgach biz uni
                // qayta o'qimaymiz — ya'ni bu yerda yozish yiqilsa natija
                // BIZ UCHUN yo'qoladi. Nusxa qolsa sync yo'l uni oladi.
                $this->writer->rememberTranslation($import, $request, $article);

                $this->writer->persist($import, $article, $this->languages);
                $stats['succeeded']++;
            } catch (Throwable $e) {
                $stats['errored']++;
                $import->markFailed('batch natijasi o\'qilmadi: '.$e->getMessage());

                Log::error('Batch: natija qo\'llanmadi', [
                    'batch_id' => $record->external_id,
                    'import_id' => $importId,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);
            }
        }

        $record->update([
            'status' => TranslationBatch::STATUS_COMPLETED,
            'succeeded_count' => $stats['succeeded'],
            'errored_count' => $stats['errored'],
            'completed_at' => now(),
        ]);

        Log::info('Batch yig\'ib olindi', array_merge(
            ['batch_id' => $record->external_id],
            $stats,
        ));

        return $stats;
    }

    /**
     * `buildRequest()` null qaytarsa (tarjima qiladigan narsa yo'q) — u
     * importni allaqachon 'failed' ga o'tkazgan bo'ladi. Batch yo'lida bu
     * holatni exception bilan ifodalaymiz, chunki chaqiruvchi so'rovni
     * batch'ga qo'shmasligi kerak.
     *
     * @throws TranslationException
     */
    private function buildRequestOrFail(NewsImport $import): TranslationRequest
    {
        $request = $this->writer->buildRequest($import, $this->languages);

        if ($request === null) {
            throw TranslationException::misconfigured(
                'import tarjimaga yaroqsiz (buildRequest null qaytardi)',
                ['import_id' => $import->getKey()],
            );
        }

        return $request;
    }
}
