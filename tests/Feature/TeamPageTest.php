<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Faza 5 — jamoa sahifasi.
 *
 * Asosiy kafolat: sahifa TASHQI SO'ROV yubormaydi. Barcha ma'lumot o'z
 * bazamizdan (`matches` + `standings`), ularni cron to'ldiradi.
 */
class TeamPageTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Team $opponent;

    private League $league;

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

        $this->league = League::create([
            'sports_category_id' => $football->id,
            'name' => 'Premier League', 'slug' => 'premier-league',
            'current_season' => '2026-2027',
            'provider' => 'espn', 'provider_code' => 'soccer/eng.1',
            'is_active' => true, 'has_standings' => true,
        ]);

        $this->team = Team::create([
            'sports_category_id' => $football->id,
            'name' => 'Aston Villa', 'slug' => 'aston-villa',
        ]);

        $this->opponent = Team::create([
            'sports_category_id' => $football->id,
            'name' => 'Leeds United', 'slug' => 'leeds-united',
        ]);

        Cache::flush();
    }

    private function url(?Team $team = null): string
    {
        return '/en/team/'.($team ?? $this->team)->slug;
    }

    private function match(array $attributes = []): SportMatch
    {
        static $n = 0;
        $n++;

        return SportMatch::create(array_merge([
            'external_id' => "espn:{$n}",
            'league_id' => $this->league->id,
            'sports_category_id' => $this->league->sports_category_id,
            'home_team_id' => $this->team->id,
            'away_team_id' => $this->opponent->id,
            'kickoff_at' => now()->addDay(),
            'status' => 'scheduled',
        ], $attributes));
    }

    /* ──────────────────── asosiy ──────────────────── */

    public function test_sahifa_ochiladi(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertSee('Aston Villa')
            ->assertSee('SportsTeam', escape: false);
    }

    public function test_nomalum_slug_404(): void
    {
        $this->get('/en/team/yoq-bunday-jamoa')->assertNotFound();
    }

    /* ──────────────────── o'yinlar ──────────────────── */

    public function test_kelgusi_oyin_korinadi(): void
    {
        // IKKITA: bitta qatorda Laravel lazy-load himoyasi yoqilmaydi va
        // TeamController'da eager-load yo'qolsa test buni sezmasdi.
        $this->match(['kickoff_at' => now()->addDays(2)]);
        $this->match([
            'home_team_id' => $this->opponent->id, 'away_team_id' => $this->team->id,
            'kickoff_at' => now()->addDays(3),
        ]);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('Upcoming Matches')
            ->assertSee('Leeds United');
    }

    public function test_tugagan_oyin_natija_bilan_korinadi(): void
    {
        $this->match([
            'status' => 'finished',
            'kickoff_at' => now()->subDays(2),
            'home_score' => 3, 'away_score' => 1,
        ]);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('Recent Results')
            // Uy egasi nuqtai nazaridan: 3–1
            ->assertSee('3–1', escape: false);
    }

    /** Mehmon o'yinida hisob jamoa nuqtai nazaridan AG'DARILIB ko'rsatiladi. */
    public function test_mehmon_oyinida_hisob_agdariladi(): void
    {
        $this->match([
            'home_team_id' => $this->opponent->id,
            'away_team_id' => $this->team->id,
            'status' => 'finished',
            'kickoff_at' => now()->subDay(),
            'home_score' => 1, 'away_score' => 3,
        ]);

        // Jamoa 3 ta urdi, 1 ta yedi -> "3–1" ko'rinishi kerak
        $this->get($this->url())
            ->assertOk()
            ->assertSee('3–1', escape: false);
    }

    public function test_oyinsiz_jamoa_bosh_holat_korsatadi(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertSee('No upcoming matches scheduled.')
            ->assertSee('No results yet.');
    }

    /* ──────────────────── jadvaldagi o'rni ──────────────────── */

    private function standing(array $overrides = []): Standing
    {
        return Standing::create(array_merge([
            'league_id' => $this->league->id,
            'team_id' => $this->team->id,
            'season' => '2026-2027',
            'position' => 7,
            'played' => 16, 'won' => 8, 'drawn' => 4, 'lost' => 4,
            'goals_for' => 25, 'goals_against' => 18, 'goal_diff' => 7,
            'points' => 28,
            'form' => 'WWDLW',
        ], $overrides));
    }

    public function test_jadval_bloki_korinadi(): void
    {
        $this->standing();

        $this->get($this->url())
            ->assertOk()
            ->assertSee('League Position')
            ->assertSee('28')   // ochko
            ->assertSee('Premier League');
    }

    public function test_forma_nuqtalari_korinadi(): void
    {
        $this->standing(['form' => 'WWDLW']);

        $response = $this->get($this->url())->assertOk();

        // form_array accessor "WWDLW" ni harflarga ajratadi
        $response->assertSee('Form');
    }

    public function test_jadvalsiz_jamoa_blok_chizmaydi(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('League Position');
    }

    /**
     * Nofaol yoki jadvalsiz ligaga havola standings.show'da 404 beradi,
     * shuning uchun havola umuman chiqmasligi kerak.
     */
    public function test_nofaol_ligaga_havola_chiqmaydi(): void
    {
        $this->league->update(['is_active' => false]);
        $this->standing();

        $this->get($this->url())
            ->assertOk()
            ->assertDontSee('/en/standings/premier-league', escape: false);
    }

    /* ──────────────────── keshlash va so'rovlar ──────────────────── */

    /** O'chirilgan sport ro'yxati 404 — jamoa sahifasi unga olib bormasin. */
    public function test_nofaol_sportga_havola_chiqmaydi(): void
    {
        $this->get($this->url())->assertOk()->assertSee('/en/matches/football', false);

        SportsCategory::where('slug', 'football')->update(['is_active' => false]);

        $this->get($this->url())->assertOk()->assertDontSee('/en/matches/football', false);
    }

    /** Sahifa tashqi so'rov yubormasligi SHART — ma'lumot bazadan. */
    public function test_tashqi_sorov_yubormaydi(): void
    {
        $this->match();
        $this->standing();

        Http::fake();

        $this->get($this->url())->assertOk();

        Http::assertNothingSent();
    }

    /**
     * Bo'sh natija ham cache'lanishi kerak — aks holda o'yini yo'q jamoada
     * har bir tashrifda so'rov qayta ketardi (AdService'dagi xato).
     */
    public function test_bosh_natija_ham_keshlanadi(): void
    {
        $this->get($this->url())->assertOk();

        $this->assertTrue(
            Cache::has("team.{$this->team->slug}"),
            'bo\'sh natija cache\'lanmadi',
        );
    }

    /* ──────────────────── sitemap ──────────────────── */

    public function test_sitemap_oyini_bor_jamoani_kiritadi(): void
    {
        $this->match();

        $this->get('/sitemap-teams.xml')
            ->assertOk()
            ->assertSee('aston-villa', escape: false);
    }

    /**
     * Backfill natijasida nomi bir marta uchragan "yetim" jamoalar ham bo'ladi —
     * ularning sahifasi bo'sh, sitemap'ga tushmasligi kerak.
     */
    public function test_sitemap_oyinsiz_jamoani_kiritmaydi(): void
    {
        Team::create(['name' => 'Yetim Jamoa', 'slug' => 'yetim-jamoa']);

        $this->get('/sitemap-teams.xml')
            ->assertOk()
            ->assertDontSee('yetim-jamoa', escape: false);
    }

    public function test_sitemap_index_teams_ni_royxatlaydi(): void
    {
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('sitemap-teams.xml', escape: false);
    }

    /* ──────────────────── ichki havolalar ──────────────────── */

    /**
     * Match sahifasidan jamoa sahifasiga havola BO'LISHI SHART — aks holda
     * jamoa sahifalari yetim bo'lib qoladi va qidiruv tizimlari ularni
     * sitemap'dan tashqari hech qaerdan topmaydi.
     */
    public function test_match_sahifasida_jamoa_havolasi_bor(): void
    {
        $match = $this->match();

        $this->get("/en/match/{$match->slug}")
            ->assertOk()
            ->assertSee('/en/team/aston-villa', escape: false)
            ->assertSee('/en/team/leeds-united', escape: false);
    }

    /**
     * O'yin saqlanganda jamoa sahifasi keshi tozalanishi kerak, aks holda
     * yangi o'yin 10 daqiqagacha ko'rinmasdi.
     *
     * DIQQAT: bu kalit SLUG bo'yicha ("team.aston-villa"), locale bo'yicha
     * emas — shuning uchun observer'dagi wildcard kengaytirish ishlamaydi
     * va aniq slug'lar hisoblanadi.
     */
    public function test_oyin_saqlanganda_jamoa_keshi_tozalanadi(): void
    {
        Cache::put("team.{$this->team->slug}", 'eski', 600);
        Cache::put('sitemap.teams', 'eski', 600);

        $this->match();

        $this->assertNull(Cache::get("team.{$this->team->slug}"), 'jamoa keshi tozalanmadi');
        $this->assertNull(Cache::get('sitemap.teams'), 'sitemap keshi tozalanmadi');
    }

    /** Jamoalar hali noma'lum bo'lsa havola emas, oddiy "TBD". */
    public function test_fk_bosh_bolsa_havola_qoyilmaydi(): void
    {
        $match = $this->match([
            'home_team_id' => null,
            'away_team_id' => null,
        ]);

        $this->get("/en/match/{$match->slug}")
            ->assertOk()
            ->assertSee('TBD vs TBD')
            ->assertDontSee('/en/team/', escape: false);
    }
}
