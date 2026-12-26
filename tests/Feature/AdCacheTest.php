<?php

namespace Tests\Feature;

use App\Models\AdNetwork;
use App\Models\AdPlacement;
use App\Models\AdSlot;
use App\Models\User;
use App\Services\AdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Reklama keshi: tozalash hamma mamlakatni qamraydi, bo'sh natija ham keshlanadi. */
class AdCacheTest extends TestCase
{
    use RefreshDatabase;

    private AdSlot $slot;

    private AdNetwork $network;

    private AdPlacement $placement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->slot = AdSlot::create(['key' => 'sidebar_ad', 'name' => 'Sidebar']);
        $this->network = $this->makeNetwork();
        $this->placement = $this->network->placements()->create([
            'ad_slot_id' => $this->slot->id, 'ad_code' => 'ESKI',
        ]);
    }

    private function makeNetwork(array $attributes = []): AdNetwork
    {
        return AdNetwork::create(['name' => 'Tarmoq', 'network_name' => 'custom', ...$attributes]);
    }

    private function ad(?string $country = 'DE', string $slot = 'sidebar_ad'): ?string
    {
        // Har so'rovdagidek yangi nusxa.
        return $this->app->make(AdService::class)->getAdForSlot($slot, $country);
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();

        return count(DB::getQueryLog());
    }

    private function actingAsAdmin(): self
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    /* ───────────────── tozalash ───────────────── */

    #[DataProvider('stores')]
    public function test_tozalash_hech_bir_tarmoqda_yoq_mamlakatni_ham_qamraydi(string $store): void
    {
        config(['cache.default' => $store]);

        foreach (['DE', 'uz', null] as $country) {
            $this->assertSame('ESKI', $this->ad($country));
        }

        $this->placement->update(['ad_code' => 'YANGI']);
        $this->assertSame('ESKI', $this->ad(), 'keshlanmayapti — test hech narsani isbotlamaydi');

        $this->app->make(AdService::class)->clearCache();

        foreach (['DE', 'uz', null] as $country) {
            $this->assertSame('YANGI', $this->ad($country), 'mamlakat: '.($country ?? "yo'q"));
        }
    }

    public static function stores(): array
    {
        return ['array' => ['array'], 'database' => ['database']];
    }

    /** Hisoblagich bo'lganida kalit yo'qolgach 1 dan boshlanib, eski yozuv tirilardi. */
    public function test_versiya_keshdan_tushib_qolsa_eski_reklama_qaytmaydi(): void
    {
        $service = $this->app->make(AdService::class);

        Cache::forget('ad:version');
        $service->clearCache();
        $this->ad();
        $this->placement->update(['ad_code' => 'YANGI']);

        Cache::forget('ad:version');
        $service->clearCache();
        $this->assertSame('YANGI', $this->ad());

        $this->placement->update(['ad_code' => 'ENG YANGI']);
        Cache::forget('ad:version');
        $this->assertSame('ENG YANGI', $this->ad());
    }

    /** Tozalashdan OLDIN boshlangan so'rov natijasini keyin yozadi. */
    public function test_tozalash_paytidagi_soravning_eski_natijasi_ishlatilmaydi(): void
    {
        $raced = false;
        AdNetwork::retrieved(function () use (&$raced) {
            if (! $raced) {
                $raced = true;
                $this->app->make(AdService::class)->clearCache();
            }
        });

        $this->ad();
        $this->assertTrue($raced);
        AdPlacement::query()->update(['ad_code' => 'YANGI']);

        $this->assertSame('YANGI', $this->ad());
    }

    /* ───────────────── admin yozuv yo'llari ───────────────── */

    #[DataProvider('adminWrites')]
    public function test_har_bir_admin_yozuvi_keshni_tozalaydi(string $method, callable $url, array $data, ?string $expected): void
    {
        $this->actingAsAdmin();
        $this->assertSame('ESKI', $this->ad());

        $this->call($method, $url($this->network, $this->placement, $this->slot), $data)
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($expected, $this->ad());
    }

    public static function adminWrites(): array
    {
        $network = ['name' => 'N', 'network_name' => 'custom', 'priority' => 0];

        return [
            'toggle' => ['PATCH', fn ($n) => route('admin.ads.toggle', $n), [], null],
            'tarmoq tahriri' => ['PUT', fn ($n) => route('admin.ads.update', $n), [...$network, 'is_active' => 1, 'country_codes' => 'UZ'], null],
            "tarmoq o'chirish" => ['DELETE', fn ($n) => route('admin.ads.destroy', $n), [], null],
            'kod tahriri' => ['PUT', fn ($n, $p) => route('admin.ads.update-placement', [$n, $p]), ['ad_code' => 'YANGI', 'is_active' => 1], 'YANGI'],
            "kod o'chirish" => ['DELETE', fn ($n, $p) => route('admin.ads.destroy-placement', [$n, $p]), [], null],
            "slot o'chirish" => ['DELETE', fn ($n, $p, $s) => route('admin.ads.destroy-slot', $s), [], null],
        ];
    }

    public function test_yangi_slot_va_kod_bosh_natija_keshini_tozalaydi(): void
    {
        $this->actingAsAdmin();
        $version = fn () => Cache::get('ad:version');

        $this->assertNull($this->ad(slot: 'home_mid'));
        $before = $version();

        $this->post(route('admin.ads.store-slot'), ['key' => 'home_mid', 'name' => 'Home', 'type' => 'banner'])
            ->assertSessionHasNoErrors();
        $this->assertNotSame($before, $version());

        $this->assertNull($this->ad(slot: 'home_mid'));
        $this->post(route('admin.ads.store-placement', $this->network), [
            'ad_slot_id' => AdSlot::where('key', 'home_mid')->value('id'), 'ad_code' => 'BOSH', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('BOSH', $this->ad(slot: 'home_mid'));

        $before = $version();
        $this->post(route('admin.ads.store'), ['name' => 'N', 'network_name' => 'custom', 'priority' => 0])
            ->assertSessionHasNoErrors();
        $this->assertNotSame($before, $version());
    }

    /* ───────────────── bo'sh natija ───────────────── */

    public function test_sozlanmagan_slot_bazaga_faqat_bir_marta_boradi(): void
    {
        $slots = array_keys(AdSlot::SLOTS);
        $visit = function () use ($slots) {
            foreach ($slots as $slot) {
                $this->ad(slot: $slot);
            }
        };

        $this->assertGreaterThan(0, $this->countQueries($visit));
        $this->assertSame(0, $this->countQueries($visit));
    }

    /* ───────────────── 3 bosqichli tanlov ───────────────── */

    /** Bosqich priority'dan ustun: zaxira eng katta priority bilan ham oxirida. */
    public function test_mamlakat_keyin_global_keyin_zaxira(): void
    {
        $this->network->update(['priority' => 5]);
        $tiers = [
            'DE' => $this->makeNetwork(['country_codes' => ['DE', 'AT'], 'priority' => 1]),
            'ZAXIRA' => $this->makeNetwork(['is_fallback' => true, 'priority' => 9]),
        ];
        foreach ($tiers as $code => $network) {
            $network->placements()->create(['ad_slot_id' => $this->slot->id, 'ad_code' => $code]);
        }

        $this->assertSame('DE', $this->ad('de'));
        $this->assertSame('ESKI', $this->ad('FR'));
        $this->assertSame('ESKI', $this->ad(null));

        $this->network->update(['is_active' => false]);
        $this->app->make(AdService::class)->clearCache();

        $this->assertSame('DE', $this->ad('DE'));
        $this->assertSame('ZAXIRA', $this->ad('FR'));
    }

    /* ───────────────── kampaniya muddati ───────────────── */

    /** Bo'sh natija keshlangani uchun kampaniya kechikib boshlanmasin. */
    public function test_kampaniya_oz_vaqtida_boshlanadi_va_tugaydi(): void
    {
        $this->travelTo('2026-12-26 12:00:00');
        $this->network->update(['starts_at' => '2026-12-26 12:01:00', 'ends_at' => '2026-12-26 12:03:00']);

        $this->assertNull($this->ad());

        $this->travelTo('2026-12-26 12:00:59');
        $this->assertNull($this->ad());

        $this->travelTo('2026-12-26 12:01:00');
        $this->assertSame('ESKI', $this->ad());

        $this->travelTo('2026-12-26 12:03:00');
        $this->assertSame('ESKI', $this->ad());

        $this->travelTo('2026-12-26 12:03:01');
        $this->assertNull($this->ad());
    }

    /** Uzoq kampaniya kesh muddatini config'dan oshirmasin. */
    public function test_uzoq_chegara_kesh_muddatini_uzaytirmaydi(): void
    {
        $this->travelTo('2026-12-26 12:00:00');
        $this->network->update(['ends_at' => '2027-06-01']);
        $this->assertSame('ESKI', $this->ad());

        AdPlacement::query()->update(['ad_code' => 'YANGI']);
        $this->travel((int) config('ads.cache.ads'))->seconds();

        $this->assertSame('YANGI', $this->ad());
    }
}
