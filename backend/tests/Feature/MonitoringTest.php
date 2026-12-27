<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Services\Monitoring\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Faza 8 — monitoring.
 *
 * Bu testlarning maqsadi: loyihani oylab o'lik holatda ushlab turgan
 * "jimgina sinish" holati endi QAYTA TAKRORLANMASLIGINI tasdiqlash.
 */
class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'monitoring.telegram.enabled' => true,
            'monitoring.telegram.token' => 'test-token',
            'monitoring.telegram.chat_id' => '-100123',
            'monitoring.throttle.enabled' => true,
            'monitoring.throttle.minutes' => 30,
        ]);

        Cache::flush();
    }

    private function alerts(): AlertService
    {
        return $this->app->make(AlertService::class);
    }

    private function telegramUrl(): string
    {
        return 'https://api.telegram.org/bottest-token/sendMessage';
    }

    /* ─────────────────────────── yuborish ─────────────────────────── */

    public function test_telegram_ga_xabar_yuboriladi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->assertTrue($this->alerts()->send('test.key', 'Sarlavha', 'Matn'));

        Http::assertSent(function ($request) {
            $this->assertSame('-100123', $request['chat_id']);
            $this->assertStringContainsString('Sarlavha', $request['text']);
            $this->assertSame('HTML', $request['parse_mode']);

            return true;
        });
    }

    public function test_telegram_ochirilgan_bolsa_sorov_ketmaydi(): void
    {
        config(['monitoring.telegram.enabled' => false]);
        Http::fake();

        $this->assertFalse($this->alerts()->send('test.key', 'Sarlavha'));

        Http::assertNothingSent();
    }

    public function test_token_bosh_bolsa_sorov_ketmaydi(): void
    {
        config(['monitoring.telegram.token' => '']);
        Http::fake();

        $this->assertFalse($this->alerts()->send('test.key', 'Sarlavha'));

        Http::assertNothingSent();
    }

    /* ─────────────────────── eng muhim kafolatlar ──────────────────── */

    /**
     * Monitoringning O'ZI ishlab chiqarishni yiqitmasligi kerak.
     * Telegram tushib qolsa, `matches:fetch` baribir ishlashi shart.
     */
    public function test_telegram_yiqilsa_exception_tashlanmaydi(): void
    {
        Http::fake(fn () => throw new \RuntimeException('tarmoq yiqildi'));

        $result = $this->alerts()->send('test.key', 'Sarlavha');

        $this->assertFalse($result, 'nosozlikda false qaytishi kerak edi');
    }

    public function test_telegram_xato_status_qaytarsa_exception_tashlanmaydi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => false], 400)]);

        $this->assertFalse($this->alerts()->send('test.key', 'Sarlavha'));
    }

    /**
     * Oqim bir kecha oflayn tursa `stream:health-check` har DAQIQADA ishlaydi.
     * Bo'g'ishsiz bu 400+ Telegram xabari bo'lardi.
     */
    public function test_bir_xil_kalit_bogiladi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->assertTrue($this->alerts()->send('stream.offline.1', 'Birinchi'));
        $this->assertFalse($this->alerts()->send('stream.offline.1', 'Ikkinchi'));
        $this->assertFalse($this->alerts()->send('stream.offline.1', 'Uchinchi'));

        Http::assertSentCount(1);
    }

    public function test_turli_kalitlar_bogilmaydi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->alerts()->send('stream.offline.1', 'Birinchi');
        $this->alerts()->send('stream.offline.2', 'Ikkinchi');

        Http::assertSentCount(2);
    }

    /** Log HAR DOIM yoziladi — bo'g'ish faqat Telegram'ga tegishli. */
    public function test_bogilgan_xabar_ham_logga_yoziladi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);
        Log::spy();

        $this->alerts()->send('k', 'Birinchi', level: AlertService::LEVEL_CRITICAL);
        $this->alerts()->send('k', 'Ikkinchi', level: AlertService::LEVEL_CRITICAL);

        // Ikkala chaqiruv ham log'ga tushishi kerak, Telegram'ga faqat bittasi
        Log::shouldHaveReceived('error')->twice();
        Http::assertSentCount(1);
    }

    public function test_bogish_ochirilsa_har_safar_yuboriladi(): void
    {
        config(['monitoring.throttle.enabled' => false]);
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->alerts()->send('k', 'Bir');
        $this->alerts()->send('k', 'Ikki');

        Http::assertSentCount(2);
    }

    /* ────────────────────── maxsus ogohlantirishlar ────────────────── */

    public function test_command_failed_critical_darajada_yuboriladi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->alerts()->commandFailed('matches:fetch');

        Http::assertSent(function ($request) {
            $this->assertStringContainsString('matches:fetch', $request['text']);
            $this->assertStringContainsString('🔴', $request['text']);

            return true;
        });
    }

    public function test_provider_broken_yuboriladi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->alerts()->providerBroken('espn', 'HTTP 403 Access Denied');

        Http::assertSent(fn ($request) => str_contains($request['text'], 'espn')
            && str_contains($request['text'], '403'));
    }

    /**
     * Tiklanish ogohlantirishi oflayn kalitini ham tozalashi kerak, aks holda
     * keyingi uzilish bo'g'ish oynasi ichida jim o'tib ketardi.
     */
    public function test_tiklanish_oflayn_bogishini_tozalaydi(): void
    {
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->alerts()->streamOffline(7, 'Test oqim', 'timeout');
        $this->alerts()->streamRecovered(7, 'Test oqim');
        // Qayta uzildi — bo'g'ilmasdan yuborilishi kerak
        $this->alerts()->streamOffline(7, 'Test oqim', 'timeout');

        Http::assertSentCount(3);
    }

    /* ─────────────────── stream:health-check integratsiyasi ────────── */

    private function stream(array $attributes = []): Stream
    {
        $category = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        $channel = Channel::create([
            'sports_category_id' => $category->id,
            'name' => 'Test Kanal', 'slug' => 'test-kanal', 'is_active' => true,
        ]);

        return Stream::create(array_merge([
            'channel_id' => $channel->id,
            'label' => 'HD',
            'url' => 'https://cdn.example.com/stream.m3u8',
            'is_active' => true,
            'health_status' => 1,
            'fail_count' => 0,
        ], $attributes));
    }

    public function test_oqim_uchinchi_xatodan_keyin_ogohlantiradi(): void
    {
        $stream = $this->stream(['fail_count' => 2]);

        Http::fake([
            'cdn.example.com/*' => Http::response('', 500),
            $this->telegramUrl() => Http::response(['ok' => true]),
        ]);

        Artisan::call('stream:health-check');

        $this->assertSame(0, (int) $stream->refresh()->health_status, 'oqim oflayn belgilanmadi');

        Http::assertSent(fn ($request) => str_contains((string) $request->url(), 'api.telegram.org')
            && str_contains($request['text'] ?? '', 'Test Kanal'));
    }

    public function test_oqim_chegaraga_yetmaguncha_ogohlantirmaydi(): void
    {
        $this->stream(['fail_count' => 0]);

        Http::fake([
            'cdn.example.com/*' => Http::response('', 500),
            $this->telegramUrl() => Http::response(['ok' => true]),
        ]);

        Artisan::call('stream:health-check');

        // 1-xato — hali 3 ta emas, ogohlantirish bo'lmasligi kerak
        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), 'api.telegram.org'));
    }

    /* ──────────────────────── monitoring:test ──────────────────────── */

    public function test_monitoring_test_sozlanmagan_bolsa_failure(): void
    {
        config(['monitoring.telegram.enabled' => false]);

        $this->assertSame(1, Artisan::call('monitoring:test'));
    }

    public function test_monitoring_test_sozlangan_bolsa_success(): void
    {
        config([
            'monitoring.heartbeats' => ['stream_health' => 'https://hc-ping.com/abc'],
        ]);
        Http::fake([$this->telegramUrl() => Http::response(['ok' => true])]);

        $this->assertSame(0, Artisan::call('monitoring:test'));
    }
}
