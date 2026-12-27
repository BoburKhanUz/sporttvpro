<?php

namespace Tests\Feature;

use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTranslation;
use App\Services\LanguageService;
use App\Services\Translation\ClaudeTranslator;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Fakes\FakeTranslator;
use Tests\TestCase;

class TranslateNewsImportJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // LanguageService keshlaydi — testlar orasida eski tillar qolmasin.
        Cache::flush();

        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true, 'sort_order' => 1]);
        Language::create(['code' => 'uz', 'name' => 'O\'zbek', 'status' => true, 'sort_order' => 2]);
        Language::create(['code' => 'ru', 'name' => 'Русский', 'status' => true, 'sort_order' => 3]);

        config([
            'translation.enabled' => true,
            'translation.target_languages' => [],
            'translation.skip_source_language' => true,
            'translation.retry.backoff' => [60, 300, 900],
            'monitoring.telegram.enabled' => false,
            'monitoring.throttle.enabled' => false,
        ]);
    }

    private function makeImport(array $overrides = []): NewsImport
    {
        return NewsImport::create(array_merge([
            'source_url' => 'https://example.com/news/'.uniqid(),
            'source_name' => 'ESPN',
            'source_title' => 'Arsenal beat Chelsea 2:1',
            'source_content' => 'Full article body here.',
            'source_image_url' => 'https://cdn.example.com/photo.jpg',
            'source_published_at' => now()->subHour(),
            'source_language' => 'en',
            'status' => 'pending',
        ], $overrides));
    }

    /**
     * Job'ni konteyner orqali chaqiradi: `handle()` ga yangi bog'liqlik
     * qo'shilsa shu yordamchi SINMAYDI (aks holda har safar qo'lda
     * yangilash kerak bo'lardi). Faqat `Translator` soxtalashtiriladi —
     * qolganini konteyner o'zi hal qiladi.
     */
    private function runJob(TranslateNewsImportJob $job, Translator $translator): TranslateNewsImportJob
    {
        $this->app->call([$job, 'handle'], ['translator' => $translator]);

        return $job;
    }

    /* ───────────────────── muvaffaqiyatli yo'l ───────────────────── */

    public function test_pending_import_tarjima_qilinib_nashr_etiladi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $import->refresh();

        $this->assertSame('completed', $import->status);
        $this->assertNotNull($import->news_id);
        $this->assertSame(1, $translator->calls);

        // Manba tili ('en') maqsadli tillardan chiqarilgan
        $this->assertSame(['uz', 'ru'], $translator->lastRequest->targetLanguages);

        $news = News::findOrFail($import->news_id);
        $this->assertSame('published', $news->status);
        $this->assertSame('ESPN', $news->source_name);
        $this->assertEqualsWithDelta(
            $import->source_published_at->timestamp,
            $news->published_at->timestamp,
            1,
        );

        $translations = NewsTranslation::where('news_id', $news->id)->get();
        $this->assertCount(2, $translations);

        $uzId = Language::where('code', 'uz')->value('id');
        $uz = $translations->firstWhere('language_id', $uzId);
        $this->assertSame('Sarlavha (uz)', $uz->title);
        $this->assertSame('sarlavha-uz', $uz->slug);
        $this->assertSame('<p>Matn (uz)</p>', $uz->content);
        $this->assertSame('Tavsif (uz)', $uz->meta_description);

        // Tarjima metasi saqlandi (xarajatni keyin hisoblash uchun)
        $this->assertSame('fake', $import->metadata['translation']['driver']);
    }

    public function test_config_dagi_target_tillar_bazadan_ustun_turadi(): void
    {
        config(['translation.target_languages' => ['ru']]);

        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame(['ru'], $translator->lastRequest->targetLanguages);
        $this->assertCount(1, NewsTranslation::all());
    }

    public function test_bazada_yoq_til_tashlab_yuboriladi_lekin_qolganlari_yoziladi(): void
    {
        $import = $this->makeImport();

        $translator = new FakeTranslator(new TranslatedArticle([
            'uz' => ['title' => 'T', 'slug' => 's-uz', 'body' => 'B', 'meta_description' => 'M'],
            'de' => ['title' => 'T', 'slug' => 's-de', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame('completed', $import->refresh()->status);
        $this->assertCount(1, NewsTranslation::all());
    }

    public function test_bironta_ham_til_mos_kelmasa_news_yaratilmaydi_va_failed_boladi(): void
    {
        $import = $this->makeImport();

        $translator = new FakeTranslator(new TranslatedArticle([
            'de' => ['title' => 'T', 'slug' => 's-de', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $import->refresh();

        $this->assertSame('failed', $import->status);
        $this->assertNull($import->news_id);
        $this->assertCount(0, News::all());
    }

    /* ───────────────────── poyga (race) himoyasi ───────────────────── */

    public function test_pending_bolmagan_import_tegilmaydi(): void
    {
        $import = $this->makeImport(['status' => 'processing']);
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame(0, $translator->calls);
        $this->assertSame('processing', $import->refresh()->status);
        $this->assertCount(0, News::all());
    }

    public function test_ochirilgan_import_jimgina_otkazib_yuboriladi(): void
    {
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob(999999))->withFakeQueueInteractions(), $translator);

        $this->assertSame(0, $translator->calls);
    }

    public function test_tarjima_ochirilgan_bolsa_import_pending_da_qoladi(): void
    {
        config(['translation.enabled' => false]);

        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame(0, $translator->calls);
        $this->assertSame('pending', $import->refresh()->status);
    }

    /* ───────────────────── xatolar ───────────────────── */

    public function test_vaqtinchalik_xato_release_qiladi_va_status_pending_ga_qaytadi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator(TranslationException::serverError('claude-opus-4-8', 503));

        $job = $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        // Eng muhimi: 'processing' da QOTIB QOLMAYDI, aks holda keyingi
        // urinish "pending emas" deb jimgina chiqib ketardi.
        $this->assertSame('pending', $import->refresh()->status);
        $job->assertReleased(60);
        $job->assertNotFailed();
    }

    public function test_429_da_retry_after_sarlavhasi_backoff_dan_ustun_turadi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator(TranslationException::rateLimited('claude-opus-4-8', 42));

        $job = $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $job->assertReleased(42);
        $this->assertSame('pending', $import->refresh()->status);
    }

    public function test_doimiy_xato_jobni_yiqitadi_va_qayta_urinilmaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator(TranslationException::badRequest('claude-opus-4-8', 'sxema xato'));

        $job = $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $job->assertFailed();
        $job->assertNotReleased();
    }

    public function test_kutilmagan_xato_statusni_pending_ga_qaytarib_yuqoriga_otiladi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator(new RuntimeException('driver ichida bug'));

        $this->expectException(RuntimeException::class);

        try {
            $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);
        } finally {
            $this->assertSame('pending', $import->refresh()->status);
        }
    }

    public function test_failed_metodi_statusni_yozadi_va_ogohlantirish_yuboradi(): void
    {
        config([
            'monitoring.telegram.enabled' => true,
            'monitoring.telegram.token' => 'test-token',
            'monitoring.telegram.chat_id' => '-100123',
        ]);

        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $import = $this->makeImport(['status' => 'processing']);

        (new TranslateNewsImportJob($import->id))
            ->failed(TranslationException::badRequest('claude-opus-4-8', 'sxema xato'));

        $import->refresh();

        $this->assertSame('failed', $import->status);
        $this->assertStringContainsString('sxema xato', (string) $import->error_message);
        $this->assertSame(1, $import->retry_count);

        Http::assertSent(fn ($request) => str_contains($request['text'], (string) $import->id));
    }

    public function test_failed_metodi_completed_importni_buzmaydi(): void
    {
        $import = $this->makeImport(['status' => 'completed']);

        (new TranslateNewsImportJob($import->id))->failed(new RuntimeException('kech kelgan xato'));

        $this->assertSame('completed', $import->refresh()->status);
    }

    /* ───────────────────── slug va rasm ───────────────────── */

    public function test_takrorlangan_slug_yagonalashtiriladi(): void
    {
        $uzId = Language::where('code', 'uz')->value('id');

        $existing = News::create(['status' => 'published', 'published_at' => now()]);
        NewsTranslation::create([
            'news_id' => $existing->id,
            'language_id' => $uzId,
            'title' => 'Eski',
            'slug' => 'sarlavha-uz',
            'content' => 'Eski matn',
        ]);

        $import = $this->makeImport();

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $this->assertSame('completed', $import->refresh()->status);

        $slug = NewsTranslation::where('news_id', $import->news_id)
            ->where('language_id', $uzId)
            ->value('slug');

        $this->assertSame('sarlavha-uz-2', $slug);
    }

    /**
     * TARIX: ilgari bu test `assertNull($news->image_path)` ni tekshirardi,
     * chunki `News::getImageUrlAttribute()` qiymat 'http' bilan boshlanishini
     * TEKSHIRMASDAN `asset('storage/'.$path)` qilardi — to'liq URL yozilsa
     * sahifada `https://sporttv.pro/storage/https://cdn.../photo.jpg` degan
     * singan manzil chiqardi. O'shanda yagona xavfsiz yo'l rasmni umuman
     * yozmaslik edi (`store_remote_image_url` sukut bo'yicha false).
     *
     * Accessor TUZATILGANDAN keyin cheklov kerak emas: endi tashqi URL
     * o'zgarishsiz o'tadi. Test shartnomani KUCHAYTIRDI — avval "yozilmaydi"
     * ni tekshirardi, endi "yoziladi VA to'g'ri chiqadi" ni tekshiradi.
     */
    public function test_toliq_url_saqlanadi_va_buzilmay_chiqadi(): void
    {
        $import = $this->makeImport(['source_image_url' => 'https://cdn.example.com/photo.jpg']);

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $import->refresh();
        $news = News::findOrFail($import->news_id);

        $this->assertSame('https://cdn.example.com/photo.jpg', $news->image_path);

        // ASOSIY TEKSHIRUV: accessor 'storage/' ni OLDIGA QO'SHMASLIGI kerak.
        $this->assertSame('https://cdn.example.com/photo.jpg', $news->image_url);
        $this->assertStringNotContainsString('storage/https', (string) $news->image_url);

        $this->assertSame('https://cdn.example.com/photo.jpg', $import->metadata['source_image_url']);
    }

    /** Eski, cheklovchi xulq-atvor hamon FLAG bilan qaytariladi. */
    public function test_flag_ochirilganda_toliq_url_yozilmaydi(): void
    {
        config(['translation.store_remote_image_url' => false]);

        $import = $this->makeImport(['source_image_url' => 'https://cdn.example.com/photo.jpg']);

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $import->refresh();

        $this->assertNull(News::findOrFail($import->news_id)->image_path);
        $this->assertSame('https://cdn.example.com/photo.jpg', $import->metadata['source_image_url']);
    }

    public function test_nisbiy_rasm_yoli_image_path_ga_yoziladi(): void
    {
        $import = $this->makeImport(['source_image_url' => 'news/photo.jpg']);

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $news = News::findOrFail($import->refresh()->news_id);

        $this->assertSame('news/photo.jpg', $news->image_path);
    }

    public function test_flag_yoqilganda_toliq_url_saqlanadi(): void
    {
        config(['translation.store_remote_image_url' => true]);

        $import = $this->makeImport(['source_image_url' => 'https://cdn.example.com/photo.jpg']);

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $news = News::findOrFail($import->refresh()->news_id);

        $this->assertSame('https://cdn.example.com/photo.jpg', $news->image_path);
    }

    /* ───────────────────── bo'sh / nosoz manba ───────────────────── */

    public function test_bosh_manba_tarjimaga_yuborilmaydi(): void
    {
        $import = $this->makeImport(['source_title' => '', 'source_content' => '']);
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame(0, $translator->calls);
        $this->assertSame('failed', $import->refresh()->status);
    }

    public function test_manba_tili_yagona_til_bolsa_failed_boladi(): void
    {
        config(['translation.target_languages' => ['en']]);

        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), $translator);

        $this->assertSame(0, $translator->calls);
        $this->assertSame('failed', $import->refresh()->status);
    }

    public function test_metadata_dagi_teglar_biriktiriladi(): void
    {
        $import = $this->makeImport(['metadata' => ['suggested_tags' => ['premier-league', 'arsenal']]]);

        $this->runJob((new TranslateNewsImportJob($import->id))->withFakeQueueInteractions(), new FakeTranslator);

        $news = News::with('tags')->findOrFail($import->refresh()->news_id);

        $this->assertSame(['arsenal', 'premier-league'], $news->tags->pluck('slug')->sort()->values()->all());
    }

    public function test_container_translator_interfeysini_claude_ga_boglaydi(): void
    {
        $this->assertInstanceOf(
            ClaudeTranslator::class,
            $this->app->make(Translator::class),
        );

        // bind, singleton EMAS — har safar yangi nusxa
        $this->assertNotSame($this->app->make(Translator::class), $this->app->make(Translator::class));
    }
}
