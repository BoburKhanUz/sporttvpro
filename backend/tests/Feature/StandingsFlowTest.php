<?php

namespace Tests\Feature;

use App\Console\Commands\SyncStandingsCommand;
use App\Models\League;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\LeaguesSeeder;
use Database\Seeders\SportsCategoriesSeeder;
use Database\Seeders\SportsCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Uchidan-uchiga (end-to-end) tekshiruv: seeder → standings:sync → ommaviy sahifa.
 *
 * Bu yerda alohida sinflar emas, ZANJIR sinaladi. Parallel yozilgan
 * bo'laklar (seeder, buyruq, controller, view, marshrut) bir-biriga
 * haqiqatan ulanganmi — shuni tasdiqlaydi.
 *
 * Tarmoqqa chiqilmaydi: ESPN javobi tests/Fixtures/espn/standings-eng1.json
 * dan olinadi va Http::preventStrayRequests() bilan boshqa har qanday
 * tashqi so'rov XATO sifatida qayd etiladi.
 */
class StandingsFlowTest extends TestCase
{
    use RefreshDatabase;

    /** ESPN javobining jonli nusxasi (2026-12-21 da olingan). */
    private function espnFixture(): array
    {
        $path = base_path('tests/Fixtures/espn/standings-eng1.json');

        $this->assertFileExists($path, 'ESPN fixture fayli yo\'q — test ma\'nosiz.');

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Sahifalar uchun minimal ma'lumot: tillar + sport turlari + ligalar. */
    private function seedCatalog(): void
    {
        $this->seed(LanguageSeeder::class);
        $this->seed(SportsCategorySeeder::class);
        $this->seed(SportsCategoriesSeeder::class);
        $this->seed(LeaguesSeeder::class);
    }

    /**
     * ESPN javobini soxtalashtiradi. Bir test ichida BIR MARTA chaqiriladi —
     * Http::fake() qayta chaqirilsa yozib olingan so'rovlar ro'yxati tozalanadi.
     *
     * DIQQAT: host config('sports_data.providers.espn.core_url') dan keladi
     * (site.web.api.espn.com, site.api.espn.com EMAS). Pattern mos kelmasa
     * provider 'computed' zaxirasiga tushib BO'SH jadval qaytaradi — shuning
     * uchun preventStrayRequests() yoqilgan va quyida qator soni tekshiriladi.
     */
    private function fakeEspn(): void
    {
        // Retry/backoff haqiqiy sleep qilmasin (xato holatda test ~70s osilardi)
        Sleep::fake();

        Http::preventStrayRequests();
        Http::fake([
            '*espn.com/*/soccer/eng.1/standings*' => Http::response($this->espnFixture()),
        ]);
    }

    /**
     * Premier League jadvalini fixture'dan tortadi.
     *
     * @return League sinxronlangan liga
     */
    private function syncPremierLeague(): League
    {
        $this->artisan('standings:sync', ['--league' => 'premier-league'])
            ->assertExitCode(0);

        $league = League::where('slug', 'premier-league')->firstOrFail();

        // Buyruq "skipped" bo'lib ham 0 bilan chiqadi — jim o'tib ketmasligi
        // uchun qatorlar haqiqatan yozilganini shu yerda tekshiramiz.
        $this->assertSame(
            20,
            Standing::where('league_id', $league->id)->where('season', '2026-2027')->count(),
            'standings:sync qator yozmadi (ehtimol provider zaxiraga tushdi).',
        );

        return $league;
    }

    /* ───────────────────────────── a) seeder ───────────────────────────── */

    public function test_leagues_seeder_fills_the_leagues_table(): void
    {
        $this->seed(SportsCategorySeeder::class);
        $this->seed(SportsCategoriesSeeder::class);
        $this->seed(LeaguesSeeder::class);

        $this->assertGreaterThanOrEqual(15, League::count());

        $epl = League::where('slug', 'premier-league')->first();

        $this->assertNotNull($epl, 'premier-league ligasi seed qilinmadi.');
        $this->assertSame('espn', $epl->provider);
        $this->assertSame('soccer/eng.1', $epl->provider_code);
        $this->assertTrue((bool) $epl->is_active);
        $this->assertTrue((bool) $epl->has_standings);

        // Takroriy seed DUBLIKAT yaratmasligi kerak (external_id UNIQUE)
        $before = League::count();
        $this->seed(LeaguesSeeder::class);
        $this->assertSame($before, League::count());
    }

    /* ─────────────────────── b) fixture bilan sync ─────────────────────── */

    public function test_sync_writes_twenty_rows_from_the_espn_fixture(): void
    {
        $this->seedCatalog();
        $this->fakeEspn();

        $league = $this->syncPremierLeague();

        // Ma'lumot HAQIQATAN tashqi javobdan keldi (zaxiradan emas)
        Http::assertSent(fn ($request) => str_contains($request->url(), 'soccer/eng.1/standings'));

        $rows = Standing::where('league_id', $league->id)
            ->where('season', '2026-2027')
            ->orderBy('position')
            ->get();

        $this->assertCount(20, $rows, 'EPL jadvalida 20 qator bo\'lishi kerak.');

        // Jamoalar yaratildimi va qatorga bog'landimi
        $this->assertSame(20, $rows->pluck('team_id')->unique()->count());
        $this->assertGreaterThanOrEqual(20, Team::count());

        // Pozitsiyalar 1..20, uzilishsiz
        $this->assertSame(range(1, 20), $rows->pluck('position')->map(fn ($p) => (int) $p)->all());

        // Ochkolar kamaymaydigan tartibda EMAS, kamaymaydigan POZITSIYA bo'yicha
        // tushib boradi — jadval saralangan holda saqlanganini tasdiqlaydi.
        $points = $rows->pluck('points')->map(fn ($p) => (int) $p)->all();
        $sorted = $points;
        rsort($sorted);
        $this->assertSame($sorted, $points, 'Ochkolar pozitsiya bo\'yicha kamayib bormayapti.');

        // Birinchi o'rin — fixture'dagi haqiqiy qiymat bilan solishtiramiz
        $top = $rows->first();
        $this->assertSame(
            $top->won * 3 + $top->drawn,
            (int) $top->points,
            'Ochko = 3×G + D qoidasiga mos kelmadi (futbol).',
        );
        $this->assertSame(
            (int) $top->goals_for - (int) $top->goals_against,
            (int) $top->goal_diff,
        );
        $this->assertSame((int) $top->played, (int) $top->won + (int) $top->drawn + (int) $top->lost);

        // Guruhsiz liga — 'group' bo'sh satr (NULL emas, Postgres uchun muhim)
        $this->assertSame([''], $rows->pluck('group')->unique()->values()->all());

        // Qayta ishga tushirish dublikat yasamasligi kerak
        $this->syncPremierLeague();
        $this->assertSame(20, Standing::where('league_id', $league->id)->count());
    }

    /* ──────────────────────── c) ro'yxat sahifasi ──────────────────────── */

    public function test_standings_index_page_renders(): void
    {
        $this->seedCatalog();

        $response = $this->get('/en/standings');

        $response->assertOk();
        $response->assertSee('Premier League', false);
        // Jadval sahifasiga havola
        $response->assertSee('/en/standings/premier-league', false);
    }

    /* ───────────────────── d) bitta liganing sahifasi ───────────────────── */

    public function test_league_page_renders_the_table_with_team_names(): void
    {
        $this->seedCatalog();
        $this->fakeEspn();
        $league = $this->syncPremierLeague();

        $first = Standing::where('league_id', $league->id)
            ->orderBy('position')
            ->with('team')
            ->firstOrFail();

        $teamName = $first->team->display_name ?: $first->team->name;

        $response = $this->get('/en/standings/premier-league');

        $response->assertOk();
        $response->assertSee('Premier League', false);
        // HTML'da haqiqiy jadval bo'lishi kerak, bo'sh holat emas
        $response->assertSee('<table', false);
        $response->assertSee(e($teamName), false);
        $response->assertDontSee('No standings data yet');
    }

    public function test_league_page_shows_all_twenty_rows(): void
    {
        $this->seedCatalog();
        $this->fakeEspn();
        $league = $this->syncPremierLeague();

        $names = Standing::where('league_id', $league->id)
            ->with('team')
            ->get()
            ->map(fn (Standing $s) => $s->team?->display_name ?: $s->team?->name)
            ->filter()
            ->all();

        $this->assertCount(20, $names);

        $html = $this->get('/en/standings/premier-league')->assertOk()->getContent();

        foreach ($names as $name) {
            $this->assertStringContainsString(e($name), $html, "Jamoa jadvalda yo'q: {$name}");
        }
    }

    /* ──────────────────────────── e) 404 holatlar ───────────────────────── */

    public function test_unknown_league_slug_returns_404(): void
    {
        $this->seedCatalog();

        $this->get('/en/standings/shunday-liga-yoq')->assertNotFound();
    }

    public function test_inactive_league_returns_404(): void
    {
        $this->seedCatalog();

        League::where('slug', 'premier-league')->update(['is_active' => false]);

        $this->get('/en/standings/premier-league')->assertNotFound();
    }

    public function test_league_without_standings_returns_404(): void
    {
        $this->seedCatalog();

        League::where('slug', 'premier-league')->update(['has_standings' => false]);

        $this->get('/en/standings/premier-league')->assertNotFound();
    }

    /* ─────────────────── cache kaliti: buyruq ↔ controller ──────────────── */

    public function test_sync_invalidates_the_cache_key_the_controller_reads(): void
    {
        $this->seedCatalog();
        $this->fakeEspn();
        $league = $this->syncPremierLeague();

        // Sahifa ochilganda cache to'ldiriladi
        $this->get('/en/standings/premier-league')->assertOk();

        $key = SyncStandingsCommand::cacheKey($league->slug, '2026-2027');

        $this->assertTrue(
            Cache::has($key),
            "Controller kutilgan cache kalitiga yozmadi: {$key}",
        );

        // Qayta sync aynan SHU kalitni tozalashi kerak
        $this->syncPremierLeague();

        $this->assertFalse(
            Cache::has($key),
            "standings:sync controller ishlatadigan kalitni tozalamadi: {$key}",
        );
    }

    /* ──────────────────────────── sitemap ──────────────────────────────── */

    public function test_standings_sitemap_lists_league_urls(): void
    {
        $this->seedCatalog();

        $response = $this->get('/sitemap-standings.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml');
        $response->assertSee('/en/standings/premier-league', false);
    }

    /**
     * Seeder'dagi aliaslar jonli bazada UCHRAGAN nomlarni qoplashi kerak.
     *
     * Bu nomlar TheSportsDB davridan qolgan va jonli bazada aynan shu
     * ko'rinishda topilgan.
     */
    public function test_seeder_eski_nomlarni_qoplaydi(): void
    {
        $this->seed(LeaguesSeeder::class);

        $legacyNames = [
            'English Premier League' => 'premier-league',
            'Spanish La Liga' => 'la-liga',
            'German Bundesliga' => 'bundesliga',
            'Italian Serie A' => 'serie-a',
            'French Ligue 1' => 'ligue-1',
            // Bu ikkisi alias talab qilmaydi — nomlari aynan mos keladi,
            // lekin ligalar jadvalida BO'LISHI shart.
            'UEFA Champions League' => 'uefa-champions-league',
            'UEFA Europa League' => 'uefa-europa-league',
        ];

        foreach ($legacyNames as $legacy => $expectedSlug) {
            $league = League::where('slug', $expectedSlug)->first();

            $this->assertNotNull($league, "Liga yo'q: {$expectedSlug}");

            $matches = $league->name === $legacy
                || in_array($legacy, (array) $league->aliases, true);

            $this->assertTrue($matches, "«{$legacy}» → {$expectedSlug} ga bog'lanmaydi.");
        }
    }

    /** NBA, NFL va MLB da ochko yo'q — ustunda hammada 0 turardi. */
    public function test_ochkosiz_ligada_galaba_foizi_chiqadi(): void
    {
        // Sport ID'lari siljigan baza (Postgres'da odatiy hol): kod ID'ga tayanmasin
        SportsCategory::factory()->create(['id' => 500])->delete();
        $this->seedCatalog();

        $row = function (string $slug, string $team, int $won, int $drawn, int $lost, int $points = 0): Team {
            $league = League::where('slug', $slug)->firstOrFail();
            $team = Team::factory()->create(['name' => $team, 'sports_category_id' => $league->sports_category_id]);
            Standing::create([
                'league_id' => $league->id, 'team_id' => $team->id, 'season' => $league->current_season ?? '2026-2027',
                'group' => '', 'position' => $won, 'played' => $won + $drawn + $lost,
                'won' => $won, 'drawn' => $drawn, 'lost' => $lost, 'points' => $points,
            ]);

            return $team;
        };

        $row('nba', 'Bucks', 5, 0, 27);
        $row('mlb', 'Yankees', 93, 0, 68);
        $steelers = $row('nfl', 'Steelers', 8, 1, 5);
        $row('nfl', 'Yangi', 0, 0, 0);

        // Vidjet birinchi jadvalli ligani oladi — bu yerda NBA
        $this->get('/uz')->assertOk()->assertSee('15.6%');
        $this->get('/uz/standings/nba')->assertOk()->assertSee('15.6%')->assertSee("G'alaba foizi")->assertDontSee('Ochko');
        $this->get('/uz/standings/mlb')->assertOk()->assertSee('57.8%');
        // Durang yarim g'alaba: (8 + 0.5) / 14; o'yinsiz jamoada nolga bo'linmaydi
        $this->get('/uz/standings/nfl')->assertOk()->assertSee('60.7%')->assertSee('0.0%');
        $this->get(route('team.show', ['locale' => 'uz', 'team' => $steelers->slug]))->assertOk()->assertSee("G'alaba foizi: 60.7%");

        // Xokkey va futbolda haqiqiy ochko bor
        foreach (['nhl', 'premier-league'] as $slug) {
            $row($slug, "Jamoa {$slug}", 28, 0, 9, 59);
            $this->get("/uz/standings/{$slug}")->assertOk()->assertSee('Ochko')->assertSee('>59<', false)->assertDontSee("G'alaba foizi");
        }
    }

    /** NHL da qo'shimcha vaqtdagi mag'lubiyat yo'qolib, o'yinlar soni chiqmasdi. */
    public function test_nhl_qoshimcha_vaqt_maglubiyati_alohida_chiqadi(): void
    {
        $this->seedCatalog();
        Http::preventStrayRequests();
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/espn/standings-nhl.json')), true, 512, JSON_THROW_ON_ERROR);
        Http::fake(['*espn.com/*/hockey/nhl/standings*' => Http::response($fixture)]);

        $this->artisan('standings:sync', ['--league' => 'nhl'])->assertExitCode(0);

        $rows = Standing::with('team:id,name,slug')->get();
        $this->assertCount(6, $rows);
        foreach ($rows as $row) {
            $this->assertSame($row->played, $row->won + $row->lost + $row->ot_lost, $row->team->name);
        }

        $carolina = $rows->firstWhere('team.name', 'Carolina Hurricanes');
        $this->assertSame([28, 6, 3], [$carolina->won, $carolina->lost, $carolina->ot_lost]);

        // Qayta sinxron mavjud qatorni ham yangilaydi (migratsiyadan keyin u 0)
        Standing::query()->update(['ot_lost' => 0]);
        $this->artisan('standings:sync', ['--league' => 'nhl'])->assertExitCode(0);
        $this->assertSame(3, $carolina->fresh()->ot_lost);

        $title = "Qo'shimcha vaqtda mag'lubiyat";
        $this->get('/uz/standings/nhl')->assertOk()->assertSee($title)->assertDontSee('title="Durang"', false);
        $this->get(route('team.show', ['locale' => 'uz', 'team' => $carolina->team->slug]))->assertOk()->assertSee($title);

        // Boshqa sportda durang ustuni qoladi
        $nfl = League::where('slug', 'nfl')->firstOrFail();
        $carolina->replicate()->fill(['league_id' => $nfl->id])->save();
        $this->get('/uz/standings/nfl')->assertOk()->assertSee('title="Durang"', false)->assertDontSee($title);
    }

    /** Beysbolda qo'shimcha inning mag'lubiyati `losses` ichida — ikki marta sanalmasin. */
    public function test_beysbolda_qoshimcha_inning_ikki_marta_sanalmaydi(): void
    {
        $this->seedCatalog();
        Http::preventStrayRequests();
        $stat = fn (string $name, string $value) => ['name' => $name, 'displayValue' => $value];
        Http::fake(['*espn.com/*/baseball/mlb/standings*' => Http::response(['children' => [['name' => 'AL', 'standings' => ['entries' => [[
            'team' => ['id' => '10', 'displayName' => 'New York Yankees'],
            'stats' => [$stat('wins', '93'), $stat('losses', '68'), $stat('gamesPlayed', '161'), $stat('OTLosses', '11')],
        ]]]]]])]);

        $this->artisan('standings:sync', ['--league' => 'mlb'])->assertExitCode(0);

        $this->assertSame([68, 0], [Standing::firstOrFail()->lost, Standing::firstOrFail()->ot_lost]);
    }
}
