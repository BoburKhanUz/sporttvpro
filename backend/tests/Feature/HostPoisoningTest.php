<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Database\Seeders\LanguageSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sitemap kesh'lanadi: bitta soxta so'rov natijasi 1 soat hammaga beriladi.
 */
class HostPoisoningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // boot() production rejimida STATIK holatni o'zgartiradi — keyingi
        // testlar uni meros qilib olmasin.
        Model::shouldBeStrict();
        Model::handleLazyLoadingViolationUsing(null);

        parent::tearDown();
    }

    public function test_soxta_x_forwarded_host_sitemapga_tushmaydi(): void
    {
        $this->seed(LanguageSeeder::class);

        foreach (['/sitemap.xml', '/sitemap-pages.xml'] as $url) {
            $this->withHeaders(['X-Forwarded-Host' => 'evil.example'])->get($url)->assertOk();
            $this->flushHeaders();

            $this->assertStringNotContainsString('evil.example', (string) $this->get($url)->getContent());
        }
    }

    public function test_productionda_havola_app_url_dan_yasaladi(): void
    {
        config(['app.url' => 'https://sporttv.pro']);
        $this->app->detectEnvironment(fn () => 'production');
        (new AppServiceProvider($this->app))->boot();

        $body = (string) $this->get('http://evil.example/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>https://sporttv.pro/sitemap-pages.xml</loc>', $body);
        $this->assertStringNotContainsString('evil.example', $body);
    }
}
