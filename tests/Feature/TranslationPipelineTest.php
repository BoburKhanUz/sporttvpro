<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Console\Commands\TranslateImportsCommand;
use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTranslation;
use App\Services\Translation\ClaudeTranslator;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Throwable;

/**
 * UCHDAN-UCHIGA (end-to-end) zanjir testi:
 *
 *   news_imports(pending) → news:translate → TranslateNewsImportJob
 *                         → News + NewsTranslation → status 'completed'
 *
 * ─────────────── BU TEST TranslateNewsImportJobTest DAN NIMASI BILAN FARQ QILADI ───────────────
 * U yerda job `handle($translator, ...)` ga soxta tarjimon QO'LDA uzatiladi.
 * Bu yerda esa hech narsa qo'lda uzatilmaydi: tarjimon KONTEYNERGA bog'lanadi
 * va job `dispatchSync()` orqali Laravel ning o'z resolver'i bilan ishga
 * tushadi. Ya'ni bu test AppServiceProvider dagi binding, buyruq, job va DB
 * yozish qatlamini BIRGALIKDA tekshiradi — ulanish uzilsa shu yerda bilinadi.
 *
 * ─────────────── TARMOQ ───────────────
 * Claude SDK klienti umuman YARATILMAYDI: `Translator` interfeysi konteynerda
 * anonim klass bilan almashtiriladi, shuning uchun `ClaudeTranslator` va
 * `Anthropic\Client` bu testda hech qachon ishga tushmaydi.
 * Qo'shimcha himoya sifatida Http::preventStrayRequests() ham yoqilgan —
 * tasodifan tarmoqqa chiqilsa test YIQILADI, jimgina o'tmaydi.
 */
class TranslationPipelineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Konteynerga bog'langan soxta tarjimon — assert'lar shu nusxa ustidan
     * qilinadi (nechta marta chaqirildi, qaysi tillar so'ralgan).
     */
    private PipelineSpyTranslator $spy;

    protected function setUp(): void
    {
        parent::setUp();

        // Tasodifiy tarmoq so'rovi bo'lsa — test yiqilsin, jimgina o'tmasin.
        Http::preventStrayRequests();

        // LanguageService 1 soat keshlaydi — testlar orasida eski tillar qolmasin.
        Cache::flush();

        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true, 'sort_order' => 1]);
        Language::create(['code' => 'uz', 'name' => 'O\'zbek', 'status' => true, 'sort_order' => 2]);
        Language::create(['code' => 'ru', 'name' => 'Русский', 'status' => true, 'sort_order' => 3]);

        config([
            'translation.enabled' => true,
            'translation.target_languages' => [],
            'translation.skip_source_language' => true,
            'translation.retry.max_attempts' => 3,
            'translation.retry.backoff' => [60, 300, 900],
            // Telegram o'chirilgan: AlertService tarmoqqa chiqmasin.
            'monitoring.telegram.enabled' => false,
            'monitoring.throttle.enabled' => false,
        ]);

        $this->spy = new PipelineSpyTranslator;

        // ASOSIY NUQTA: job endi konteynerdan AYNAN shu nusxani oladi.
        $this->app->instance(Translator::class, $this->spy);
    }

    private function makeImport(array $overrides = []): NewsImport
    {
        return NewsImport::create(array_merge([
            'source_url' => 'https://example.com/news/'.uniqid(),
            'source_name' => 'BBC Sport',
            'source_title' => 'Arsenal beat Chelsea 2:1',
            'source_content' => 'Full article body here.',
            'source_published_at' => now()->subHour(),
            'source_language' => 'en',
            'status' => 'pending',
        ], $overrides));
    }

    /**
     * `created_at` / `updated_at` ni ortga suradi.
     *
     * Query builder orqali — Eloquent `update()` bu ustunlarni $fillable da
     * topmaydi (strict rejimda MassAssignmentException) va ustiga `updated_at`
     * ni avtomatik qaytadan yozib yuboradi.
     */
    private function ageImport(NewsImport $import, ?int $createdMinutesAgo = null, ?int $updatedMinutesAgo = null): void
    {
        $values = [];

        if ($createdMinutesAgo !== null) {
            $values['created_at'] = now()->subMinutes($createdMinutesAgo);
        }

        if ($updatedMinutesAgo !== null) {
            $values['updated_at'] = now()->subMinutes($updatedMinutesAgo);
        }

        NewsImport::query()->whereKey($import->getKey())->update($values);
    }

    /* ═══════════════════════ 1. TO'LIQ ZANJIR ═══════════════════════ */

    public function test_pending_import_buyruq_orqali_news_va_tarjimalarga_aylanadi(): void
    {
        $import = $this->makeImport();

        // --sync: job shu yerda, konteyner resolver'i bilan bajariladi.
        $this->artisan('news:translate', ['--sync' => true])->assertSuccessful();

        $import->refresh();

        $this->assertSame('completed', $import->status, 'Import "completed" bo\'lishi kerak edi.');
        $this->assertNotNull($import->news_id, 'news_id to\'ldirilmagan — zanjir uzilgan.');
        $this->assertNull($import->error_message);

        // Tarjimon konteynerdan olindi va AYNAN BIR MARTA chaqirildi.
        $this->assertSame(1, $this->spy->calls);

        // Manba tili ('en') chiqarib tashlangan — bekorga token sarflanmaydi.
        $this->assertSame(['uz', 'ru'], $this->spy->lastRequest->targetLanguages);

        $news = News::findOrFail($import->news_id);

        // Har faol (manba bo'lmagan) til uchun bittadan qator.
        $translations = NewsTranslation::where('news_id', $news->id)->get();
        $this->assertCount(2, $translations);

        $languageIds = Language::pluck('id', 'code');

        foreach (['uz', 'ru'] as $code) {
            $row = $translations->firstWhere('language_id', $languageIds[$code]);

            $this->assertNotNull($row, "'{$code}' tili uchun NewsTranslation yo'q.");
            $this->assertSame("Sarlavha ({$code})", $row->title);
            $this->assertSame("<p>Matn ({$code})</p>", $row->content);
            $this->assertNotSame('', (string) $row->slug, 'slug bo\'sh — marshrut buziladi.');
        }

        // 'en' faol til, lekin manba tili — tarjima qilinmaydi.
        $this->assertNull($translations->firstWhere('language_id', $languageIds['en']));
    }

    /* ═══════════════════ 2. ATOMARLIK — ENG MUHIM ═══════════════════ */

    /**
     * ENG MUHIM TEST. Bitta import ikki marta job'ga tushsa (ikkita worker,
     * yoki cron qulfi tugab qayta uzatgan), tarjima IKKI MARTA chaqirilmasligi
     * kerak — aks holda har maqola uchun IKKI MARTA pul to'laymiz va ikkita
     * News yozuvi paydo bo'ladi.
     *
     * Himoya: job ichidagi shartli UPDATE ('pending' → 'processing').
     */
    public function test_ikki_marta_dispatch_qilinsa_tarjima_faqat_bir_marta_chaqiriladi(): void
    {
        $import = $this->makeImport();

        TranslateNewsImportJob::dispatchSync($import->id);
        TranslateNewsImportJob::dispatchSync($import->id);

        $this->assertSame(
            1,
            $this->spy->calls,
            'Tarjima IKKI MARTA chaqirildi — da\'vo (claim) atomar emas, har maqola uchun ikki marta pul to\'laymiz.'
        );

        // Ikkinchi yurish ikkinchi News/tarjima yasamagan.
        $this->assertSame(1, News::count());
        $this->assertSame(2, NewsTranslation::count());

        $import->refresh();
        $this->assertSame('completed', $import->status);
    }

    /**
     * HAQIQIY POYGA — shartli UPDATE ning O'ZINI tekshiradi.
     *
     * ─────────── NEGA YUQORIDAGI TEST YETARLI EMAS ───────────
     * Ketma-ket ikki `dispatchSync()` da ikkinchi job'ni job boshidagi
     * `if (! $import->isPending()) return;` TEKSHIRUVI ushlab qoladi (qator
     * allaqachon 'completed'). Ya'ni atomar UPDATE ga NAVBAT KELMAYDI —
     * da'voni ataylab buzib ko'rganda ham o'sha test o'taverdi (tekshirildi).
     *
     * Haqiqiy poygada esa ikkala worker ham qatorni HALI 'pending' ekanida
     * o'qib ulguradi, keyin ikkalasi ham da'vo qilishga uriniadi. Ana o'sha
     * oynani shu yerda soxtalashtiramiz: `retrieved` model hodisasi orqali
     * AYNAN birinchi job qatorni o'qib bo'lgan paytda (status hamon 'pending')
     * ikkinchi worker'ni ishga tushiramiz. U da'voni oladi va tarjimani
     * bajaradi; birinchisi qaytib kelganda uning UPDATE'i 0 qator o'zgartirishi
     * va u JIMGINA chiqib ketishi SHART.
     *
     * Da'vodan `where('status', 'pending')` shartini olib tashlasangiz, bu test
     * YIQILADI (calls = 2) — ya'ni unda tish bor.
     */
    public function test_ikki_worker_bir_vaqtda_davo_qilsa_faqat_bittasi_tarjima_qiladi(): void
    {
        $import = $this->makeImport();

        $raced = false;

        // Birinchi job qatorni o'qigan zahoti — "ikkinchi worker" keladi.
        // Shu daqiqada DB dagi status HAMON 'pending'.
        NewsImport::retrieved(function (NewsImport $model) use ($import, &$raced): void {
            if ($raced || (int) $model->getKey() !== (int) $import->id) {
                return;
            }

            $raced = true;

            TranslateNewsImportJob::dispatchSync($import->id);
        });

        TranslateNewsImportJob::dispatchSync($import->id);

        $this->assertTrue($raced, 'Poyga umuman yuzaga kelmadi — test o\'z vazifasini bajarmadi.');

        $this->assertSame(
            1,
            $this->spy->calls,
            'Ikkala worker ham tarjima qildi — da\'vo (claim) atomar EMAS. '
            .'Bitta maqola uchun ikki marta Claude API puli to\'lanadi.'
        );

        // Ikkinchi News yozuvi ham, ikki komplekt tarjima ham bo'lmasligi kerak.
        $this->assertSame(1, News::count());
        $this->assertSame(2, NewsTranslation::count());

        $import->refresh();
        $this->assertSame('completed', $import->status);
        $this->assertNotNull($import->news_id);
    }

    /* ═════════════════ 3. QAYTA URINISH / XATO YO'LLARI ═════════════════ */

    /**
     * Vaqtinchalik xatoda qator 'processing' da QOTIB QOLMASLIGI kerak —
     * aks holda keyingi urinish "pending emas" deb jimgina chiqib ketadi va
     * maqola abadiy osilib qoladi (aynan n8n davridagi muammo).
     */
    public function test_retryable_xato_release_qiladi_va_status_pending_ga_qaytadi(): void
    {
        $import = $this->makeImport();

        $this->spy->throw = TranslationException::rateLimited('429 Too Many Requests', retryAfter: 42);

        $job = (new TranslateNewsImportJob($import->id))->withFakeQueueInteractions();

        $this->app->call([$job, 'handle']);

        $job->assertReleased(42);

        $import->refresh();

        $this->assertSame('pending', $import->status, 'Qator "processing" da qotib qoldi — keyingi urinish uni olmaydi.');
        $this->assertNotNull($import->error_message);
        $this->assertSame(0, News::count());
    }

    /**
     * Doimiy xato (400, 401, buzuq JSON) qayta urinishdan tuzalmaydi:
     * qator 'failed' bo'lib TO'XTASHI va sabab yozilishi kerak.
     *
     * DIQQAT — NEGA `withFakeQueueInteractions()` EMAS, `dispatchSync()`:
     * job doimiy xatoda `$this->fail($e)` chaqiradi, status'ni esa `failed()`
     * yozadi. Haqiqiy navbatda `Illuminate\Queue\Jobs\Job::fail()` job
     * nusxasining `failed()` metodini CHAQIRADI (vendor Job.php:218), lekin
     * test uchun mo'ljallangan `FakeJob::fail()` faqat bayroq qo'yadi va
     * `failed()` ni CHAQIRMAYDI. Ya'ni fake bilan tekshirsak, qator
     * 'processing' da qolgandek ko'rinadi va test yolg'on gapiradi.
     * `SyncJob` esa `Job` dan meros oladi — shuning uchun `dispatchSync()`
     * haqiqiy zanjirni tekshiradi.
     */
    public function test_doimiy_xato_statusni_failed_qiladi_va_sababni_yozadi(): void
    {
        $import = $this->makeImport();

        $this->spy->throw = TranslationException::invalidJson('spy-model', '{"uz": ', 'Syntax error');

        $this->assertFalse(
            $this->spy->throw->isRetryable(),
            'invalidJson retryable bo\'lmasligi kerak — aks holda bekorga qayta urinamiz.'
        );

        TranslateNewsImportJob::dispatchSync($import->id);

        $import->refresh();

        $this->assertSame(
            'failed',
            $import->status,
            'Doimiy xatodan keyin qator "processing" da qotib qoldi — failed() zanjiri uzilgan.'
        );
        $this->assertNotNull($import->error_message);
        $this->assertStringContainsString('JSON', $import->error_message);
        $this->assertSame(0, News::count());
        $this->assertNull($import->news_id);

        // Doimiy xato — faqat bitta urinish, qayta so'rov yuborilmagan.
        $this->assertSame(1, $this->spy->calls);
    }

    /* ═══════════════════════ 4. imports:reap ═══════════════════════ */

    public function test_reap_qotgan_processing_ni_pending_ga_qaytaradi(): void
    {
        $import = $this->makeImport(['status' => 'processing', 'retry_count' => 0]);

        // 'updated_at' ni ortga suramiz — qator "qotgan" hisoblansin.
        // Eloquent update() EMAS: `updated_at` $fillable da yo'q va strict
        // rejimda MassAssignmentException beradi; query builder esa modelni
        // chetlab o'tadi va timestamp'ni qaytadan yozmaydi.
        $this->ageImport($import, updatedMinutesAgo: 180);

        $this->artisan('imports:reap', ['--stuck' => 30])->assertSuccessful();

        $import->refresh();

        $this->assertSame('pending', $import->status);
        // Cheksiz pending→processing→pending aylanishini to'xtatadigan hisoblagich.
        $this->assertSame(1, (int) $import->retry_count);
    }

    public function test_reap_urinishlar_tugaganda_failed_qiladi(): void
    {
        $import = $this->makeImport([
            'status' => 'processing',
            'retry_count' => 3, // config translation.retry.max_attempts = 3
        ]);

        $this->ageImport($import, updatedMinutesAgo: 180);

        $this->artisan('imports:reap', ['--stuck' => 30])->assertSuccessful();

        $import->refresh();

        $this->assertSame('failed', $import->status, 'Urinishlar tugagan qator "failed" bo\'lib to\'xtashi kerak.');
        $this->assertNotNull($import->error_message);
    }

    public function test_reap_dry_run_bazaga_tegmaydi(): void
    {
        $import = $this->makeImport(['status' => 'processing', 'retry_count' => 1]);

        $this->ageImport($import, updatedMinutesAgo: 180);

        $this->artisan('imports:reap', ['--stuck' => 30, '--dry-run' => true])->assertSuccessful();

        $import->refresh();

        $this->assertSame('processing', $import->status, '--dry-run bazani o\'zgartirdi.');
        $this->assertSame(1, (int) $import->retry_count);
    }

    /* ═════════════════════ 5. news:translate dispatcher ═════════════════ */

    public function test_dispatcher_dispatch_limit_ni_hurmat_qiladi(): void
    {
        Queue::fake();

        config(['translation.dispatch_limit' => 2]);

        foreach (range(1, 5) as $i) {
            // created_at tartibi aniq bo'lsin: eng eskisi birinchi olinadi.
            $import = $this->makeImport(['source_title' => "Maqola {$i}"]);
            $this->ageImport($import, createdMinutesAgo: 60 - $i);
        }

        $this->artisan('news:translate')->assertSuccessful();

        Queue::assertPushed(TranslateNewsImportJob::class, 2);
    }

    public function test_dispatcher_limit_opsiyasi_config_dan_ustun_turadi(): void
    {
        Queue::fake();

        config(['translation.dispatch_limit' => 2]);

        foreach (range(1, 5) as $i) {
            $this->makeImport(['source_title' => "Maqola {$i}"]);
        }

        $this->artisan('news:translate', ['--limit' => 4])->assertSuccessful();

        Queue::assertPushed(TranslateNewsImportJob::class, 4);
    }

    public function test_translation_enabled_false_bolsa_hech_narsa_yuborilmaydi(): void
    {
        Queue::fake();

        config(['translation.enabled' => false]);

        $this->makeImport();

        // Cron qizil bo'lmasligi kerak: bu ataylab o'chirilgan holat, xato emas.
        $this->artisan('news:translate')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    /**
     * Tarjima o'chirilgan bo'lsa, navbatda allaqachon turgan job ham qatorga
     * TEGMASLIGI kerak: uni 'failed' qilish xato bo'lardi, chunki yoqilganda
     * maqola yana olinishi kerak.
     */
    public function test_translation_enabled_false_bolsa_job_importga_tegmaydi(): void
    {
        config(['translation.enabled' => false]);

        $import = $this->makeImport();

        TranslateNewsImportJob::dispatchSync($import->id);

        $import->refresh();

        $this->assertSame('pending', $import->status);
        $this->assertSame(0, $this->spy->calls);
        $this->assertSame(0, News::count());
    }

    /**
     * Dispatcher navbat tiqilganda bitta importni qayta-qayta yubormasligi
     * kerak — har uzatishda Claude'ga pul ketadi.
     */
    public function test_dispatcher_yaqinda_uzatilgan_importni_qayta_yubormaydi(): void
    {
        Queue::fake();

        $import = $this->makeImport();

        $this->artisan('news:translate')->assertSuccessful();
        Queue::assertPushed(TranslateNewsImportJob::class, 1);

        // Qator hamon 'pending' (Queue::fake — job bajarilmadi), lekin
        // kesh qulfi uni ikkinchi marta uzatishga qo'ymasligi kerak.
        $this->assertTrue(Cache::has(TranslateImportsCommand::lockKey((int) $import->id)));

        $this->artisan('news:translate')->assertSuccessful();
        Queue::assertPushed(TranslateNewsImportJob::class, 1);
    }

    /* ───────────────── manba tili: qayta yozish ───────────────── */

    /**
     * Sukut qiymat `false` BO'LISHI SHART.
     *
     * `true` bo'lsa inglizcha NewsTranslation qatori umuman yaratilmaydi, va
     * NewsController / HomeController / SitemapController hammasi
     * `whereHas('translations', language_id)` bilan filtrlagani uchun import
     * qilingan maqolalar ASOSIY tilda (en — is_default) ko'rinmay qoladi.
     * 404 bermaydi, shunchaki yo'qoladi — shuning uchun sezilmaydi.
     */
    public function test_manba_tili_sukut_boyicha_chiqarib_tashlanmaydi(): void
    {
        // setUp() ni chetlab o'tib, HAQIQIY config faylini o'qiymiz
        $default = require base_path('config/translation.php');

        $this->assertFalse(
            $default['skip_source_language'],
            'skip_source_language sukut qiymati true ga qaytarilgan — '
            .'bu holda default tilda (en) import qilingan maqola KO\'RINMAYDI.'
        );
    }

    /** Sukut sozlamada inglizcha tarjima ham yaratilishi kerak. */
    public function test_manba_tili_uchun_ham_tarjima_yoziladi(): void
    {
        config(['translation.skip_source_language' => false]);

        $import = $this->makeImport(['source_language' => 'en']);

        TranslateNewsImportJob::dispatchSync((int) $import->id);

        $this->assertSame('completed', $import->fresh()->status);

        $enId = Language::where('code', 'en')->value('id');
        $news = News::sole();

        $this->assertDatabaseHas('news_translations', [
            'news_id' => $news->id,
            'language_id' => $enId,
        ]);

        // Uchala til ham: en (qayta yozilgan) + uz + ru
        $this->assertSame(3, NewsTranslation::where('news_id', $news->id)->count());
        $this->assertContains('en', $this->spy->lastRequest->targetLanguages);
    }

    /**
     * Manba tili ro'yxatda bo'lsa, prompt'da QAYTA YOZISH ko'rsatmasi
     * bo'lishi kerak — aks holda Claude BBC matnini shunchaki ko'chiradi
     * va sayt boshqa nashrning maqolasini qayta nashr qilgan bo'ladi.
     */
    public function test_manba_tili_promptida_qayta_yozish_korsatmasi_bor(): void
    {
        $translator = new ClaudeTranslator(
            new Client(apiKey: 'sk-test'),
            config('translation'),
        );

        $method = new \ReflectionMethod($translator, 'buildUserPrompt');

        $request = new TranslationRequest(
            sourceTitle: 'Arsenal beat Chelsea 2:1',
            sourceContent: 'Full BBC article body.',
            sourceLanguage: 'en',
            targetLanguages: ['en', 'uz', 'ru'],
        );

        $prompt = $method->invoke($translator, $request, ['en', 'uz', 'ru']);

        $this->assertStringContainsString('QAYTA YOZISH', $prompt);
        $this->assertStringContainsString('8 so\'zdan ortiq nusxa qolmasin', $prompt);
    }

    /** Manba tili ro'yxatda bo'lmasa — ortiqcha ko'rsatma qo'shilmasin. */
    public function test_manba_tili_royxatda_bolmasa_korsatma_qoshilmaydi(): void
    {
        $translator = new ClaudeTranslator(
            new Client(apiKey: 'sk-test'),
            config('translation'),
        );

        $method = new \ReflectionMethod($translator, 'buildUserPrompt');

        $request = new TranslationRequest(
            sourceTitle: 'Arsenal beat Chelsea 2:1',
            sourceContent: 'Full BBC article body.',
            sourceLanguage: 'en',
            targetLanguages: ['uz', 'ru'],
        );

        $prompt = $method->invoke($translator, $request, ['uz', 'ru']);

        $this->assertStringNotContainsString('QAYTA YOZISH', $prompt);
    }
}

