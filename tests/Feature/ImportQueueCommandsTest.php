<?php

namespace Tests\Feature;

use App\Jobs\TranslateNewsImportJob;
use App\Models\NewsImport;
use App\Services\Monitoring\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `news:translate` (dispatcher) va `imports:reap` (qotganlarni tiklovchi)
 * buyruqlarining xulqi.
 *
 * TARMOQQA UMUMAN CHIQILMAYDI: bu yerda Claude API chaqirilmaydi, chunki
 * ikkala buyruq ham tarjimaning O'ZINI qilmaydi. Dispatch yo'li Bus::fake()
 * bilan ushlanadi — ya'ni TranslateNewsImportJob::handle() hech qachon
 * ishlamaydi va SDK ga yo'l yo'q. AlertService esa Mockery bilan
 * almashtiriladi (Telegram so'rovi ham yuborilmaydi).
 *
 * Diqqat aynan "jimgina sinish" xavfi bor joylarda:
 *   • tarjima o'chirilganda cron QIZIL bo'lmasin, lekin JIM ham qolmasin;
 *   • navbat tiqilganda bitta import IKKI MARTA yuborilmasin (ikki marta pul);
 *   • 'completed' import qo'lda ham qayta nashr qilinmasin;
 *   • 'processing' da qotgan qator abadiy ko'rinmay qolmasin;
 *   • qaytarish cheksiz aylanmasin — retry_count oshsin va to'xtasin.
 */
class ImportQueueCommandsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attrs
     * @param  string|null  $updatedAt  'processing' qotganini soxtalashtirish uchun
     */
    private function makeImport(array $attrs = [], ?string $updatedAt = null, ?string $createdAt = null): NewsImport
    {
        $import = NewsImport::create(array_merge([
            'source_url' => 'https://example.com/'.Str::random(10),
            'source_name' => 'Example News',
            'source_title' => 'Test sarlavha',
            'source_content' => 'Maqola matni.',
            'source_language' => 'en',
            'status' => 'pending',
        ], $attrs));

        // Timestamp'larni Eloquent ustidan yozadi — xom UPDATE bilan qo'yamiz
        $touch = array_filter([
            'updated_at' => $updatedAt,
            'created_at' => $createdAt,
        ]);

        if ($touch !== []) {
            DB::table('news_imports')->where('id', $import->id)->update($touch);
            $import->refresh();
        }

        return $import;
    }

    /* ───────────────────────── news:translate ──────────────────────────── */

    public function test_translate_does_not_dispatch_when_translation_disabled(): void
    {
        config(['translation.enabled' => false]);
        Bus::fake();

        $this->makeImport();

        $this->artisan('news:translate')
            ->expectsOutputToContain('Tarjima o\'chirilgan')
            ->assertExitCode(0);   // o'chirilgan — bu NOSOZLIK EMAS

        Bus::assertNothingDispatched();
    }

    public function test_translate_dispatches_oldest_pending_imports_within_limit(): void
    {
        Bus::fake();

        $old = $this->makeImport(createdAt: '2026-01-01 00:00:00');
        $mid = $this->makeImport(createdAt: '2026-06-01 00:00:00');
        $new = $this->makeImport(createdAt: '2026-12-01 00:00:00');

        $this->artisan('news:translate', ['--limit' => 2])->assertExitCode(0);

        Bus::assertDispatchedTimes(TranslateNewsImportJob::class, 2);

        $ids = Bus::dispatched(TranslateNewsImportJob::class)
            ->map(fn (TranslateNewsImportJob $job) => $job->importId)
            ->all();

        sort($ids);

        $this->assertSame([$old->id, $mid->id], $ids, 'Eng eski ikkita import yuborilishi kerak');
        $this->assertNotContains($new->id, $ids);
    }

    public function test_translate_skips_imports_already_dispatched_recently(): void
    {
        Bus::fake();

        $this->makeImport();

        $this->artisan('news:translate')->assertExitCode(0);

        // Navbat tiqilgan: qator hamon 'pending'. Qulf bo'lmasa ikkinchi
        // yurish AYNAN shu maqolani yana yuborardi — ikki marta pul.
        $this->artisan('news:translate')
            ->expectsOutputToContain('o\'tkazildi')
            ->assertExitCode(0);

        Bus::assertDispatchedTimes(TranslateNewsImportJob::class, 1);
    }

    public function test_translate_refuses_to_redispatch_completed_import(): void
    {
        Bus::fake();

        $import = $this->makeImport(['status' => 'completed']);

        $this->artisan('news:translate', ['--import' => $import->id])
            ->assertExitCode(1);

        Bus::assertNothingDispatched();
    }

    public function test_translate_revives_failed_import_on_manual_retry(): void
    {
        Bus::fake();

        $import = $this->makeImport(['status' => 'failed', 'retry_count' => 1]);

        $this->artisan('news:translate', ['--import' => $import->id])->assertExitCode(0);

        // Job 'pending' bo'lmagan qatorga tegmaydi, shuning uchun dispatcher
        // statusni o'zi qaytaradi — aks holda "yubordim, lekin hech narsa
        // bo'lmadi" holati chiqadi.
        $this->assertSame('pending', $import->fresh()->status);
        $this->assertSame(1, $import->fresh()->retry_count, 'Urinishlar tarixi tozalanmasin');

        Bus::assertDispatchedTimes(TranslateNewsImportJob::class, 1);
    }

    public function test_translate_reports_when_nothing_is_pending(): void
    {
        Bus::fake();

        $this->makeImport(['status' => 'completed']);

        $this->artisan('news:translate')
            ->expectsOutputToContain('kutayotgan import yo\'q')
            ->assertExitCode(0);

        Bus::assertNothingDispatched();
    }

    public function test_translate_sync_option_runs_job_inline(): void
    {
        Bus::fake();

        $import = $this->makeImport();

        $this->artisan('news:translate', ['--sync' => true])->assertExitCode(0);

        Bus::assertDispatchedSync(
            TranslateNewsImportJob::class,
            fn (TranslateNewsImportJob $job) => $job->importId === $import->id,
        );
    }

    public function test_translate_rejects_zero_limit(): void
    {
        Bus::fake();

        $this->makeImport();

        $this->artisan('news:translate', ['--limit' => 0])->assertExitCode(1);

        Bus::assertNothingDispatched();
    }

    /* ───────────────────────── imports:reap ────────────────────────────── */

    public function test_reap_returns_stuck_import_to_pending_and_counts_the_attempt(): void
    {
        $this->mock(AlertService::class)->shouldReceive('send')->never();

        $stuck = $this->makeImport(['status' => 'processing'], updatedAt: '2026-12-20 00:00:00');

        $this->artisan('imports:reap')->assertExitCode(0);

        $fresh = $stuck->fresh();

        $this->assertSame('pending', $fresh->status);
        // Oshmasa zanjir pending → processing → qotdi → pending ... cheksiz
        // aylanardi va har aylanish Claude'ga pul bo'lardi.
        $this->assertSame(1, $fresh->retry_count);
        $this->assertStringContainsString('reaper', (string) $fresh->error_message);
    }

    public function test_reap_marks_import_failed_when_attempts_are_exhausted(): void
    {
        $this->mock(AlertService::class)->shouldReceive('send')->never();

        config(['translation.retry.max_attempts' => 3]);

        $stuck = $this->makeImport(
            ['status' => 'processing', 'retry_count' => 3],
            updatedAt: '2026-12-20 00:00:00',
        );

        $this->artisan('imports:reap')->assertExitCode(0);

        $fresh = $stuck->fresh();

        $this->assertSame('failed', $fresh->status);
        $this->assertSame(4, $fresh->retry_count);
        $this->assertStringContainsString('reaper', (string) $fresh->error_message);
    }

    public function test_reap_leaves_fresh_processing_rows_alone(): void
    {
        $this->mock(AlertService::class)->shouldReceive('send')->never();

        $fresh = $this->makeImport(
            ['status' => 'processing'],
            updatedAt: now()->subMinutes(5)->toDateTimeString(),
        );

        $this->artisan('imports:reap', ['--stuck' => 30])
            ->expectsOutputToContain('Qotib qolgan import yo\'q')
            ->assertExitCode(0);

        $this->assertSame('processing', $fresh->fresh()->status);
        $this->assertSame(0, $fresh->fresh()->retry_count);
    }

    public function test_reap_dry_run_changes_nothing(): void
    {
        $this->mock(AlertService::class)->shouldReceive('send')->never();

        $stuck = $this->makeImport(['status' => 'processing'], updatedAt: '2026-12-20 00:00:00');

        $this->artisan('imports:reap', ['--dry-run' => true])
            ->expectsOutputToContain('dry-run')
            ->assertExitCode(0);

        $fresh = $stuck->fresh();

        $this->assertSame('processing', $fresh->status);
        $this->assertSame(0, $fresh->retry_count);
        $this->assertNull($fresh->error_message);
    }

    public function test_reap_alerts_when_many_imports_are_stuck_at_once(): void
    {
        config(['translation.reaper.alert_threshold' => 2]);

        // Bitta qotgan qator — tasodif, ikkitasi — pipeline o'lgan signali
        $this->mock(AlertService::class)
            ->shouldReceive('send')
            ->once()
            ->andReturn(true);

        $this->makeImport(['status' => 'processing'], updatedAt: '2026-12-20 00:00:00');
        $this->makeImport(['status' => 'processing'], updatedAt: '2026-12-20 00:00:00');

        $this->artisan('imports:reap')->assertExitCode(0);
    }
}
