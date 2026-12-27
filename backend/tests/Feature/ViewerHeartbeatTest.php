<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ViewerHeartbeatTest extends TestCase
{
    use RefreshDatabase;

    private function channel(string $name = 'Kanal'): Channel
    {
        return Channel::create(['name' => $name, 'is_active' => true]);
    }

    private function beat(Channel $channel, string $session): void
    {
        $this->withCookie('stv_sid', $session)
            ->withCredentials()
            ->postJson('/api/analytics/beat', ['channel_id' => $channel->id])
            ->assertNoContent();
    }

    private function viewers(?Channel $channel = null): int
    {
        Cache::flush();

        return $this->getJson('/api/analytics/viewers'.($channel ? "?channel_id={$channel->id}" : ''))
            ->assertOk()
            ->json('viewers');
    }

    /** Asosiy xato: 6 daqiqadan beri ko'rayotgan odam 0 bo'lib chiqardi. */
    public function test_uzoq_korayotgan_odam_sanaladi_va_bitta_qator_qoladi(): void
    {
        $channel = $this->channel();

        for ($minute = 0; $minute < 12; $minute++) {
            $this->beat($channel, 'sess-a');
            $this->travel(1)->minutes();
        }

        $this->assertSame(1, $this->viewers($channel));
        $this->assertSame(1, DB::table('stream_viewers')->count());
        $this->assertSame(0, AnalyticsEvent::count(), 'signal analytics_events ni shishirmasin');

        $this->travel(5)->minutes();
        $this->assertSame(0, $this->viewers($channel));
    }

    public function test_kanallar_alohida_jami_esa_noyob_sessiya(): void
    {
        [$first, $second] = [$this->channel('A'), $this->channel('B')];

        $this->beat($first, 'sess-a');
        $this->beat($first, 'sess-b');
        $this->beat($second, 'sess-a');

        $this->assertSame(2, $this->viewers($first));
        $this->assertSame(1, $this->viewers($second));
        $this->assertSame(2, $this->viewers());
    }

    /** Cookie bloklangan brauzer har daqiqa yangi tomoshabin bo'lib qo'shilmasin. */
    public function test_cookiesiz_signal_sanalmaydi_lekin_cookie_beradi(): void
    {
        $channel = $this->channel();

        $this->postJson('/api/analytics/beat', ['channel_id' => $channel->id])
            ->assertNoContent()
            ->assertCookie('stv_sid');

        $this->assertSame(0, $this->viewers($channel));
    }

    public function test_yaroqsiz_kanal_422(): void
    {
        $this->postJson('/api/analytics/beat')->assertUnprocessable();

        foreach ([999999, 'abc', '99999999999999999999', [1]] as $id) {
            $this->postJson('/api/analytics/beat', ['channel_id' => $id])->assertUnprocessable();
        }
    }

    /** Bitta NAT: signal, viewers va oqim segmentlari track limitini yemasin. */
    public function test_limitlar_bir_biridan_mustaqil(): void
    {
        $channel = $this->channel();

        for ($i = 0; $i < 61; $i++) {
            $this->beat($channel, "sess-{$i}");
            $this->getJson('/api/analytics/viewers')->assertOk();
            $this->get('/stream-proxy/999/manifest.m3u8')->assertNotFound();
        }

        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/analytics/track', ['event_type' => 'page_view'])->assertOk();
        }

        $this->postJson('/api/analytics/track', ['event_type' => 'page_view'])->assertTooManyRequests();
    }

    /** Versiyasiz CDN skripti qaytib kelmasin: hls.js aniq versiyada, Vite orqali. */
    public function test_pleyer_tashqi_skript_yuklamaydi(): void
    {
        $html = (string) view('components.player', ['streams' => [], 'channelId' => 1]);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('hlsPlayer(', $html);

        $package = json_decode(File::get(base_path('package.json')), true);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $package['dependencies']['hls.js']);
    }
}
