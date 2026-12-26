<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\SportMatch;
use App\Models\Team;
use App\Services\Live\LiveScoreboard;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jonli skorbord — API, kesh va bosh sahifa vidjeti.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * Bu endpoint HAR BIR tomoshabin tomonidan HAR 30 SONIYADA chaqiriladi.
 * 500 bir vaqtdagi tomoshabin = daqiqasiga 1000 so'rov. Shuning uchun
 * keshning ISHLAYOTGANI — funksiyaning o'zi qadar muhim: kesh sinsa,
 * sayt aynan yuk ko'tarilganda sekinlashadi.
 */
class LiveScoreboardTest extends TestCase
{
    use RefreshDatabase;

    private function match(array $attributes = []): SportMatch
    {
        static $n = 0;
        $n++;

        // FK ATAYLAB: jamoasiz o'yinda Eloquent eager-load so'rovini umuman
        // yubormaydi va undagi xato ustun nomi sezilmay qoladi.
        return SportMatch::factory()->create(array_merge([
            'home_team_id' => Team::factory()->named("Home {$n}"),
            'away_team_id' => Team::factory()->named("Away {$n}"),
            'slug' => "match-{$n}",
            'status' => 'scheduled',
            'kickoff_at' => now()->addHours(2),
        ], $attributes));
    }

    /* ───────────────── payload ───────────────── */

    public function test_jonli_oyin_live_royxatida(): void
    {
        $this->match([
            'status' => 'live',
            'home_score' => 2,
            'away_score' => 1,
            'minute' => 67,
        ]);

        $payload = app(LiveScoreboard::class)->payload();

        $this->assertCount(1, $payload['live']);
        $this->assertSame([], $payload['upcoming']);

        $row = $payload['live'][0];
        $this->assertStringStartsWith('Home ', $row['home']);
        $this->assertStringStartsWith('Away ', $row['away']);
        $this->assertSame(2, $row['home_score']);
        $this->assertSame(1, $row['away_score']);
        $this->assertSame(67, $row['minute']);
        $this->assertTrue($row['is_live']);
    }

    /** Keyingi 6 soat ichidagi o'yinlar — `upcoming`. */
    public function test_yaqin_oyin_upcoming_royxatida(): void
    {
        $this->match(['kickoff_at' => now()->addHours(3)]);

        $payload = app(LiveScoreboard::class)->payload();

        $this->assertSame([], $payload['live']);
        $this->assertCount(1, $payload['upcoming']);
        $this->assertFalse($payload['upcoming'][0]['is_live']);
        // Daqiqa faqat jonli o'yinda bo'ladi.
        $this->assertNull($payload['upcoming'][0]['minute']);
    }

    /** 6 soatdan uzoq va allaqachon tugagan o'yinlar KIRMAYDI. */
    public function test_uzoq_va_tugagan_oyinlar_kirmaydi(): void
    {
        $this->match(['kickoff_at' => now()->addHours(12)]);          // juda uzoq
        $this->match(['kickoff_at' => now()->subHours(2)]);           // o'tib ketgan
        $this->match(['status' => 'finished', 'kickoff_at' => now()->addHour()]);

        $payload = app(LiveScoreboard::class)->payload();

        $this->assertSame([], $payload['live']);
        $this->assertSame([], $payload['upcoming']);
    }

    /** Jonli o'yinlar yaqinlashayotganlardan OLDIN turishi kerak. */
    public function test_jonli_oyinlar_birinchi_boladi(): void
    {
        $this->match(['kickoff_at' => now()->addMinutes(30)]);
        $this->match(['status' => 'live', 'kickoff_at' => now()->subMinutes(20)]);

        $payload = app(LiveScoreboard::class)->payload();

        $this->assertCount(1, $payload['live']);
        $this->assertCount(1, $payload['upcoming']);
    }

    /**
     * Vaqt ISO8601 da uzatiladi — brauzer uni O'Z mintaqasida ko'rsatadi.
     *
     * Serverda formatlangan "20:00" yuborsak, u UTC bo'lib qolardi va
     * toshkentlik foydalanuvchi uchun 5 soat xato bo'lardi.
     */
    public function test_vaqt_iso8601_da_uzatiladi(): void
    {
        $match = $this->match(['kickoff_at' => now()->addHour()]);

        $payload = app(LiveScoreboard::class)->payload();

        $this->assertSame(
            $match->kickoff_at->toIso8601String(),
            $payload['upcoming'][0]['kickoff_at'],
        );
    }

    /* ───────────────── kesh ───────────────── */

    /**
     * Ikkinchi chaqiriq BAZAGA BORMASLIGI kerak.
     *
     * Bu test funksiyaning o'zi qadar muhim: endpoint har bir tomoshabin
     * tomonidan har 30 soniyada chaqiriladi, kesh sinsa sayt aynan yuk
     * ko'tarilganda sekinlashadi.
     */
    public function test_ikkinchi_chaqiriq_bazaga_bormaydi(): void
    {
        $this->match(['status' => 'live']);

        $scoreboard = app(LiveScoreboard::class);

        $scoreboard->payload();                      // keshni to'ldiradi

        DB::enableQueryLog();
        $scoreboard->payload();                      // keshdan o'qiydi

        $this->assertCount(0, DB::getQueryLog(), 'Kesh ishlamadi — ikkinchi chaqiriq bazaga bordi.');
    }