/**
 * Konteynerga bog'lanadigan soxta tarjimon.
 *
 * Tarmoqqa CHIQMAYDI va `Anthropic\Client` ni umuman ko'rmaydi — shuning uchun
 * ANTHROPIC_API_KEY bo'lmagan muhitda ham bu test ishlaydi.
 */
final class PipelineSpyTranslator implements Translator
{
    /** Nechta marta chaqirildi — atomarlik testining asosi. */
    public int $calls = 0;

    public ?TranslationRequest $lastRequest = null;

    /** Berilsa — natija o'rniga shu otiladi. */
    public ?Throwable $throw = null;

    /** Berilsa — tarjima paytida chaqiriladi (poygani soxtalashtirish uchun). */
    public ?\Closure $onTranslate = null;

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        $this->calls++;
        $this->lastRequest = $request;

        if ($this->onTranslate !== null) {
            ($this->onTranslate)($request);
        }

        if ($this->throw !== null) {
            throw $this->throw;
        }

        $translations = [];

        foreach ($request->targetLanguages as $code) {
            $translations[$code] = [
                'title' => "Sarlavha ({$code})",
                'slug' => "sarlavha-{$code}",
                'body' => "Matn ({$code})",
                'meta_description' => "Tavsif ({$code})",
            ];
        }

        return new TranslatedArticle($translations, ['driver' => 'spy', 'model' => 'spy-model']);
    }

    public function supports(string $targetLanguage): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'spy';
    }
}
