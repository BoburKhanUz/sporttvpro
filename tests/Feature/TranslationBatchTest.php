<?php

namespace Tests\Feature;

use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTranslation;
use App\Models\TranslationBatch;
use App\Services\Translation\BatchTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Claude Batch API yo'li — 50% arzon tarjima.
 *
 * TARMOQQA CHIQMAYDI: `BatchTranslationService` konteynerda soxta nusxa bilan
 * almashtiriladi (SDK klientini soxtalashtirish o'rniga xizmatni almashtirish —
 * SDK ichidagi `Anthropic\Client` yaratilmaydi ham).
 *
 * Asosiy kafolatlar:
 *   • `translation_batches` yozuvi DISKDA saqlanadi — yuborilgan (puli
 *     to'langan) batch konteyner qayta ishga tushganda yo'qolmasin;
 *   • importlar ATOMAR da'vo qilinadi — sync yo'l ularni olib ketmasin;
 *   • yuborish xatosida da'vo QAYTARILADI, import 'processing' da qotmaydi.
 */
class TranslationBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();

        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true, 'sort_order' => 1]);
        Language::create(['code' => 'uz', 'name' => 'O\'zbek', 'status' => true, 'sort_order' => 2]);

        config([
            'translation.enabled' => true,
            'translation.model' => 'claude-opus-4-8',
            'monitoring.telegram.enabled' => false,
        ]);
    }

    private function makeImport(array $overrides = []): NewsImport
    {
        return NewsImport::create(array_merge([
            'source_url' => 'https://example.com/news/'.uniqid(),
            'source_name' => 'BBC Sport',
            'source_title' => 'Arsenal beat Chelsea 2:1',
            'source_content' => 'Full article body here, long enough to translate.',
            'source_published_at' => now()->subHour(),
            'source_language' => 'en',
            'status' => 'pending',
        ], $overrides));
    }

    /* ───────────────────── model: custom_id xaritasi ───────────────────── */

    /**
     * `custom_id` formati BARQAROR bo'lishi shart: batch javobi faqat shu
     * qiymatni qaytaradi, va format o'zgarsa hali yig'ilmagan batch'larning
     * xaritasi buziladi — natija PULI TO'LANGAN holda bog'lanmay qoladi.
     */
    public function test_custom_id_formati_barqaror(): void
    {
        $this->assertSame('import-42', TranslationBatch::customIdFor(42));
    }

    public function test_import_map_orqali_id_topiladi(): void
    {
        $batch = TranslationBatch::create([
            'external_id' => 'msgbatch_test1',
            'import_map' => ['import-7' => 7, 'import-9' => 9],
            'model' => 'claude-opus-4-8',
            'request_count' => 2,
        ]);

        $this->assertSame(7, $batch->importIdFor('import-7'));
        $this->assertNull($batch->importIdFor('import-999'));
        $this->assertSame([7, 9], $batch->importIds());
    }

    public function test_unresolved_scope_faqat_pending_ni_oladi(): void
    {
        TranslationBatch::create(['external_id' => 'a', 'import_map' => [], 'model' => 'm', 'status' => TranslationBatch::STATUS_PENDING]);
        TranslationBatch::create(['external_id' => 'b', 'import_map' => [], 'model' => 'm', 'status' => TranslationBatch::STATUS_COMPLETED]);

        $this->assertSame(['a'], TranslationBatch::unresolved()->pluck('external_id')->all());
    }

    /* ───────────────────── buyruq: --batch ───────────────────── */

    /** `--batch` sync job'ni DISPATCH QILMASLIGI kerak. */
    public function test_batch_bayrogi_xizmatni_chaqiradi_job_emas(): void
    {
        $import = $this->makeImport();

        $spy = new class extends BatchTranslationService
        {
            public array $submitted = [];

            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                $this->submitted = $importIds;

                return TranslationBatch::create([
                    'external_id' => 'msgbatch_spy',
                    'import_map' => ['import-'.$importIds[0] => $importIds[0]],
                    'model' => 'claude-opus-4-8',
                    'request_count' => count($importIds),
                    'submitted_at' => now(),
                ]);
            }
        };

        $this->app->instance(BatchTranslationService::class, $spy);

        $this->artisan('news:translate', ['--batch' => true])
            ->expectsOutputToContain('msgbatch_spy')
            ->assertSuccessful();

        $this->assertSame([(int) $import->id], $spy->submitted);

        // Batch yo'lida News DARHOL yaratilmaydi — natija keyinroq keladi.
        $this->assertSame(0, News::count());
        $this->assertSame(0, NewsTranslation::count());
    }

    /** Yuborish xatosida buyruq FAILURE qaytarishi kerak — cron bilsin. */
    public function test_batch_yuborilmasa_failure(): void
    {
        $this->makeImport();

        $broken = new class extends BatchTranslationService
        {
            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                throw new \RuntimeException('Claude 503');
            }
        };

        $this->app->instance(BatchTranslationService::class, $broken);

        $this->artisan('news:translate', ['--batch' => true])->assertFailed();
    }

    /** Da'vo qilinadigan import bo'lmasa — bu XATO EMAS. */
    public function test_davo_qilinmasa_success(): void
    {
        $this->makeImport();

        $empty = new class extends BatchTranslationService
        {
            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                return null;
            }
        };

        $this->app->instance(BatchTranslationService::class, $empty);

        $this->artisan('news:translate', ['--batch' => true])->assertSuccessful();
    }

    /**
     * `--dry-run` `--batch` dan USTUN turishi kerak: operator ikkalasini
     * birga bersa, hech narsa yuborilmasligi va PUL KETMASLIGI shart.
     */
    public function test_dry_run_batch_dan_ustun_turadi(): void
    {
        $this->makeImport();

        $spy = new class extends BatchTranslationService
        {
            public bool $called = false;

            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                $this->called = true;

                return null;
            }
        };

        $this->app->instance(BatchTranslationService::class, $spy);

        $this->artisan('news:translate', ['--batch' => true, '--dry-run' => true])
            ->assertSuccessful();

        $this->assertFalse($spy->called, '--dry-run bo\'lsa ham batch yuborildi — pul ketardi!');
        $this->assertSame(0, TranslationBatch::count());
    }

    /* ───────────────────── config bilan boshqarish ───────────────────── */

    /**
     * `TRANSLATION_BATCH_ENABLED=true` bo'lsa cron'dagi buyruqni
     * O'ZGARTIRMASDAN butun oqim arzon rejimga o'tishi kerak.
     */
    public function test_config_bayroqsiz_ham_batch_yolini_yoqadi(): void
    {
        config(['translation.batch.enabled' => true]);

        $this->makeImport();

        $spy = new class extends BatchTranslationService
        {
            public bool $called = false;

            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                $this->called = true;

                return null;
            }
        };

        $this->app->instance(BatchTranslationService::class, $spy);

        $this->artisan('news:translate')->assertSuccessful();

        $this->assertTrue($spy->called, 'config yoqilgan, lekin sync yo\'ldan ketdi');
        $this->assertSame(0, News::count());
    }

    /**
     * Batch yo'lida partiya chegarasi `batch.size` dan olinadi —
     * `dispatch_limit` dan EMAS. Aralashtirib yuborilsa operator
     * boshqa chegara ishlayotganini bilmay qolardi.
     */
    public function test_batch_limiti_batch_size_dan_olinadi(): void
    {
        config([
            'translation.batch.size' => 2,
            'translation.dispatch_limit' => 50,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->makeImport();
        }

        $spy = new class extends BatchTranslationService
        {
            public array $submitted = [];

            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                $this->submitted = $importIds;

                return null;
            }
        };

        $this->app->instance(BatchTranslationService::class, $spy);

        $this->artisan('news:translate', ['--batch' => true])->assertSuccessful();

        $this->assertCount(2, $spy->submitted, 'batch.size o\'rniga dispatch_limit ishlatildi');
    }

    /** Sync yo'lda esa hamon `dispatch_limit`. */
    public function test_sync_limiti_dispatch_limit_dan_olinadi(): void
    {
        config([
            'translation.batch.size' => 2,
            'translation.dispatch_limit' => 4,
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->makeImport();
        }

        Queue::fake();

        $this->artisan('news:translate')->assertSuccessful();

        Queue::assertPushed(TranslateNewsImportJob::class, 4);
    }

    /** `--limit` ikkala sukutni ham bosadi. */
    public function test_limit_opsiyasi_batch_size_dan_ustun(): void
    {
        config(['translation.batch.size' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->makeImport();
        }

        $spy = new class extends BatchTranslationService
        {
            public array $submitted = [];

            public function __construct() {}

            public function submit(array $importIds): ?TranslationBatch
            {
                $this->submitted = $importIds;

                return null;
            }
        };

        $this->app->instance(BatchTranslationService::class, $spy);

        $this->artisan('news:translate', ['--batch' => true, '--limit' => 3])->assertSuccessful();

        $this->assertCount(3, $spy->submitted);
    }

    /* ───────────────────── collect-batches buyrug'i ───────────────────── */

    public function test_collect_tarjima_ochirilgan_bolsa_tegmaydi(): void
    {
        config(['translation.enabled' => false]);

        TranslationBatch::create([
            'external_id' => 'msgbatch_x', 'import_map' => [], 'model' => 'm',
            'status' => TranslationBatch::STATUS_PENDING, 'submitted_at' => now(),
        ]);

        $this->artisan('translation:collect-batches')->assertSuccessful();

        $this->assertSame(
            TranslationBatch::STATUS_PENDING,
            TranslationBatch::sole()->status,
            'tarjima o\'chirilgan bo\'lsa ham batch tegildi'
        );
    }

    /**
     * Muddati o'tgan batch 'expired' qilinadi va QAYTA SO'RALMAYDI — Claude
     * natijani 29 kundan keyin o'chiradi, poll qilish bekor.
     */
    public function test_muddati_otgan_batch_expired_qilinadi(): void
    {
        TranslationBatch::create([
            'external_id' => 'msgbatch_old',
            'import_map' => ['import-1' => 1],
            'model' => 'claude-opus-4-8',
            'status' => TranslationBatch::STATUS_PENDING,
            'submitted_at' => now()->subDays(40),
            'expires_at' => now()->subDay(),
        ]);

        $this->artisan('translation:collect-batches')->assertFailed();

        $this->assertSame(TranslationBatch::STATUS_EXPIRED, TranslationBatch::sole()->status);
    }

    public function test_yigib_olinadigan_batch_bolmasa_success(): void
    {
        $this->artisan('translation:collect-batches')
            ->expectsOutputToContain('Yig\'ib olinadigan batch yo\'q')
            ->assertSuccessful();
    }

    public function test_nomalum_batch_failure(): void
    {
        $this->artisan('translation:collect-batches', ['--batch' => 'yoq-bunday'])
            ->assertFailed();
    }
}
