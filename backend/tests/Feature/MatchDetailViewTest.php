<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Language;
use App\Models\League;
use App\Models\MatchDetail;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Faza 4 — match sahifasidagi tafsilot bloklari (forma, H2H, sostav).
 *
 * Asosiy kafolat: tafsilot YO'Q bo'lishi normal holat va sahifa shundayam
 * to'liq ishlashi kerak. `matches:sync-details` cron hali yurmagan yoki
 * o'yin ESPN qoplamagan ligada bo'lishi mumkin.
 */
class MatchDetailViewTest extends TestCase
{
    use RefreshDatabase;

    private SportMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        Language::create([
            'code' => 'en', 'name' => 'English', 'native_name' => 'English',
            'status' => true, 'is_default' => true, 'sort_order' => 1,
        ]);

        $football = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        $league = League::create([
            'sports_category_id' => $football->id,
            'name' => 'Premier League', 'slug' => 'premier-league',
            'current_season' => '2026-2027',
            'provider' => 'espn', 'provider_code' => 'soccer/eng.1',
            'is_active' => true, 'has_standings' => true,
        ]);

        $this->match = SportMatch::create([
            'external_id' => 'espn:401878737',
            'external_source' => 'espn',
            'league_id' => $league->id,
            'sports_category_id' => $football->id,
            'home_team_id' => Team::firstOrCreate(['name' => 'Aston Villa'])->id,
            'away_team_id' => Team::firstOrCreate(['name' => 'Leeds United'])->id,
            'kickoff_at' => now()->addHours(3),
            'status' => 'scheduled',
        ]);

