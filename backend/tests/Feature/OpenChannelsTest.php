<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsTranslation;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\SportsCategoriesSeeder;
use Database\Seeders\SportsCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([LanguageSeeder::class, SportsCategorySeeder::class, SportsCategoriesSeeder::class]);
    }

    private function channel(string $slug, array $stream = [], array $attributes = []): Channel
    {
        $channel = Channel::create($attributes + ['name' => ucfirst($slug), 'slug' => $slug, 'is_active' => true]);
        $channel->streams()->create($stream + ['label' => 'HD', 'url' => 'https://cdn.example.com/a.m3u8', 'is_active' => true]);

        return $channel;
    }

    /** Video CDN dan kelsin: proksida har bir segment PHP ishchisini band qiladi. */
    public function test_ochiq_oqim_cdn_dan_proksi_zaxira(): void
    {
        $channel = $this->channel('direct', ['is_direct' => true]);
        $player = $this->get('/en/channel/direct')->assertOk()->viewData('streams')[0];

        $this->assertSame('https://cdn.example.com/a.m3u8', $player['url']);
        $this->assertSame(route('stream.proxy.manifest', ['stream' => $channel->streams()->first()->id]), $player['fallback']);
    }

    /** Oddiy oqimning asl manzili sahifada ko'rinmasin; http ni https sahifa ocholmaydi. */
    public function test_boshqa_oqimlar_proksidan_otadi(): void
    {
        $this->channel('hidden');
        $this->channel('plain', ['url' => 'http://cdn.example.com/b.m3u8', 'is_direct' => true]);

        $this->get('/en/channel/hidden')->assertOk()->assertDontSee('cdn.example.com');
        $this->get('/en/channel/plain')->assertOk()->assertDontSee('cdn.example.com');
        $this->assertFalse(Stream::first()->fresh()->is_direct);
    }

    public function test_live_oqimsiz_kanal_yoq_olgani_oxirida(): void
    {
        $this->channel('dead', ['health_status' => 0], ['priority' => 99]);
        $this->channel('alive', [], ['priority' => 1]);
        Channel::create(['name' => 'Empty', 'slug' => 'empty', 'is_active' => true]);

        $response = $this->get('/en/live')->assertOk();

        $this->assertSame(['alive', 'dead'], $response->viewData('channels')->pluck('slug')->all());
        $response->assertSeeInOrder(['/en/channel/alive', 'LIVE', '/en/channel/dead', 'Offline'], false);
    }

    public function test_adminda_belgi_saqlanadi(): void
    {
        $channel = $this->channel('admin', ['is_direct' => true]);
        $stream = $channel->streams()->first();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.channels.edit', $channel))->assertOk()->assertSee('[is_direct]', false);

        $save = fn (string $direct) => $this->actingAs($admin)->put(route('admin.channels.update', $channel), [
            'name' => 'Admin', 'slug' => 'admin', 'is_active' => 1,
            'streams' => [['id' => $stream->id, 'label' => 'HD', 'url' => $stream->url, 'is_active' => '1', 'is_direct' => $direct]],
        ])->assertSessionHasNoErrors();

        $save('1');
        $this->assertTrue($channel->streams()->first()->is_direct);
        $save('0');
        $this->assertFalse($channel->streams()->first()->is_direct);
    }

    public function test_demo_10_maqola_5_tilda_va_qayta_yozilmaydi(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(10, News::published()->count());
        $this->assertSame(10, News::published()->distinct()->count('sports_category_id'));
        foreach (['en', 'uz', 'ru', 'es', 'ar'] as $code) {
            $rows = NewsTranslation::where('language_id', Language::where('code', $code)->value('id'))->get();
            $this->assertCount(10, $rows, $code);
            $this->assertCount(10, $rows->pluck('content')->unique(), $code);
        }

        // Admin o'chirgan kanal qayta seed'da yonib qolmasin
        Channel::where('slug', 'fifa-plus')->firstOrFail()->update(['is_active' => false]);
        $counts = [Channel::count(), Stream::count(), News::count()];
        $this->seed(DemoDataSeeder::class);

        $this->assertSame($counts, [Channel::count(), Stream::count(), News::count()]);
        $this->assertFalse(Channel::where('slug', 'fifa-plus')->first()->is_active);
    }

    public function test_kanallar_togri_toldirilgan(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertGreaterThanOrEqual(20, Channel::active()->count());
        foreach (Channel::with('streams')->get() as $channel) {
            $this->assertFileExists(public_path($channel->logo_path), $channel->slug);
            $this->assertNotEmpty($channel->streams, $channel->slug);
            foreach ($channel->streams as $stream) {
                $this->assertStringStartsWith('https://', $stream->url);
                $this->assertTrue($stream->is_direct);
            }
        }
    }

    /** Soxta "ESPN" sinov roligi va bo'lmagan voqealar saytda qolmasin, lekin o'chirilmasin ham. */
    public function test_eski_namunalar_yashiriladi(): void
    {
        $old = $this->channel('espn', ['url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8']);
        $mine = $this->channel('mine');
        $fake = News::create(['status' => 'published', 'published_at' => now(), 'sports_category_id' => SportsCategory::first()->id]);
        $fake->translations()->create(['language_id' => Language::where('code', 'en')->value('id'), 'title' => 'x', 'slug' => 'lakers-win-nba-championship', 'content' => 'x']);

        $this->seed(DemoDataSeeder::class);

        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($mine->fresh()->is_active);
        $this->assertSame('archived', $fake->fresh()->status);
    }
}
