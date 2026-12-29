<?php

namespace Tests\Feature;

use App\Models\AdNetwork;
use App\Models\AdSlot;
use App\Models\User;
use App\Services\AdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Har davlatga o'z reklamasi: begona davlat reklamasi hech qachon chiqmasin. */
class AdGeoTargetingTest extends TestCase
{
    use RefreshDatabase;

    private AdSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->slot = AdSlot::create(['key' => 'header_banner', 'name' => 'Header', 'sort_order' => 1]);
    }

    private function network(string $name, ?array $countries, array $extra = []): AdNetwork
    {
        $network = AdNetwork::create(['name' => $name, 'network_name' => 'custom', 'country_codes' => $countries, 'is_active' => true] + $extra);
        $network->placements()->create(['ad_slot_id' => $this->slot->id, 'ad_code' => "<b>{$name}</b>", 'is_active' => true]);

        return $network;
    }

    /** @param array<string, string> $headers */
    private function country(string $ip, array $headers = []): ?string
    {
        $request = Request::create('/');
        $request->headers->add($headers);
        $this->app->instance('request', $request);

        return $this->app->make(AdService::class)->detectCountry($ip);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function form(string $countries): array
    {
        return ['name' => 'Tarmoq', 'network_name' => 'custom', 'country_codes' => $countries, 'priority' => 0, 'is_active' => 1];
    }

    #[DataProvider('unknownCodes')]
    public function test_notogri_davlat_kodi_xato_beradi(string $input, string $word): void
    {
        $this->admin()->post(route('admin.ads.store'), $this->form($input))
            ->assertSessionHasErrors('country_codes');

        $this->assertStringContainsString($word, session('errors')->first('country_codes'));
        $this->assertSame(0, AdNetwork::count());
    }

    public static function unknownCodes(): array
    {
        return ['uch harf' => ['UZB', 'UZB'], 'nom' => ['UZ, Russia', 'Russia'], 'yoq kod' => ['UZ, ZZ', 'ZZ']];
    }

    #[DataProvider('knownCodes')]
    public function test_kodlar_har_xil_ajratilsa_ham_saqlanadi(string $input, ?array $expected): void
    {
        $this->admin()->post(route('admin.ads.store'), $this->form($input))->assertSessionHasNoErrors();

        $this->assertSame($expected, AdNetwork::sole()->country_codes);
    }

    public static function knownCodes(): array
    {
        return [
            'probel' => ['RU KZ', ['RU', 'KZ']],
            'aralash' => ["ru,KZ; uz\nru", ['RU', 'KZ', 'UZ']],
            'uk' => ['uk', ['GB']],
            'bosh' => ['', null],
        ];
    }

    public function test_cdn_sarlavhasi_har_sorovda_oqiladi(): void
    {
        $this->assertSame('RU', $this->country('8.8.8.8', ['CF-IPCountry' => 'RU']));
        $this->assertSame('BR', $this->country('8.8.8.8', ['CF-IPCountry' => 'BR']), 'Eski davlat keshdan qaytmasin.');
    }

    public function test_aniqlanmagan_davlat_sukut_davlat_reklamasini_kormaydi(): void
    {
        Http::fake(['ip-api.com/*' => Http::response('', 500)]);
        $this->network('FAQAT-UZ', ['UZ']);

        // XX — Cloudflare "bilmayman" degani, T1 — Tor
        foreach (['XX', 'T1'] as $code) {
            $country = $this->country('8.8.8.8', ['CF-IPCountry' => $code]);
            $this->assertNull($country);
            $this->assertNull($this->app->make(AdService::class)->getAdForSlot('header_banner', $country));
        }
        $this->assertSame('UZ', $this->country('127.0.0.1'));
    }

    public function test_xizmat_bir_marta_ishlamasa_bir_sutka_eslab_qolinmaydi(): void
    {
        Http::fakeSequence('ip-api.com/*')->push('', 500)->push(['status' => 'success', 'countryCode' => 'KZ']);

        $this->assertNull($this->country('8.8.8.8'));
        $this->assertNull($this->country('8.8.8.8'), 'Nosoz xizmatga har sahifada so\'rov ketmasin.');
        $this->travel(6)->minutes();
        $this->assertSame('KZ', $this->country('8.8.8.8'));
        $this->travel(20)->hours();
        $this->assertSame('KZ', $this->country('8.8.8.8'));
        Http::assertSentCount(2);
    }

    public function test_admin_jadvali_saytdagi_reklamaning_ozini_korsatadi(): void
    {
        $this->network('GLOBAL', null, ['priority' => 90]);
        $this->network('OZBEK', ['UZ']);
        $this->network('ZAXIRA', null, ['is_fallback' => true, 'priority' => 99]);
        $service = $this->app->make(AdService::class);

        $rows = $service->coverage()['rows'];

        $this->assertSame(['UZ', '*'], array_keys($rows));
        $this->assertSame('OZBEK', $rows['UZ']['header_banner']['network']->name);
        $this->assertSame('GLOBAL', $rows['*']['header_banner']['network']->name);
        $this->assertSame('<b>OZBEK</b>', $service->getAdForSlot('header_banner', 'UZ'));
        $this->assertSame('<b>GLOBAL</b>', $service->getAdForSlot('header_banner', 'BR'));
        $this->admin()->get(route('admin.ads.index'))->assertOk()->assertSeeInOrder(['UZ', 'OZBEK', 'Boshqa davlatlar', 'GLOBAL']);
    }

    public function test_bir_slotga_ikkinchi_kod_500_emas_xato_beradi(): void
    {
        $network = $this->network('A', ['UZ']);

        $this->admin()->post(route('admin.ads.store-placement', $network), ['ad_slot_id' => $this->slot->id, 'ad_code' => 'x', 'is_active' => 1])
            ->assertSessionHasErrors('ad_slot_id');
    }

    /** `$slot` Blade'da band: kalit bo'sh chiqib, blokni CSS yoki statistikada ajratib bo'lmasdi. */
    public function test_reklama_blokida_slot_kaliti_bor(): void
    {
        $this->network('A', null);

        $this->assertStringContainsString('data-ad-slot="header_banner"', Blade::render('<x-ad slot="header_banner" />'));
    }

    /** Shablondagi kalit ro'yxatda bo'lmasa, u joyda reklama hech qachon chiqmaydi. */
    public function test_shablonlardagi_hamma_slot_royxatda_bor(): void
    {
        $used = [];
        foreach ([...glob(resource_path('views/pages/*/*.blade.php')), ...glob(resource_path('views/{pages,layouts}/*.blade.php'), GLOB_BRACE)] as $file) {
            preg_match_all('/<x-ad slot="([^"]+)"/', file_get_contents($file), $m);
            array_push($used, ...$m[1]);
        }

        $this->assertNotEmpty($used);
        $this->assertSame([], array_values(array_diff($used, array_keys(AdSlot::SLOTS))));
    }
}
