<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\LeaguesSeeder;
use Database\Seeders\SportsCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** "Natijalar" sahifasi: tugagan o'yinlar kunma-kun. */
class MatchResultsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['ip-api.com/*' => Http::response([])]);
        $this->travelTo('2026-12-27 09:00:00');
        $this->seed([LanguageSeeder::class, SportsCategorySeeder::class, LeaguesSeeder::class]);
    }

    private function match(string $home, string $away, string $at, array $attributes = [], string $league = 'premier-league'): SportMatch
    {
        $league = League::where('slug', $league)->firstOrFail();

        return SportMatch::create($attributes + [
            'league_id' => $league->id, 'sports_category_id' => $league->sports_category_id,
            'home_team_id' => Team::firstOrCreate(['name' => $home])->id,
            'away_team_id' => Team::firstOrCreate(['name' => $away])->id,
            'kickoff_at' => $at, 'status' => 'finished', 'home_score' => 2, 'away_score' => 1,
        ]);
    }

    public function test_sukutda_natija_bor_oxirgi_kun_ochiladi(): void
    {
        $this->match('Arsenal', 'Chelsea', '2026-12-26 00:00:00');
        $this->match('Fulham', 'Everton', '2026-12-26 23:59:59', ['home_score' => null, 'away_score' => null]);
        $this->match('Leeds United', 'Hull City', '2026-12-20 15:00:00');
        $this->match('Brentford', 'Sunderland', '2026-12-27 15:00:00', ['status' => 'scheduled']);

        $this->get('/uz/results')->assertOk()
            ->assertSee('Natijalar')->assertSee('Shanba, 26 Dekabr 2026')
            ->assertSee('Arsenal')->assertSee('2-1')
            ->assertSee('Fulham')->assertSee('—')
            ->assertDontSee('Leeds United')->assertDontSee('Brentford');
    }

    public function test_kun_tugmalari_bosh_kunlarni_sakraydi(): void
    {
        $this->match('Arsenal', 'Chelsea', '2026-12-26 15:00:00');
        $this->match('Leeds United', 'Hull City', '2026-12-20 15:00:00');
        $this->match('Fulham', 'Everton', '2026-12-10 15:00:00');
        $this->match('Brentford', 'Sunderland', '2026-12-05 15:00:00');
        $this->match('Liverpool', 'Burnley', '2026-12-27 01:00:00');

        $this->get('/uz/results?date=2026-12-20')->assertOk()
            ->assertSee('Leeds United')->assertDontSee('Arsenal')->assertDontSee('Fulham')
            ->assertSee('/uz/results?date=2026-12-10', false)->assertSee('/uz/results?date=2026-12-26', false);

        $this->get('/uz/results?date=2026-12-15')->assertOk()->assertSee("Bu kunda tugagan o'yin yo'q.");
    }

    public function test_sport_filtri(): void
    {
        $this->match('Arsenal', 'Chelsea', '2026-12-26 15:00:00');
        $nba = $this->match('Miami Heat', 'Boston Celtics', '2026-12-25 15:00:00', league: 'nba');
        $sport = $nba->sport->slug;

        $this->get("/uz/results/{$sport}")->assertOk()
            ->assertSee('Miami Heat')->assertDontSee('Arsenal')
            ->assertDontSee('date=2026-12-26', false);
        $this->get('/uz/results/yoq-sport')->assertNotFound();
    }

    public function test_buzuq_sana_va_bosh_baza_sahifani_yiqitmaydi(): void
    {
        $this->get('/uz/results')->assertOk()->assertSee("Bu kunda tugagan o'yin yo'q.");

        $this->match('Arsenal', 'Chelsea', '2026-12-26 15:00:00');
        foreach (['date=abc', 'date=2026-13-45', 'date[]=1', 'date='] as $query) {
            $this->get('/uz/results?'.$query)->assertOk()->assertSee('Arsenal');
        }
    }

    public function test_oyinlar_sahifasidan_natijalarga_havola_bor(): void
    {
        $this->get('/uz/matches')->assertOk()->assertSee('href="'.url('/uz/results').'"', false);
        $this->get('/sitemap-pages.xml')->assertOk()->assertSee('/uz/results', false);
    }

    /** O'yin qatorlarida logo to'g'ridan-to'g'ri `matches` dan olinadi — qora fonda ko'rinmasdi. */
    public function test_qora_logo_oyin_qatorida_ham_yorug_variantda(): void
    {
        $logo = 'https://a.espncdn.com/i/teamlogos/soccer/500/367.png';
        $this->match('Tottenham Hotspur', 'Chelsea', '2026-12-26 15:00:00', ['home_team_logo' => $logo, 'away_team_logo' => $logo]);

        $html = $this->get('/uz/results')->assertOk()->assertDontSee($logo, false)->getContent();
        $this->assertSame(2, substr_count($html, 'soccer/500-dark/367.png'));
    }

    /** Arabchada qator o'girilib, hisob o'girilmasdi: 2-1 mehmon yutgandek o'qilardi. */
    public function test_arabchada_hisob_jamoalar_tomoniga_mos(): void
    {
        $match = $this->match('Arsenal', 'Chelsea', '2026-12-26 15:00:00');

        $live = $this->match('Liverpool', 'Fulham', '2026-12-27 08:30:00', ['status' => 'live']);

        foreach (['/ar/results' => $match, "/ar/match/{$match->slug}" => $match, '/ar/matches' => $live] as $url => $shown) {
            $page = new \DOMDocument;
            @$page->loadHTML('<?xml encoding="utf-8">'.$this->get($url)->assertOk()->getContent());
            $row = sprintf('//*[@dir="ltr"][contains(., "%s")][contains(., "2-1")][contains(., "%s")]', $shown->homeTeam->name, $shown->awayTeam->name);
            $this->assertSame(1, (new \DOMXPath($page))->query($row)->length, $url);
        }
    }
}
