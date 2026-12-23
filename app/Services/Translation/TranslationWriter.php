<?php

namespace App\Services\Translation;

use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use App\Services\LanguageService;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * `news_imports` ni `TranslationRequest` ga aylantiradi va tarjima natijasini
 * `News` + `NewsTranslation` ga yozadi.
 *
 * NEGA ALOHIDA KLASS: bu mantiqni IKKI yo'l ishlatadi —
 *   • TranslateNewsImportJob  (sync: bitta maqola, darhol)
 *   • BatchTranslationService (batch: 50% arzon, natija soatlardan keyin)
 * Ilgari u job ichida `protected` edi, ya'ni batch yo'l uni takrorlashga
 * majbur bo'lardi. Takrorlansa ikki yo'l vaqt o'tib AJRALIB KETARDI —
 * masalan slug normallashtirish faqat bir joyda tuzatilib, batch orqali
 * kelgan maqolalar buzuq slug bilan chiqaverardi. Shuning uchun bitta manba.
 */
class TranslationWriter
{
    /**
     * Tarjima so'rovini yig'adi. Tarjima qiladigan narsa bo'lmasa — importni
     * 'failed' ga o'tkazadi va null qaytaradi (jimgina chiqmaydi).
     */
    public function buildRequest(NewsImport $import, LanguageService $languages): ?TranslationRequest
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

    /* ─────────────────────────────────────────────────────
     * Oraliq saqlash — qayta urinishda IKKI MARTA TO'LAMASLIK uchun
     * ───────────────────────────────────────────────────── */

    /**
     * Saqlangan natija qaysi shartlar uchun olinganini belgilaydigan barmoq izi.
     *
     * QOIDA: prompt'ga tushadigan HAR BIR maydon shu yerda bo'lishi shart.
     * Bo'lmasa prompt o'zgargan holda eski natija qayta ishlatiladi — ya'ni
     * himoya noto'g'ri ma'lumot berib qo'yadi. Hozircha ular:
     *   sourceTitle, sourceContent, sourceLanguage, sportContext, sourceName
     * (ClaudeTranslator::buildUserPrompt() ga qarang) + maqsadli tillar va
     * model. `sourceUrl` prompt'ga TUSHMAYDI, shuning uchun yo'q.
     *
     * Nega bu optimizatsiya xavfsiz: 4-til qo'shilsa 3-tillik natija chala
     * bo'ladi, model almashsa sifat boshqacha — ikkala holatda ham barmoq
     * izi o'zgaradi va tarjima QAYTA so'raladi.
     *
     * Tillar SARALANADI: ro'yxat tartibi mazmunni o'zgartirmaydi, shuning
     * uchun faqat tartib almashgani uchun qayta to'lash bejiz bo'lardi.
     */
    public function fingerprintFor(TranslationRequest $request): string
    {
        $languages = $request->targetLanguages;
        sort($languages);

        return hash('sha256', implode('|', [
            $request->sourceTitle,
            $request->sourceContent,
            $request->sourceLanguage,
            (string) $request->sportContext,
            (string) $request->sourceName,
            implode(',', $languages),
            (string) config('translation.model', ''),
        ]));
    }