    public function test_refresh_keshni_chetlab_otadi(): void
    {
        $scoreboard = app(LiveScoreboard::class);
        $scoreboard->payload();

        $this->assertSame([], Cache::get(LiveScoreboard::CACHE_KEY)['live']);

        // Hodisasiz yoziladi: observer keshni o'zi tozalaydi, ommaviy
        // update()/upsert() esa yo'q — refresh() aynan o'sha holat uchun.
        SportMatch::withoutEvents(fn () => $this->match(['status' => 'live']));

        // payload() hali eski keshni beradi...
        $this->assertSame([], $scoreboard->payload()['live']);

        // ...refresh() esa qayta quradi.
        $this->assertCount(1, $scoreboard->refresh()['live']);
        $this->assertCount(1, $scoreboard->payload()['live']);
    }

    /* ───────────────── API ───────────────── */

    public function test_api_json_qaytaradi(): void
    {
        $this->match(['status' => 'live', 'home_score' => 3, 'away_score' => 0]);

        $this->getJson('/api/live/scores')
            ->assertOk()
            ->assertJsonStructure(['updated_at', 'live', 'upcoming'])
            ->assertJsonPath('live.0.home_score', 3)
            ->assertJsonPath('live.0.is_live', true);
    }

    /** Brauzer va CDN ham keshlashi uchun. */
    public function test_api_cache_control_header_beradi(): void
    {
        $response = $this->getJson('/api/live/scores')->assertOk();

        $this->assertStringContainsString(
            'max-age='.LiveScoreboard::TTL,
            (string) $response->headers->get('Cache-Control'),
        );
    }

    /** Endpoint TOKENSIZ ishlashi kerak — uni sahifaning o'z JS'i chaqiradi. */
    public function test_api_tokensiz_ishlaydi(): void
    {
        $this->getJson('/api/live/scores')->assertOk();
    }

    /* ───────────────── bosh sahifa vidjeti ───────────────── */

    /** Birinchi chizish SERVERDA — JS'siz ham hisob ko'rinishi kerak. */
    public function test_bosh_sahifada_hisob_serverda_chiziladi(): void
    {
        $this->seed(LanguageSeeder::class);

        $this->match([
            'home_team_id' => Team::factory()->named('Arsenal'),
            'away_team_id' => Team::factory()->named('Chelsea'),
            'status' => 'live',
            'home_score' => 2,
            'away_score' => 1,
        ]);

        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringContainsString('data-widget="live-scoreboard"', $html);
        // Alpine'ning boshlang'ich holati HTML ichida bo'lishi shart.
        $this->assertStringContainsString('Arsenal', $html);
        $this->assertStringContainsString('liveScoreboard(', $html);
    }

    /** Jonli va yaqin o'yin bo'lmasa blok UMUMAN chiqmasligi kerak. */
    public function test_oyin_yoq_bolsa_vidjet_chiqmaydi(): void
    {
        $this->seed(LanguageSeeder::class);

        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-widget="live-scoreboard"', $html);
    }

    /* ───────────────── P-6: activeViewers keshi ───────────────── */

    /**
     * AUDITDAGI P-6.
     *
     * `COUNT(DISTINCT session_id)` har bir tomoshabin tomonidan har 30
     * soniyada chaqirilardi.
     * Keshsiz: 500 tomoshabin = daqiqasiga 1000 ta og'ir COUNT.
     */
    public function test_active_viewers_keshlanadi(): void
    {
        $channel = Channel::create(['name' => 'Kanal', 'slug' => 'kanal']);
        DB::table('stream_viewers')->insert([
            'channel_id' => $channel->id,
            'session_id' => 'sess-1',
            'last_seen_at' => now()->subMinute(),
        ]);

        $this->getJson('/api/analytics/viewers')
            ->assertOk()
            ->assertJsonPath('viewers', 1);

        DB::enableQueryLog();
        $this->getJson('/api/analytics/viewers')->assertOk()->assertJsonPath('viewers', 1);

        $counts = collect(DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/analytics_events|stream_viewers/i', $q['query']) === 1);

        $this->assertCount(0, $counts, 'activeViewers keshlanmadi — har so\'rov COUNT bajaryapti.');
    }

    /** Kanal bo'yicha filtr alohida kesh kaliti olishi kerak. */
    public function test_kanal_filtri_alohida_kesh_kaliti(): void
    {
        $this->getJson('/api/analytics/viewers')->assertOk();
        $this->getJson('/api/analytics/viewers?channel_id=7')->assertOk();

        $this->assertTrue(Cache::has('analytics.viewers.all'));
        $this->assertTrue(Cache::has('analytics.viewers.7'));
    }
}