        Cache::flush();
    }

    private function url(): string
    {
        return "/en/match/{$this->match->slug}";
    }

    /** ESPN'ning haqiqiy tuzilishi (jonli tekshirilgan 2026-12-22). */
    private function detail(array $overrides = []): MatchDetail
    {
        return MatchDetail::create(array_merge([
            'match_id' => $this->match->id,
            'last_five_games' => [
                [
                    'team' => ['displayName' => 'Aston Villa'],
                    'events' => [
                        ['gameResult' => 'W', 'score' => '2-1', 'gameDate' => '2026-12-02T20:15Z',
                            'opponent' => ['displayName' => 'Everton']],
                        ['gameResult' => 'D', 'score' => '3-3', 'gameDate' => '2026-12-05T15:00Z',
                            'opponent' => ['displayName' => 'Crystal Palace']],
                    ],
                ],
            ],
            'h2h' => [[
                'summary' => 'AVL leads series 3-0-2',
                'events' => [
                    ['date' => '2026-02-21T15:00:00Z', 'competitors' => [
                        ['homeAway' => 'home', 'score' => '3', 'winner' => true,
                            'team' => ['displayName' => 'Aston Villa']],
                        ['homeAway' => 'away', 'score' => '1', 'winner' => false,
                            'team' => ['displayName' => 'Leeds United']],
                    ]],
                ],
            ]],
            'source' => 'espn',
            'synced_at' => now(),
        ], $overrides));
    }

    /* ──────────────────── tafsilotsiz holat ──────────────────── */

    public function test_tafsilotsiz_sahifa_ishlaydi(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('class="match-form', escape: false)
            ->assertDontSee('class="match-h2h', escape: false)
            ->assertDontSee('class="match-lineups', escape: false);
    }

    /** Hamma blok bo'sh bo'lsa ham bo'sh karta chiqmasligi kerak. */
    public function test_bosh_tafsilot_blok_chizmaydi(): void
    {
        $this->detail(['last_five_games' => [], 'h2h' => []]);

        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('class="match-form', escape: false)
            ->assertDontSee('class="match-h2h', escape: false);
    }

    /* ──────────────────── forma bloki ──────────────────── */

    public function test_forma_bloki_korinadi(): void
    {
        $this->detail();

        $this->get($this->url())
            ->assertOk()
            ->assertSee('class="match-form', escape: false)
            ->assertSee('Recent Form')
            ->assertSee('Everton')
            ->assertSee('Crystal Palace')
            ->assertSee('2-1');
    }

    public function test_formasiz_tafsilotda_forma_bloki_yoq(): void
    {
        $this->detail(['last_five_games' => []]);

        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('class="match-form', escape: false)
            ->assertSee('class="match-h2h', escape: false);
    }

    /* ──────────────────── H2H bloki ──────────────────── */

    public function test_h2h_bloki_korinadi(): void
    {
        $this->detail();

        $this->get($this->url())
            ->assertOk()
            ->assertSee('class="match-h2h', escape: false)
            ->assertSee('Head to Head');
    }

    /**
     * H2H ko'rsatkichi O'ZIMIZ hisoblanadi, ESPN'ning ingliz tilidagi
     * `summary` matni emas — u tarjima qilinmaydi.
     */
    public function test_h2h_korsatkichi_ozimiz_hisoblanadi(): void
    {
        $this->detail(['h2h' => [[
            'summary' => 'AVL leads series 3-0-2',
            'events' => [
                // Uy egasi (Aston Villa) 2 g'alaba, 1 durang
                ['competitors' => [
                    ['homeAway' => 'home', 'score' => '3', 'team' => ['displayName' => 'Aston Villa']],
                    ['homeAway' => 'away', 'score' => '1', 'team' => ['displayName' => 'Leeds United']],
                ]],
                ['competitors' => [
                    ['homeAway' => 'home', 'score' => '2', 'team' => ['displayName' => 'Aston Villa']],
                    ['homeAway' => 'away', 'score' => '0', 'team' => ['displayName' => 'Leeds United']],
                ]],
                ['competitors' => [
                    ['homeAway' => 'home', 'score' => '1', 'team' => ['displayName' => 'Aston Villa']],
                    ['homeAway' => 'away', 'score' => '1', 'team' => ['displayName' => 'Leeds United']],
                ]],
            ],
        ]]]);

        $response = $this->get($this->url())->assertOk();

        // 2 g'alaba, 1 durang, 0 mag'lubiyat
        $response->assertSee('2 W', escape: false);
        $response->assertSee('1 D', escape: false);
        $response->assertSee('0 L', escape: false);
    }

    /* ──────────────────── sostav bloki ──────────────────── */

    /**
     * ESPN kelajakdagi o'yinda ham `rosters` qaytaradi — jamoa nomi bor,
     * o'yinchi YO'Q. Bunda sostav bloki UMUMAN chizilmasligi kerak,
     * aks holda bo'sh karta chiqardi.
     */
    public function test_oyinchisiz_sostav_blok_chizmaydi(): void
    {
        $this->detail(['lineups' => [
            ['homeAway' => 'home', 'team' => ['displayName' => 'Aston Villa']],
            ['homeAway' => 'away', 'team' => ['displayName' => 'Leeds United']],
        ]]);

        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('class="match-lineups', escape: false);
    }

    public function test_oyinchili_sostav_korinadi(): void
    {
        $this->detail(['lineups' => [
            [
                'homeAway' => 'home',
                'team' => ['displayName' => 'Aston Villa'],
                'roster' => [
                    ['starter' => true, 'jersey' => '11',
                        'athlete' => ['displayName' => 'Ollie Watkins'],
                        'position' => ['abbreviation' => 'F']],
                    ['starter' => false, 'jersey' => '27',
                        'athlete' => ['displayName' => 'Morgan Rogers']],
                ],
            ],
        ]]);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('class="match-lineups', escape: false)
            ->assertSee('Lineups')
            ->assertSee('Ollie Watkins')
            ->assertSee('Substitutes')
            ->assertSee('Morgan Rogers');
    }

    /* ──────────────────── keshlash ──────────────────── */

    /**
     * Tafsilot BAZADAN o'qiladi — bu yerda tashqi so'rov bo'lmasligi kerak.
     * Tashqi so'rovni `matches:sync-details` cron bajaradi.
     */
    public function test_sahifa_tashqi_sorov_yubormaydi(): void
    {
        $this->detail();

        Http::fake();

        $this->get($this->url())->assertOk();

        Http::assertNothingSent();
    }

    public function test_kesh_kaliti_ishlatiladi(): void
    {
        $this->detail();

        $this->get($this->url())->assertOk();

        $this->assertNotNull(
            Cache::get("match.detail.{$this->match->id}"),
            'tafsilot kesh kaliti yozilmadi',
        );
    }

    /* ──────────────────── JSON-LD ──────────────────── */

    public function test_sports_event_json_ld_bor(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertSee('SportsEvent', escape: false)
            ->assertSee('Aston Villa');
    }

    /** Js::from() bitta qo'shtirnoq yozadi — bu JSON emas, qidiruv tizimi blokni tashlab yuboradi. */
    public function test_json_ld_haqiqiy_json(): void
    {
        $this->match->homeTeam->update(['name' => "Nott'm \"Forest\" </script>"]);
        $channel = Channel::create(['name' => 'Kanal', 'is_active' => true]);
        $channel->streams()->create(['label' => 'HD', 'url' => 'https://cdn.example.com/a.m3u8', 'is_active' => true, 'health_status' => 1]);
        $news = News::create(['status' => 'published', 'published_at' => now()->subHour()]);
        $news->translations()->create([
            'language_id' => Language::firstOrFail()->id, 'title' => "O'yin \"sharhi\"", 'slug' => 'sharh', 'content' => '<p>Matn</p>',
        ]);

        foreach ([$this->url(), "/en/team/{$this->match->awayTeam->slug}", route('channel.show', ['locale' => 'en', 'channel' => $channel->slug]), "/en/news/{$news->id}-sharh.html"] as $url) {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get($url)->getContent(), $blocks);
            $this->assertNotEmpty($blocks[1], $url);
            foreach ($blocks[1] as $json) {
                $this->assertIsArray(json_decode($json, true), $url.': '.json_last_error_msg());
            }
        }
    }

    /* ──────────────────── o'zbekcha sahifa ──────────────────── */

    public function test_ozbekcha_sahifada_inglizcha_va_kirillcha_matn_yoq(): void
    {
        Language::create(['code' => 'uz', 'name' => 'Uzbek', 'native_name' => "O'zbek", 'status' => true, 'sort_order' => 2]);
        Cache::flush();
        $this->detail();

        $html = $this->get("/uz/match/{$this->match->slug}")->assertOk()
            ->assertSee('Kelgusi')->assertDontSee('Upcoming')
            ->assertSee('soat ichida')
            ->getContent();

        $this->assertMatchesRegularExpression('#title="Everton — 2-1">\s*G\s*<#u', $html);
        $this->assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', str_replace('Русский', '', strip_tags($html)));
    }

    /** ESPN "3-0" ni g'olibdan boshlab yozadi: yutqazgan jamoada 0-3 chiqsin, yangisi birinchi. */
    public function test_forma_hisobi_shu_jamoa_nomidan_va_yangisi_birinchi(): void
    {
        $game = fn (string $result, string $score, string $date, string $opponent) => [
            'gameResult' => $result, 'score' => $score, 'gameDate' => $date, 'opponent' => ['displayName' => $opponent],
        ];
        $this->detail(['last_five_games' => [['team' => ['displayName' => 'Aston Villa'], 'events' => [
            $game('L', '3-0', '2026-11-28T15:00Z', 'Eskiroq'),
            $game('W', '2-1', '2026-12-19T15:00Z', 'Yangiroq'),
        ]]]]);

        $this->get($this->url())->assertOk()
            ->assertSeeInOrder(['Yangiroq — 2-1', 'Eskiroq — 0-3'])
            ->assertDontSee('3-0');
    }
}
