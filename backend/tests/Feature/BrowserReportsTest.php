<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BrowserReportController;
use App\Models\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Haqiqiy tezlik o'lchovi (INP) va CSP kuzatuvi. */
class BrowserReportsTest extends TestCase
{
    use RefreshDatabase;

    private function csp(array $report): TestResponse
    {
        return $this->call('POST', '/api/csp-report', server: ['CONTENT_TYPE' => 'application/csp-report'], content: json_encode(['csp-report' => $report]));
    }

    private function vitals(array $metrics, array $extra = []): TestResponse
    {
        return $this->postJson('/api/vitals', $extra + ['page' => 'home', 'device' => 'mobile', 'metrics' => $metrics]);
    }

    public function test_tezlik_olchovi_shaxsiy_malumotsiz_saqlanadi(): void
    {
        $response = $this->vitals(['INP' => 120, 'CLS' => 0.02])->assertNoContent();

        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame(['CLS' => 0.02, 'INP' => 120.0], DB::table('web_vitals')->orderBy('metric')->pluck('value', 'metric')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(['id', 'metric', 'value', 'page', 'device', 'created_at'], DB::getSchemaBuilder()->getColumnListing('web_vitals'));
    }

    public function test_yaroqsiz_olchov_rad_etiladi(): void
    {
        $this->vitals(['XYZ' => 1])->assertUnprocessable();
        $this->vitals(['INP' => -1])->assertUnprocessable();
        $this->vitals(['INP' => 1], ['page' => 'yoq.sahifa'])->assertUnprocessable();
        $this->vitals(['INP' => 1], ['device' => 'tv'])->assertUnprocessable();
        $this->assertSame(0, DB::table('web_vitals')->count());
    }

    public function test_hisobot_ortachani_emas_p75_ni_korsatadi(): void
    {
        foreach ([100, 110, 120, 9000] as $value) {
            $this->vitals(['INP' => $value]);
        }
        DB::table('web_vitals')->insert(['metric' => 'INP', 'value' => 5000, 'page' => 'home', 'device' => 'mobile', 'created_at' => now()->subDays(40)]);

        $this->artisan('vitals:report')->expectsTable(
            ['Sahifa', 'Qurilma', "Ko'rsatkich", 'p75', 'Baho', "O'lchovlar"],
            [['home', 'mobile', 'INP', '120 ms', 'yaxshi', 4]],
        )->assertSuccessful();

        $this->artisan('analytics:cleanup --days=30')->assertSuccessful();
        $this->assertSame(4, DB::table('web_vitals')->count());
    }

    public function test_olchov_ulushi_sahifada_bor(): void
    {
        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true]);
        config(['services.analytics.vitals_sample' => 0.25]);

        $this->get('/en/help')->assertSee('data-page="help" data-vitals="0.25"', false);
    }

    public function test_csp_hisoboti_faqat_hostni_saqlaydi_va_sanaydi(): void
    {
        $report = ['effective-directive' => 'script-src-elem', 'blocked-uri' => 'https://ads.example/x.js?user=ali', 'document-uri' => 'https://sporttv.pro/uz/live?token=1'];
        $this->csp($report)->assertNoContent();
        $this->csp($report);

        $row = DB::table('csp_violations')->sole();
        $this->assertSame(['script-src-elem', 'https://ads.example', '/uz/live', 2], [$row->directive, $row->source, $row->page, (int) $row->hits]);
        $this->artisan('csp:report')->expectsOutputToContain('https://ads.example')->assertSuccessful();
    }

    public function test_buzuq_va_begona_hisobot_xato_bermaydi(): void
    {
        $this->call('POST', '/api/csp-report', content: 'json emas')->assertNoContent();
        $this->call('POST', '/api/csp-report', content: '{"csp-report":"matn"}')->assertNoContent();
        $this->csp(['effective-directive' => ['x'], 'blocked-uri' => 'https://a.b'])->assertNoContent();
        $this->csp(['effective-directive' => 'script-src', 'blocked-uri' => 'chrome-extension://abc/x.js'])->assertNoContent();
        $this->csp(['effective-directive' => 'script-src', 'blocked-uri' => 'https://a.b/'.str_repeat('x', 20000)])->assertNoContent();
        $this->assertSame(0, DB::table('csp_violations')->count());
    }

    public function test_begona_odam_jadvalni_toldira_olmaydi(): void
    {
        DB::table('csp_violations')->insert(array_map(fn (int $i) => [
            'directive' => 'script-src', 'source' => "https://h{$i}.example", 'hits' => 1, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ], range(1, BrowserReportController::CSP_ROW_LIMIT)));

        $this->csp(['effective-directive' => 'script-src', 'blocked-uri' => 'https://yangi.example/a.js']);
        $this->csp(['effective-directive' => 'script-src', 'blocked-uri' => 'https://h1.example/a.js']);

        $this->assertSame(BrowserReportController::CSP_ROW_LIMIT, DB::table('csp_violations')->count());
        $this->assertSame(2, (int) DB::table('csp_violations')->where('source', 'https://h1.example')->value('hits'));
    }

    /** Ochiq `https:` bilan kuzatuv hech bir tashqi domenni xabar qilmasdi. */
    public function test_kuzatuv_rejimi_tashqi_domenlarni_korsatadi(): void
    {
        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true]);
        $policy = function (string $header): array {
            $parts = array_map('trim', explode(';', (string) $this->get('/en/help')->headers->get($header)));

            return collect($parts)->mapWithKeys(fn (string $p) => [strtok($p, ' ') => explode(' ', $p)])->all();
        };

        config(['security.csp_enabled' => true, 'security.csp_report_only' => true]);
        $observe = $policy('Content-Security-Policy-Report-Only');
        foreach (['script-src', 'style-src', 'font-src', 'frame-src'] as $directive) {
            $this->assertNotContains('https:', $observe[$directive], $directive);
        }
        $this->assertContains('https:', $observe['img-src']);
        $this->assertContains('https://www.youtube.com', $observe['frame-src']);
        $this->assertSame(['report-uri', '/api/csp-report'], $observe['report-uri']);
        $this->assertArrayNotHasKey('upgrade-insecure-requests', $observe);

        // Majburiy rejim reklamani o'zi-o'zidan to'sib qo'ymasin
        config(['security.csp_report_only' => false]);
        $this->assertContains('https:', $policy('Content-Security-Policy')['script-src']);
        config(['security.csp_strict' => true]);
        $this->assertNotContains('https:', $policy('Content-Security-Policy')['script-src']);
    }
}
