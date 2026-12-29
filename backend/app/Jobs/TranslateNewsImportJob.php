<?php

namespace App\Jobs;

use App\Models\NewsImport;
use App\Services\LanguageService;
use App\Services\Monitoring\AlertService;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DailyLimit;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use App\Services\Translation\TranslationWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * `news_imports` dagi bitta 'pending' qatorni tarjima qilib, News +
 * NewsTranslation ga aylantiradi.
 *
 * ──────────────────── NEGA BU JOB BOR ────────────────────
 * Ilgari zanjir shunday edi:
 *     news:parse → news_imports(status=pending) → [TASHQI n8n] → News
 * O'rtadagi bo'g'in repoda UMUMAN YO'Q edi. n8n o'chsa, 'pending' qatorlar
 * jimgina to'planaverardi va hech kim bilmasdi, chunki kodda ularni
 * O'QIYDIGAN hech kim yo'q edi. Bu job aynan shu bo'g'inni Laravel navbatiga
 * qaytaradi: nosozlik endi log'ga, `failed_jobs` ga va Telegram'ga chiqadi.
 *
 * n8n uchun yozilgan `Api\NewsImportController` TEGILMAGAN — bu yo'l unga
 * PARALLEL ishlaydi. Ikkalasi bir vaqtda ishlasa ham bitta importni ikki
 * marta nashr qilib qo'ymaydi, chunki quyidagi ATOMAR da'vo (claim) bor.
 *
 * ──────────────────── IKKI ENG NOZIK JOY ────────────────────
 *
 * 1. ATOMAR DA'VO. `find()` + `markProcessing()` ketma-ketligi poyga
 *    (race) ochadi: ikki worker bir xil qatorni o'qib, ikkalasi ham Claude'ga
 *    so'rov yuboradi — ya'ni bitta maqola uchun IKKI MARTA pul to'laymiz va
 *    ikkita News paydo bo'ladi. Shuning uchun status o'zgarishi bitta shartli
 *    UPDATE bilan qilinadi va `affected rows === 0` bo'lsa job jimgina
 *    chiqadi (uni boshqa worker olib bo'lgan).
 *
 * 2. QAYTA URINISHDA STATUSNI 'pending' GA QAYTARISH. Job 'processing' da
 *    qolib release/throw qilsa, keyingi urinish 1-bandda ko'rsatilgan shart
 *    bo'yicha jimgina chiqib ketadi va qator ABADIY 'processing' da qotadi.
 *    Shuning uchun HAR QANDAY qayta urinishdan oldin status 'pending' ga
 *    qaytariladi (`releaseForRetry()`).
 *
 * ──────────────────── TIMEOUT HAQIDA OGOHLANTIRISH ────────────────────
 * Bu job $timeout = 180s, `config('translation.timeout')` esa sukut bo'yicha
 * 300s. Ya'ni uzun maqolada worker job'ni Claude javobidan OLDIN o'ldiradi
 * (natija: urinish behuda, lekin yo'qolgan maqola yo'q — failed() ishlaydi).
 * PRODUCTION'DA `TRANSLATION_TIMEOUT=150` qo'ying (yoki queue worker'ni
 * `--timeout=360` bilan ishga tushirib, bu yerdagi $timeout ni oshiring).
 */
class TranslateNewsImportJob implements ShouldQueue
{
    use Queueable;

    /** Jami urinishlar soni (1 ta asosiy + 2 ta qayta urinish). */
    public int $tries = 3;

    /**
     * Urinishlar orasidagi kutish (sekund) — eksponensialga yaqin.
     * 429 holatida API ning Retry-After sarlavhasi USTUN turadi
     * (TranslationException::retryAfter()).
     *
     * @var list<int>
     */
    public array $backoff = [60, 300, 900];

    /** Claude so'rovi uzoq ketishi mumkin (yuqoridagi ogohlantirishga qarang). */
    public int $timeout = 180;

    /**
     * MODEL EMAS, ID uzatiladi: (1) navbat payload'i kichik bo'ladi,
     * (2) job navbatda turgan vaqtda qator o'zgarsa, eski (eskirgan) holat
     * bilan ishlamaymiz — handle() boshida bazadan YANGI holat o'qiladi.
     */
    public function __construct(public int $importId)
    {
        if (config('translation.driver') === 'local') {
            $this->onConnection('translation');
            $this->timeout = (int) config('translation.local.job_timeout', 7200);
        } elseif (config('translation.driver') === 'openrouter') {
            $this->timeout = (int) config('translation.openrouter.job_timeout', 300);
        }
    }

    public function handle(
        Translator $translator,
        LanguageService $languages,
        AlertService $alerts,
        TranslationWriter $writer,
    ): void {
        // Tarjima qatlami butunlay o'chirilgan bo'lsa — qatorga TEGMAYMIZ.
        // Uni 'failed' qilish xato bo'lardi: kalit tugaganda yoki xarajat
        // cheklanganda maqolalar 'pending' da kutib tursin, yoqilganda
        // keyingi `news:translate` ularni oladi.
        if (! (bool) config('translation.enabled', true)) {
            Log::warning('TranslateNewsImportJob: tarjima o\'chirilgan, import tegilmadi', [
                'import_id' => $this->importId,
            ]);

            return;
        }

        // ── 1) Qator hali bormi? ──
        $import = NewsImport::find($this->importId);

        if ($import === null) {
            // O'chirilgan — bu xato emas, jimgina chiqamiz.
            Log::info('TranslateNewsImportJob: import topilmadi (o\'chirilgan)', [
                'import_id' => $this->importId,
            ]);

            return;
        }

        if (! $import->isPending()) {
            Log::info('TranslateNewsImportJob: import \'pending\' emas, o\'tkazib yuborildi', [
                'import_id' => $this->importId,
                'status' => $import->status,
            ]);

            return;
        }

        // ── 2) ATOMAR da'vo: faqat hali 'pending' bo'lsa 'processing' ga o'tadi ──
        $claimed = NewsImport::query()
            ->where('id', $this->importId)
            ->where('status', 'pending')
            ->update(['status' => 'processing']);

        if ($claimed === 0) {
            // Oradagi millisekundda boshqa worker (yoki n8n) olib bo'lgan.
            Log::info('TranslateNewsImportJob: importni boshqa ishlovchi olib bo\'lgan', [
                'import_id' => $this->importId,
            ]);

            return;
        }

        // `sport` relation'i TranslationRequest::fromImport() uchun kerak.
        // Model::preventLazyLoading() yoqilgan — ataylab eager-load qilamiz.
        $import = NewsImport::with('sport')->find($this->importId);

        if ($import === null) {
            // Da'vodan keyin o'chirilgan — kutilmagan, lekin yiqilmaymiz.
            Log::warning('TranslateNewsImportJob: import da\'vodan keyin yo\'qoldi', [
                'import_id' => $this->importId,
            ]);

            return;
        }

        // ── 3) Maqsadli tillar ──
        $request = $writer->buildRequest($import, $languages);

        if ($request === null) {
            // Sabab allaqachon markFailed() ga yozilgan.
            return;
        }

        // ── 4) Tarjima ──
        //
        // AVVAL diskdagi oraliq nusxani tekshiramiz. U oldingi urinishda
        // tarjima MUVAFFAQIYATLI kelib, keyin bazaga yozish yiqilgan bo'lsa
        // paydo bo'ladi. Bo'lsa — Claude'ga umuman chiqmaymiz, chunki bu
        // tarjima uchun PUL ALLAQACHON TO'LANGAN.
        $article = $writer->recallTranslation($import, $request);

        // Saqlangan tarjima tekin, shuning uchun chegara faqat yangi so'rovga qo'yiladi.
        // Da'vodan KEYIN tekshiriladi: hisobga shu qatorning o'zi ham kiradi va
        // parallel worker'lar chegaradan birga oshib keta olmaydi.
        if ($article === null && DailyLimit::max() !== null && DailyLimit::used() > DailyLimit::max()) {
            Log::info('TranslateNewsImportJob: kunlik chegara tugadi, import ertaga qoldi', ['import_id' => $import->id]);
            $this->resetToPending();

            return;
        }

        if ($article === null) {
            try {
                $article = $translator->translate($request);
            } catch (TranslationException $e) {
                $this->handleTranslationFailure($e, $import, $request);

                return;
            } catch (Throwable $e) {
                // Kutilmagan xato (driver ichidagi bug va h.k.) — YUTMAYMIZ.
                // Qayta urinishga arziydi: status 'pending' ga qaytadi va
                // exception yuqoriga ketadi (oxirgi urinishda failed() ishlaydi).
                Log::error('TranslateNewsImportJob: tarjimada kutilmagan xato', array_merge(
                    $request->logContext(),
                    ['import_id' => $import->id, 'exception' => $e::class, 'error' => $e->getMessage()],
                ));

                $this->resetToPending();

                throw $e;
            }

            // ── 4b) Natijani DARHOL diskka qo'yamiz ──
            //
            // Shu satrgacha pul ketgan, lekin natija faqat xotirada. Keyingi
            // qadam yiqilib job qayta urinsa, saqlanmagan natija yo'qoladi va
            // tarjima IKKINCHI marta so'raladi. Shuning uchun yozishdan OLDIN.
            $writer->rememberTranslation($import, $request, $article);
        }

        // ── 5) Bazaga yozish ──
        try {
            $newsId = $writer->persist($import, $article, $languages);
        } catch (Throwable $e) {
            // DB nosozligi (deadlock, unique buzilishi) — vaqtinchalik bo'lishi
            // mumkin, shuning uchun 'pending' ga qaytarib qayta urinamiz.
            // Tarjimaning puli to'langan, lekin u 4b qadamda diskka
            // qo'yilgan — keyingi urinish uni o'qiydi va QAYTA TO'LAMAYDI.
            Log::error('TranslateNewsImportJob: natijani bazaga yozib bo\'lmadi', [
                'import_id' => $import->id,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            $this->resetToPending();

            throw $e;
        }

        if ($newsId === null) {
            // Hech bir til bazadagi faol tilga mos kelmadi — bu konfiguratsiya
            // xatosi, qayta urinish tuzatmaydi.
            $reason = 'Tarjima qilingan tillarning birortasi ham `languages` jadvalidagi faol til bilan mos kelmadi: '
                .implode(', ', $article->languages());

            $import->markFailed($reason);

            Log::error('TranslateNewsImportJob: '.$reason, [
                'import_id' => $import->id,
                'translated' => $article->languages(),
            ]);

            $alerts->send(
                key: 'translation.no_matching_language',
                title: '🈚 Tarjima: mos faol til topilmadi',
                body: "news_imports #{$import->id} — ".Str::limit($reason, 250),
                level: AlertService::LEVEL_CRITICAL,
                context: ['import_id' => $import->id],
            );

            return;
        }

        Log::info('TranslateNewsImportJob: import tarjima qilindi va nashr etildi', [
            'import_id' => $import->id,
            'news_id' => $newsId,
            'languages' => $article->languages(),
            'driver' => $article->meta['driver'] ?? null,
            'model' => $article->meta['model'] ?? null,
        ]);
    }

    /**
     * Oxirgi urinish ham muvaffaqiyatsiz tugaganda (yoki timeout'da) Laravel
     * shuni chaqiradi.
     *
     * HAR DOIM ishlashi kerak: aks holda qator 'processing' da qotib qoladi —
     * aynan n8n davridagi "jimgina yo'qolgan maqola" muammosi qaytadi.
     */
    public function failed(?Throwable $e): void
    {
        $message = $e?->getMessage() ?? 'Noma\'lum xato (job failed() ga sababsiz keldi)';

        $import = NewsImport::find($this->importId);

        if ($import !== null && $import->status !== 'completed') {
            $import->markFailed(Str::limit($message, 1000));
        }

        // Throttle kaliti ataylab UMUMIY (import ID emas): 50 ta import ketma-ket
        // yiqilsa, 50 ta Telegram xabari emas, sabab bo'yicha 1 ta kelsin.
        // Log esa har bir import uchun to'liq yoziladi (AlertService shuni kafolatlaydi).
        $reason = $e instanceof TranslationException
            ? (string) ($e->context()['reason'] ?? 'unknown')
            : 'unexpected';

        app(AlertService::class)->send(
            key: "translation.import_failed.{$reason}",
            title: '📰 Yangilik tarjimasi muvaffaqiyatsiz',
            body: "news_imports #{$this->importId} — ".Str::limit($message, 300),
            level: AlertService::LEVEL_CRITICAL,
            context: [
                'import_id' => $this->importId,
                'reason' => $reason,
                'exception' => $e?->getMessage(),
                'exception_class' => $e !== null ? $e::class : null,
                'translation_context' => $e instanceof TranslationException ? $e->context() : [],
            ],
        );
    }

    /* ─────────────────────────────────────────────────────
     * Ichki yordamchilar
     * ───────────────────────────────────────────────────── */

    /* ─────────────────────────────────────────────────────
     * O'qish/yozish mantig'i TranslationWriter ga ko'chirildi
     *
     * Sabab: AYNAN SHU mantiqni batch yo'l (BatchTranslationService) ham
     * ishlatadi. Job ichida `protected` qolsa, batch uni takrorlashga
     * majbur bo'lardi va ikki yo'l vaqt o'tib ajralib ketardi.
     * ───────────────────────────────────────────────────── */

    /**
     * TranslationException ni ikki yo'lga ajratadi:
     *   retryable  → status 'pending' ga qaytadi va job release() qilinadi;
     *   doimiy     → 'failed' ga yoziladi va job fail() qilinadi (failed() ishlaydi).
     */
    protected function handleTranslationFailure(
        TranslationException $e,
        NewsImport $import,
        TranslationRequest $request,
    ): void {
        $context = array_merge(
            $request->logContext(),
            $e->context(),
            ['import_id' => $import->id, 'attempt' => $this->attempts()],
        );

        // Uzun maqola — kutilgan holat, nosozlik emas: fail() har biri uchun
        // `failed_jobs` qatori va CRITICAL ogohlantirish tug'dirib, haqiqiy
        // nosozlikni ko'mib yuborardi. Sabab qatorning o'zida qoladi.
        if (($e->context()['reason'] ?? null) === 'too_long') {
            Log::warning('TranslateNewsImportJob: '.$e->getMessage(), $context);

            $import->markFailed($e->getMessage());

            return;
        }

        if ($e->isRetryable() && $this->attempts() < $this->tries) {
            $delay = $e->retryAfter() ?? $this->backoffFor($this->attempts());

            Log::warning(
                'TranslateNewsImportJob: vaqtinchalik tarjima xatosi, qayta urinamiz — '.$e->getMessage(),
                array_merge($context, ['retry_after' => $delay]),
            );

            // AVVAL 'pending', KEYIN release — aks holda keyingi urinish
            // "pending emas" deb jimgina chiqib ketadi.
            $this->resetToPending($e->getMessage());

            $this->release($delay);

            return;
        }

        if ($e->isRetryable()) {
            Log::error(
                'TranslateNewsImportJob: urinishlar tugadi, tarjima bajarilmadi — '.$e->getMessage(),
                $context,
            );
        } else {
            Log::error(
                'TranslateNewsImportJob: doimiy tarjima xatosi, qayta urinish ma\'nosiz — '.$e->getMessage(),
                $context,
            );
        }

        // 'failed' ga yozish va ogohlantirish failed() da bo'ladi — bu yerda
        // faqat job'ni yiqitamiz, ikki joyda ikki xil mantiq bo'lmasligi uchun.
        $this->fail($e);

        if ($this->job === null) {
            // Navbat konteksti yo'q (job to'g'ridan-to'g'ri chaqirilgan):
            // InteractsWithQueue::fail() bunday holatda HECH NARSA qilmaydi va
            // failed() ham chaqirilmaydi. Qator 'processing' da qotib
            // qolmasligi uchun o'zimiz yozamiz.
            $this->failed($e);
        }
    }

    /**
     * Qayta urinishdan oldin qatorni yana 'pending' ga qaytaradi.
     * Faqat 'processing' dan qaytaradi: oradagi vaqtda kimdir uni 'completed'
     * yoki 'failed' qilgan bo'lsa, ustidan yozmaymiz.
     */
    protected function resetToPending(?string $reason = null): void
    {
        $values = ['status' => 'pending'];

        if ($reason !== null) {
            $values['error_message'] = Str::limit($reason, 1000);
        }

        NewsImport::query()
            ->where('id', $this->importId)
            ->where('status', 'processing')
            ->update($values);
    }

    /**
     * Urinish raqamiga mos kutish (sekund).
     * config('translation.retry.backoff') ustun — sozlamalar kodda emas,
     * config'da tursin.
     */
    protected function backoffFor(int $attempt): int
    {
        /** @var list<int> $backoff */
        $backoff = (array) config('translation.retry.backoff', $this->backoff);

        if ($backoff === []) {
            $backoff = $this->backoff;
        }

        $index = max(0, $attempt - 1);

        return (int) ($backoff[$index] ?? end($backoff));
    }
}
