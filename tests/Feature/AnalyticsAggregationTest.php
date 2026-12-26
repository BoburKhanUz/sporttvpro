<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Channel;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsAggregationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-20 12:05:00'));
    }

    private function event(string $at, string $type = 'stream_play', ?Channel $channel = null, ?int $watch = null, string $session = 's'): void
    {
        AnalyticsEvent::create([
            'event_type' => $type,
            'channel_id' => $channel?->id,
            'session_id' => $session,
            'watch_duration' => $watch,
            'created_at' => $at,
        ]);
    }

    /** @param array<string, mixed> $values */
    private function hourly(string $hour, ?Channel $channel, array $values = []): void
    {
        DB::table('analytics_hourly')->insert(['hour' => $hour, 'channel_id' => $channel?->id] + $values);
    }

    private function siteTotal(string $hour): ?object
    {
        return DB::table('analytics_hourly')->whereNull('channel_id')->where('hour', $hour)->first();
    }

    public function test_soat_boshidagi_hodisa_faqat_oz_soatiga_yoziladi(): void
    {
        $this->event('2026-12-20 10:00:00');
        $this->event('2026-12-20 11:00:00');
        $this->event('2026-12-20 12:00:00');

        $this->artisan('analytics:aggregate --hours=2')->assertSuccessful();

        $this->assertEquals(1, $this->siteTotal('2026-12-20 10:00:00')->stream_plays);
        $this->assertEquals(1, $this->siteTotal('2026-12-20 11:00:00')->stream_plays);
        $this->assertNull($this->siteTotal('2026-12-20 12:00:00'), 'tugamagan soat yozilmasin');
    }

    /** Scheduler 09:00-10:00 da ishlamagan; keyingi soat yozilgan bo'lsa ham bo'shliq to'ladi. */
    public function test_otkazib_yuborilgan_soatlar_keyingi_ishda_toladi(): void
    {
        $channel = Channel::create(['name' => 'Kanal']);
        $this->event('2026-12-20 08:30:00', channel: $channel);
        $this->event('2026-12-20 09:30:00', channel: $channel);
        $this->hourly('2026-12-20 08:00:00', null, ['stream_plays' => 77]);
        $this->hourly('2026-12-20 10:00:00', null, ['stream_plays' => 88]);

        $this->artisan('analytics:aggregate')->assertSuccessful();

        $this->assertEquals(1, $this->siteTotal('2026-12-20 09:00:00')->stream_plays);
        $this->assertDatabaseHas('analytics_hourly', [
            'hour' => '2026-12-20 09:00:00', 'channel_id' => $channel->id, 'stream_plays' => 1,
        ]);
        // Tayyor soatlar qayta hisoblanmaydi
        $this->assertEquals(77, $this->siteTotal('2026-12-20 08:00:00')->stream_plays);
        $this->assertEquals(88, $this->siteTotal('2026-12-20 10:00:00')->stream_plays);
    }

    public function test_orqaga_qidirish_bir_hafta_bilan_cheklangan(): void
    {
        $this->event('2026-12-01 09:30:00');

        $this->artisan('analytics:aggregate')->assertSuccessful();

        $this->assertSame(168, DB::table('analytics_hourly')->count());
        $this->assertNull($this->siteTotal('2026-12-01 09:00:00'));
    }

    public function test_qayta_agregatsiya_yaratilgan_vaqtni_saqlaydi(): void
    {
        $this->event('2026-12-20 11:30:00');
        $this->artisan('analytics:aggregate')->assertSuccessful();

        $this->travel(10)->minutes();
        $this->event('2026-12-20 11:40:00');
        $this->artisan('analytics:aggregate')->assertSuccessful();

        $row = $this->siteTotal('2026-12-20 11:00:00');
        $this->assertSame('2026-12-20 12:05:00', $row->created_at);
        $this->assertSame('2026-12-20 12:15:00', $row->updated_at);
        $this->assertEquals(2, $row->stream_plays);
        $this->assertSame(1, DB::table('analytics_hourly')->count());
    }

    /** Endpoint 2^31-1 ni qabul qiladi: ikkitasi integer ustunni toshirib, soatni yiqitardi. */
    public function test_soxta_davomiylik_jamini_buzmaydi(): void
    {
        $this->event('2026-12-20 11:10:00', 'stream_end', watch: 2147483647);
        $this->event('2026-12-20 11:20:00', 'stream_end', watch: 2147483647);
        $this->event('2026-12-20 11:30:00', 'stream_end', watch: 100);

        $this->artisan('analytics:aggregate')->assertSuccessful();

        $this->assertEquals(2 * 86400 + 100, $this->siteTotal('2026-12-20 11:00:00')->total_watch_seconds);
    }

    public function test_kanal_ochirilsa_sayt_jami_kopaymaydi(): void
    {
        $channel = Channel::create(['name' => 'Kanal']);
        $this->hourly('2026-12-20 11:00:00', null, ['stream_plays' => 5]);
        $this->hourly('2026-12-20 11:00:00', $channel, ['stream_plays' => 5]);

        $channel->delete();

        $this->assertEquals(5, DB::table('analytics_hourly')->whereNull('channel_id')->sum('stream_plays'));
    }

    public function test_bir_soatga_ikkinchi_jami_qator_yozilmaydi(): void
    {
        $this->hourly('2026-12-20 11:00:00', null);

        $this->expectException(QueryException::class);
        $this->hourly('2026-12-20 11:00:00', null);
    }

    public function test_migratsiya_eski_ortiqcha_jamilarni_tozalaydi(): void
    {
        $migration = require database_path('migrations/2026_12_26_000011_protect_site_totals_in_analytics_hourly.php');
        $migration->down();

        // nullOnDelete davridan qolgan holat: o'chirilgan kanal qatori NULL bo'lib qolgan
        $this->hourly('2026-12-20 10:00:00', null, ['stream_plays' => 9]);
        $this->hourly('2026-12-20 11:00:00', null, ['stream_plays' => 3]);
        $this->hourly('2026-12-20 11:00:00', null, ['stream_plays' => 7]);

        $migration->up();

        $this->assertEquals([9, 7], DB::table('analytics_hourly')->orderBy('hour')->pluck('stream_plays')->all());
        $this->assertTrue(collect(DB::getSchemaBuilder()->getIndexes('analytics_hourly'))
            ->contains(fn (array $index) => $index['columns'] === ['hour', 'channel_id'] && $index['unique']));
    }

    public function test_tozalash_muddatlari(): void
    {
        $channel = Channel::create(['name' => 'Kanal']);
        $this->event('2026-11-01 00:00:00');
        $this->event('2026-12-19 00:00:00');
        $this->hourly('2025-11-01 00:00:00', null);
        $this->hourly('2026-01-01 00:00:00', null);
        foreach (['eski' => '2026-12-18 00:00:00', 'yangi' => '2026-12-20 12:00:00'] as $session => $seen) {
            DB::table('stream_viewers')->insert(['channel_id' => $channel->id, 'session_id' => $session, 'last_seen_at' => $seen]);
        }

        $this->artisan('analytics:cleanup --days=30')->assertSuccessful();

        $this->assertSame(1, AnalyticsEvent::count());
        $this->assertSame(['2026-01-01 00:00:00'], DB::table('analytics_hourly')->pluck('hour')->all());
        $this->assertSame(['yangi'], DB::table('stream_viewers')->pluck('session_id')->all());

        $this->artisan('analytics:cleanup --hourly-days=30')->assertSuccessful();
        $this->assertSame(0, DB::table('analytics_hourly')->count());
    }

    public function test_dashboard_jamini_ikki_barobar_qilmaydi(): void
    {
        $this->seed(LanguageSeeder::class);
        $first = Channel::create(['name' => 'Kam korilgan']);
        $second = Channel::create(['name' => 'Kop korilgan']);

        $this->hourly('2026-12-20 11:00:00', null, ['page_views' => 40, 'stream_plays' => 30, 'stream_errors' => 2, 'total_watch_seconds' => 10800]);
        $this->hourly('2026-12-20 11:00:00', $first, ['page_views' => 15, 'stream_plays' => 20, 'total_watch_seconds' => 3600]);
        $this->hourly('2026-12-20 11:00:00', $second, ['page_views' => 25, 'stream_plays' => 10, 'total_watch_seconds' => 7200]);
        $this->hourly('2026-12-17 11:00:00', null, ['page_views' => 5, 'stream_plays' => 5]);
        $this->hourly('2026-12-10 11:00:00', null, ['page_views' => 1000]);

        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Kop korilgan', '2.0', 'Kam korilgan', '1.0']);

        $viewing = $response->viewData('viewing');
        $this->assertEquals(['page_views' => 40, 'stream_plays' => 30, 'stream_errors' => 2, 'watch_seconds' => 10800], (array) $viewing['day']);
        $this->assertEquals(['page_views' => 45, 'stream_plays' => 35, 'stream_errors' => 2, 'watch_seconds' => 10800], (array) $viewing['week']);
        $this->assertCount(2, $response->viewData('topChannels'));
    }

    public function test_dashboard_malumotsiz_ochiladi(): void
    {
        $this->seed(LanguageSeeder::class);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No viewing data yet.');
    }
}
