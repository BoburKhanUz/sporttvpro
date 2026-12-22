<?php

namespace App\Jobs;

use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use App\Services\LanguageService;
use App\Services\Monitoring\AlertService;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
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
    public function __construct(public int $importId) {}

    public function handle(Translator $translator, LanguageService $languages, AlertService $alerts): void
    {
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
        $request = $this->buildRequest($import, $languages);

        if ($request === null) {
            // Sabab allaqachon markFailed() ga yozilgan.
            return;
        }

        // ── 4) Tarjima ──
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

        // ── 5) Bazaga yozish ──
        try {
            $newsId = $this->persist($import, $article, $languages);
        } catch (Throwable $e) {
            // DB nosozligi (deadlock, unique buzilishi) — vaqtinchalik bo'lishi
            // mumkin, shuning uchun 'pending' ga qaytarib qayta urinamiz.
            // DIQQAT: bu yerda tarjima allaqachon qilingan va PULI TO'LANGAN;
            // qayta urinish uni qaytadan so'raydi. Shuning uchun yozish mantig'i
            // iloji boricha sodda va transaksiya ichida.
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

    /**
     * Tarjima so'rovini yig'adi. Tarjima qiladigan narsa bo'lmasa — importni
     * 'failed' ga o'tkazadi va null qaytaradi (jimgina chiqmaydi).
     */
    protected function buildRequest(NewsImport $import, LanguageService $languages): ?TranslationRequest
    {
        $targets = $this->targetLanguages($languages);

        if ($targets === []) {
            $reason = 'Maqsadli tillar ro\'yxati bo\'sh: config(\'translation.target_languages\') ham, '
                .'`languages` jadvalidagi faol tillar ham tarjima qilishga til bermadi.';

            $import->markFailed($reason);

            Log::error('TranslateNewsImportJob: '.$reason, ['import_id' => $import->id]);

            return null;
        }

        $request = TranslationRequest::fromImport($import, $targets);

        if ((bool) config('translation.skip_source_language', true)) {
            $request = $request->withoutSourceLanguage();
        }

        if ($request->targetLanguages === []) {
            $reason = "Manba tili ('{$import->source_language}') chiqarib tashlangach tarjima qiladigan til qolmadi.";

            $import->markFailed($reason);

            Log::warning('TranslateNewsImportJob: '.$reason, ['import_id' => $import->id]);

            return null;
        }

        if ($request->isEmpty()) {
            $reason = 'Manba maqolasi bo\'sh: sarlavha ham, matn ham yo\'q (parse buzilgan).';

            $import->markFailed($reason);

            Log::error('TranslateNewsImportJob: '.$reason, ['import_id' => $import->id]);

            return null;
        }

        return $request;
    }

    /**
     * Qaysi tillarga tarjima qilamiz: config ustun, bo'sh bo'lsa bazadagi
     * faol tillar (`languages.status = true`).
     *
     * @return list<string>
     */
    protected function targetLanguages(LanguageService $languages): array
    {
        /** @var list<string> $configured */
        $configured = (array) config('translation.target_languages', []);

        $codes = $configured !== []
            ? $configured
            : $languages->getEnabled()->pluck('code')->all();

        $normalized = [];

        foreach ($codes as $code) {
            $code = mb_strtolower(trim((string) $code));

            if ($code !== '' && ! in_array($code, $normalized, true)) {
                $normalized[] = $code;
            }
        }

        return $normalized;
    }

    /**
     * News + NewsTranslation qatorlarini yozadi va importni 'completed' qiladi.
     *
     * @return int|null News ID; null = birorta til ham bazadagi faol tilga
     *                  mos kelmadi (News umuman yaratilmaydi).
     */
    protected function persist(NewsImport $import, TranslatedArticle $article, LanguageService $languages): ?int
    {
        // code => id xaritasi. getEnabled() keshlangan Collection qaytaradi,
        // shuning uchun til boshiga so'rov yubormaymiz.
        $languageIds = [];

        foreach ($languages->getEnabled() as $language) {
            $languageIds[mb_strtolower((string) $language->code)] = (int) $language->id;
        }

        $writable = array_values(array_filter(
            $article->languages(),
            static fn (string $code): bool => isset($languageIds[$code]),
        ));

        $skipped = array_values(array_diff($article->languages(), $writable));

        if ($skipped !== []) {
            // Yutmaymiz: tarjima bor, lekin bazada bunday faol til yo'q.
            Log::warning('TranslateNewsImportJob: tarjima bor, lekin `languages` da faol til yo\'q', [
                'import_id' => $import->id,
                'skipped' => $skipped,
            ]);
        }

        if ($writable === []) {
            return null;
        }

        return DB::transaction(function () use ($import, $article, $languageIds, $writable): int {
            $news = News::create([
                'news_category_id' => $import->news_category_id,
                'sports_category_id' => $import->sports_category_id,
                'image_path' => $this->imagePathFor($import),
                'source_name' => $import->source_name,
                'source_url' => $import->source_url,
                'status' => (string) config('translation.publish_status', 'published'),
                'is_featured' => false,
                'published_at' => $import->source_published_at ?? now(),
            ]);

            foreach ($writable as $code) {
                $languageId = $languageIds[$code];
                $attributes = $article->toTranslationAttributes($code, $languageId);

                // `news_translations` da unique(language_id, slug) bor —
                // bir xil slug kelsa INSERT yiqiladi va butun transaksiya
                // bekor bo'ladi. Shuning uchun slugni shu yerda yagonalashtiramiz.
                $attributes['slug'] = $this->uniqueSlug(
                    (string) $attributes['slug'],
                    (string) $attributes['title'],
                    $languageId,
                );

                $attributes['title'] = Str::limit((string) $attributes['title'], 250, '');
                $attributes['meta_title'] = Str::limit((string) $attributes['meta_title'], 250, '');

                NewsTranslation::create(array_merge($attributes, ['news_id' => $news->id]));
            }

            $this->syncTags($news, $import);

            // Tarjima metasini (model, token, kesh) saqlaymiz — xarajatni
            // keyinchalik hisoblash va "kim tarjima qilgan" ni bilish uchun.
            $metadata = (array) ($import->metadata ?? []);
            $metadata['translation'] = $article->meta;

            if ($this->isAbsoluteUrl((string) $import->source_image_url)) {
                $metadata['source_image_url'] = $import->source_image_url;
            }

            $import->update([
                'status' => 'completed',
                'news_id' => $news->id,
                'error_message' => null,
                'metadata' => $metadata,
            ]);

            return (int) $news->id;
        });
    }

    /**
     * `news` uchun rasm yo'li.
     *
     * DIQQAT — LOYIHADAGI MAVJUD XATO: News::getImageUrlAttribute() shunday:
     *     asset('storage/'.$this->image_path)
     * ya'ni qiymat 'http' bilan boshlanishini TEKSHIRMAYDI. NewsImport ning
     * `source_image_url` esa TO'LIQ URL. n8n yo'li (NewsImportController::publish)
     * aynan shu to'liq URL ni `image_path` ga yozadi — natijada sahifada
     * `https://sporttv.pro/storage/https://cdn.../photo.jpg` degan SINGAN
     * rasm chiqadi.
     *
     * Shu xatoni TAKRORLAMASLIK uchun: to'liq URL sukut bo'yicha `image_path`
     * ga YOZILMAYDI (null qoladi — shablonlar `@if($news->image_path)` bilan
     * tekshiradi, ya'ni singan rasm o'rniga umuman rasmsiz chiqadi) va URL
     * `metadata.source_image_url` da saqlanib qoladi.
     *
     * News modeli tuzatilgach (yoki rasm storage'ga yuklab olingach)
     * `TRANSLATION_STORE_REMOTE_IMAGE_URL=true` bilan yoqiladi.
     */
    protected function imagePathFor(NewsImport $import): ?string
    {
        $url = (string) ($import->source_image_url ?? '');

        if ($url === '') {
            return null;
        }

        if (! $this->isAbsoluteUrl($url)) {
            // Nisbiy yo'l ('news/foo.jpg') — asset('storage/...') bilan to'g'ri ishlaydi.
            return $url;
        }

        if ((bool) config('translation.store_remote_image_url', false)) {
            return $url;
        }

        Log::warning('TranslateNewsImportJob: to\'liq URL `image_path` ga yozilmadi (singan rasm oldini olish)', [
            'import_id' => $import->id,
            'source_image_url' => $url,
        ]);

        return null;
    }

    protected function isAbsoluteUrl(string $url): bool
    {
        return Str::startsWith(mb_strtolower($url), ['http://', 'https://', '//']);
    }

    /**
     * unique(language_id, slug) ni buzmaydigan slug.
     *
     * Avval tarjimondan kelgan slug normallashtiriladi (Str::slug lotin bo'lmagan
     * belgilarni tashlaydi — bizga aynan shu kerak, URL uchun). Bo'sh chiqsa
     * sarlavhadan, u ham bo'sh chiqsa vaqt belgisidan yasaladi: slug ustuni
     * NOT NULL va bo'sh slug marshrutni buzadi.
     */
    protected function uniqueSlug(string $slug, string $title, int $languageId): string
    {
        $base = Str::slug($slug);

        if ($base === '') {
            $base = Str::slug($title);
        }

        if ($base === '') {
            $base = 'news-'.$this->importId.'-'.$languageId;
        }

        $base = Str::limit($base, 180, '');
        $candidate = $base;
        $suffix = 2;

        while (NewsTranslation::query()
            ->where('language_id', $languageId)
            ->where('slug', $candidate)
            ->exists()
        ) {
            $candidate = $base.'-'.$suffix;
            $suffix++;

            if ($suffix > 50) {
                // Amalda bo'lmaydi, lekin cheksiz tsikl qoldirmaymiz.
                $candidate = $base.'-'.Str::lower(Str::random(6));

                break;
            }
        }

        return $candidate;
    }

    /**
     * `news:parse` metadata ichiga yozib qo'ygan teglarni biriktiradi
     * (n8n yo'lidagi bilan bir xil xulq).
     */
    protected function syncTags(News $news, NewsImport $import): void
    {
        $slugs = (array) (($import->metadata ?? [])['suggested_tags'] ?? []);

        $slugs = array_values(array_unique(array_filter(array_map(
            static fn ($slug): string => Str::slug((string) $slug),
            $slugs,
        ))));

        if ($slugs === []) {
            return;
        }

        $ids = [];

        foreach ($slugs as $slug) {
            $ids[] = NewsTag::firstOrCreate(
                ['slug' => $slug],
                ['name' => ucwords(str_replace('-', ' ', $slug))],
            )->id;
        }

        $news->tags()->sync($ids);
    }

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
