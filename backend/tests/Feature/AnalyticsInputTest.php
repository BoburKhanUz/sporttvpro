<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Ommaviy endpoint: tashrifchi yuborgan narsa 500 bermasligi va IP oshkor bo'lmasligi kerak. */
class AnalyticsInputTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function ips(): array
    {
        return [
            'ipv4' => ['203.0.113.77', '203.0.113.0'],
            'ipv6 harf bilan tugaydi' => ['2001:db8:1:2::abcd', '2001:db8:1:2::'],
            'ipv6 raqam bilan tugaydi' => ['2001:db8:1:2:3:4:5:6', '2001:db8:1:2::'],
        ];
    }

    #[DataProvider('ips')]
    public function test_ip_anonimlashtiriladi(string $ip, string $expected): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/analytics/track', ['event_type' => 'page_view'])
            ->assertOk();

        $this->assertSame($expected, AnalyticsEvent::sole()->ip_address);
    }

    public function test_uzun_va_buzuq_sarlavhalar_ustunga_sigadi(): void
    {
        $this->withHeaders(['User-Agent' => "\xC3\x28".str_repeat('a', 900), 'Referer' => 'https://a.test/'.str_repeat('b', 900)])
            ->postJson('/api/analytics/track', ['event_type' => 'page_view'])
            ->assertOk();

        $event = AnalyticsEvent::sole();
        $this->assertSame(500, mb_strlen($event->user_agent));
        $this->assertTrue(mb_check_encoding($event->user_agent, 'UTF-8'));
        $this->assertSame(500, mb_strlen($event->referrer));
    }

    public function test_yaroqsiz_idlar_422_beradi(): void
    {
        $this->postJson('/api/analytics/track', ['event_type' => 'page_view', 'channel_id' => 999999])
            ->assertUnprocessable();
        $this->postJson('/api/analytics/track', ['event_type' => 'stream_end', 'watch_duration' => 3000000000])
            ->assertUnprocessable();

        foreach (['channel_id=abc', 'channel_id=99999999999999999999', 'channel_id[]=1'] as $query) {
            $this->get("/api/analytics/viewers?{$query}")->assertStatus(422);
        }

        $this->get('/api/analytics/viewers?channel_id=5')->assertOk()->assertJson(['viewers' => 0]);
    }
}
