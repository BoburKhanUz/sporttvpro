<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Prefikssiz `throttle:N,M` marshrut bo'yicha EMAS, IP bo'yicha sanaydi: video
 * segmentlari login va contact limitini ham yeb qo'yardi.
 */
class ThrottleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_har_bir_sonli_throttle_oz_hisoblagichiga_ega(): void
    {
        $seen = [];

        /** @var Route $route */
        foreach (Router::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:\d+/', $middleware)) {
                    $this->assertMatchesRegularExpression(
                        '/^throttle:\d+,\d+,[a-z-]+$/', $middleware, "{$route->uri()} — prefiks yo'q",
                    );
                    $seen[] = $middleware;
                }
            }
        }

        $limits = array_unique($seen);
        $prefixes = array_map(fn (string $m) => explode(',', $m)[2], $limits);

        $this->assertNotEmpty($prefixes);
        // Bir prefiks ikki xil limitda ishlatilsa hisoblagich yana umumiy bo'ladi
        $this->assertSame(count($prefixes), count(array_unique($prefixes)));
    }

    public function test_video_segmentlari_login_limitini_yemaydi(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->get('/stream-proxy/999/segment')->assertStatus(400); // url yo'q, lekin limitga sanaladi
        }

        $login = ['email' => 'yoq@example.com', 'password' => 'xato'];

        $this->post('/admin/login', $login)->assertSessionHasErrors('email');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/admin/login', $login);
        }

        $this->post('/admin/login', $login)->assertTooManyRequests();
    }
}
