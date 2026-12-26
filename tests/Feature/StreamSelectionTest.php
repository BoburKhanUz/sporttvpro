<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\MatchDetail;
use App\Models\SportMatch;
use App\Models\Stream;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Match va kanal sahifasi oqimni bir xil qoida bilan tanlaydi: o'lik oqim faqat sog'lomi yo'q bo'lsa. */
class StreamSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LanguageSeeder::class);
    }

    /** @param array<string, array<string, mixed>> $streams label => ustunlar */
    private function channel(string $name, array $streams): Channel
    {
        $channel = Channel::create(['name' => $name, 'is_active' => true]);

        foreach ($streams as $label => $attributes) {
            Stream::create($attributes + [
                'channel_id' => $channel->id,
                'label' => $label,
                'url' => 'https://cdn.example.test/'.$label.'.m3u8',
                'is_active' => true,
                'health_status' => 1,
            ]);
        }

        return $channel;
    }

    /** @param list<Channel> $broadcasts */
    private function match(?Channel $primary, array $broadcasts = []): SportMatch
    {
        $match = SportMatch::factory()->live(1, 0)->create(['channel_id' => $primary?->id]);
        $match->channels()->attach(array_map(fn (Channel $c) => $c->id, $broadcasts));

        return $match;
    }

    private function matchPage(SportMatch $match): TestResponse
    {
        return $this->get("/en/match/{$match->slug}")->assertOk();
    }

    /** @return list<string> */
    private function labels(TestResponse $response): array
    {
        return collect($response->viewData('streams'))->pluck('label')->all();
    }

    public function test_kanal_va_match_sahifasi_bir_xil_royxat_beradi(): void
    {
        $channel = $this->channel('Asosiy', [
            'olik' => ['health_status' => 0, 'priority' => 0, 'is_primary' => true],
            'zaxira' => ['priority' => 1],
            'birinchi' => ['priority' => 9, 'is_primary' => true],
            'ochirilgan' => ['is_active' => false],
        ]);

        $expected = ['birinchi', 'zaxira'];

        $this->assertSame($expected, $this->labels($this->get('/en/channel/'.$channel->slug)->assertOk()));
        $this->assertSame($expected, $this->labels($this->matchPage($this->match($channel))));
    }

    public function test_hammasi_olik_bolsa_hammasi_korinadi(): void
    {
        $channel = $this->channel('Asosiy', [
            'b' => ['health_status' => 0, 'priority' => 0],
            'a' => ['health_status' => 0, 'priority' => 1, 'is_primary' => true],
        ]);

        $this->assertSame(['a', 'b'], $this->labels($this->get('/en/channel/'.$channel->slug)->assertOk()));
        $this->assertSame(['a', 'b'], $this->labels($this->matchPage($this->match($channel))));
    }

    /** Asosiy kanal o'lik, translyatsiya kanali sog'lom: havola ham sog'lomiga olib borsin. */
    public function test_salomatlik_barcha_kanallar_boylab_hisoblanadi(): void
    {
        $dead = $this->channel('Olik kanal', ['x' => ['health_status' => 0], 'y' => ['health_status' => 0]]);
        $alive = $this->channel('Tirik kanal', ['yomon' => ['health_status' => 0], 'yaxshi' => ['priority' => 5]]);

        $response = $this->matchPage($this->match($dead, [$dead, $alive]));

        $this->assertSame(['Tirik kanal — yaxshi'], $this->labels($response));
        $this->assertTrue($response->viewData('watchChannel')->is($alive));
    }

    public function test_asosiy_kanal_birinchi_va_takrorlanmaydi(): void
    {
        $primary = $this->channel('Asosiy', ['hd' => []]);
        $other = $this->channel('Boshqa', ['sd' => ['is_primary' => true]]);

        $response = $this->matchPage($this->match($primary, [$other, $primary]));

        $this->assertSame(['hd', 'Boshqa — sd'], $this->labels($response));
        $this->assertTrue($response->viewData('watchChannel')->is($primary));
    }

    public function test_ochirilgan_asosiy_kanal_ijro_etilmaydi(): void
    {
        $off = $this->channel('Ochirilgan', ['x' => []]);
        $on = $this->channel('Yoqilgan', ['y' => []]);
        $off->update(['is_active' => false]);

        $this->assertSame(['Yoqilgan — y'], $this->labels($this->matchPage($this->match($off, [$off, $on]))));
        $this->assertSame([], $this->labels($this->matchPage($this->match($off))));
    }

    public function test_oqim_yoq_bolsa_sahifa_ochiladi(): void
    {
        $response = $this->matchPage($this->match(null));

        $this->assertSame([], $this->labels($response));
        $this->assertNull($response->viewData('watchChannel'));
    }

    /** "Qayerda ko'rish" bloki pleyerda yo'q o'lik kanalga havola bermasin. */
    public function test_qayerda_korish_bloki_olik_kanalni_chiqarmaydi(): void
    {
        $dead = $this->channel('Olik kanal', ['x' => ['health_status' => 0]]);
        $alive = $this->channel('Tirik kanal', ['y' => []]);
        $match = $this->match(null, [$dead, $alive]);
        $match->load('channels.activeStreams');

        $html = (string) view('components.match-broadcasts', [
            'detail' => (new MatchDetail)->toData(),
            'match' => $match,
        ]);

        $this->assertStringContainsString('Tirik kanal', $html);
        $this->assertStringNotContainsString('Olik kanal', $html);
    }
}