    /**
     * Tarjimani bazaga YOZISHDAN OLDIN diskka qo'yadi.
     *
     * Bu qadam PUL BILAN bog'liq: shu paytda Claude'ga allaqachon to'langan,
     * lekin natija hali hech qayerda yo'q. Keyingi qadam (persist) yiqilsa
     * va bu yozuv bo'lmasa — qayta urinish tarjimani BOSHIDAN so'raydi, ya'ni
     * ikkinchi marta to'laymiz ($tries = 3 bo'lgani uchun eng yomoni 3×).
     *
     * Saqlashning o'zi yiqilsa EXCEPTION OTILMAYDI: aks holda muvaffaqiyatli
     * tarjima faqat keshlash xatosi tufayli yo'qolardi. Lekin jimgina ham
     * o'tmaymiz — log'ga yozamiz, chunki bu "qayta to'lov himoyasi
     * ishlamayapti" degani.
     */
    public function rememberTranslation(
        NewsImport $import,
        TranslationRequest $request,
        TranslatedArticle $article,
    ): void {
        try {
            $this->storePayload($import, $article->toArray(), $this->fingerprintFor($request));
        } catch (\Throwable $e) {
            Log::warning('Tarjima natijasi oraliq saqlanmadi — qayta urinishda pul 2× ketishi mumkin', [
                'import_id' => $import->getKey(),
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Haqiqiy yozish qadami — ALOHIDA metod, chunki yuqoridagi `try/catch`
     * aynan shuni o'rab turadi. Testda uni almashtirib himoyaning ishlashini
     * tekshirish mumkin (butun `rememberTranslation()` ni almashtirsak,
     * himoyaning o'zi ham yo'qolib, test hech narsani sinamay qolardi).
     *
     * @param  array<string, mixed>  $payload
     */
    protected function storePayload(NewsImport $import, array $payload, string $fingerprint): void
    {
        $import->forceFill([
            'translation_payload' => $payload,
            'translation_fingerprint' => $fingerprint,
        ])->save();
    }

    /**
     * Oldingi urinishdan qolgan tarjimani qaytaradi (bo'lsa).
     *
     * null = qayta so'rash kerak. Buzuq payload ham null qaytaradi — yarim
     * ma'lumot bilan maqola yozgandan ko'ra qayta to'lagan afzal.
     */
    public function recallTranslation(NewsImport $import, TranslationRequest $request): ?TranslatedArticle
    {
        $payload = $import->translation_payload;

        if (! is_array($payload) || $payload === []) {
            return null;
        }

        if ($import->translation_fingerprint !== $this->fingerprintFor($request)) {
            // Shartlar o'zgargan (til qo'shildi / model almashdi / matn
            // yangilandi) — eski natija yaroqsiz.
            Log::info('Saqlangan tarjima eskirgan — qaytadan so\'raladi', [
                'import_id' => $import->getKey(),
            ]);

            return null;
        }

        try {
            $article = TranslatedArticle::fromArray($payload);
        } catch (\Throwable $e) {
            Log::warning('Saqlangan tarjima o\'qilmadi — qaytadan so\'raladi', [
                'import_id' => $import->getKey(),
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if ($article->isEmpty()) {
            return null;
        }

        Log::info('Saqlangan tarjima qayta ishlatildi — Claude\'ga qayta to\'lanmadi', [
            'import_id' => $import->getKey(),
            'languages' => $article->languages(),
        ]);

        return $article;
    }

    /**
     * News + NewsTranslation qatorlarini yozadi va importni 'completed' qiladi.
     *
     * @return int|null News ID; null = birorta til ham bazadagi faol tilga
     *                  mos kelmadi (News umuman yaratilmaydi).
     */
    public function persist(NewsImport $import, TranslatedArticle $article, LanguageService $languages): ?int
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
                // Oraliq nusxa endi KERAK EMAS — matn News va NewsTranslation
                // da. Tozalamasak maqola matni ikki joyda turardi va jadval
                // bejiz shishardi. TRANSAKSIYA ICHIDA: yozish bekor bo'lsa
                // nusxa ham joyida qoladi, ya'ni pul himoyasi buzilmaydi.
                'translation_payload' => null,
                'translation_fingerprint' => null,
            ]);

            return (int) $news->id;
        });
    }

    /**
     * `news` uchun rasm yo'li.
     *
     * TARIX: ilgari `News::getImageUrlAttribute()` qiymat 'http' bilan
     * boshlanishini TEKSHIRMAY `asset('storage/'.$path)` qilardi, shuning
     * uchun to'liq URL sahifada `.../storage/https://cdn.../photo.jpg` degan
     * SINGAN manzilga aylanardi. O'sha paytda to'liq URL `image_path` ga
     * ataylab yozilmasdi.
     *
     * Accessor tuzatilgandan keyin (`str_starts_with($path, 'http')` →
     * URL o'zgarishsiz qaytadi) cheklovga hojat qolmadi, shuning uchun
     * `TRANSLATION_STORE_REMOTE_IMAGE_URL` sukut bo'yicha TRUE.
     *
     * Flag saqlanib qolgan: rasmlar `storage/` ga yuklab olinadigan bo'lsa
     * yoki tashqi CDN'ga bog'lanish istalmasa, uni false qilish kifoya —
     * URL har holda `metadata.source_image_url` da qoladi.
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
}
