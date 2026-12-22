<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bosh sahifadagi "Top 5" turnir jadvali vidjeti.
 *
 * Tekshiriladi: vidjet bo'lmasligi kerak bo'lganda chiqmasligi, bor bo'lganda
 * jamoa nomlari bilan chiqishi, 5 qatordan oshmasligi va cache (shu jumladan
 * BO'SH natija cache'i) haqiqatan ishlashi.
 */
class HomeStandingsWidgetTest extends TestCase
{
    use RefreshDatabase;

    /** Vidjet blokining HTML dagi belgisi — home.blade.php dagi section atributi. */
    private const WIDGET_MARKER = 'data-widget="home-standings"';

    /** Controller'dagi cache kaliti (tilga bog'liq emas). */
    private const CACHE_KEY = 'home.standings';

    protected function setUp(): void
    {
        parent::setUp();

        // SetLocale middleware tillarni bazadan o'qiydi.
        $this->seed(LanguageSeeder::class);
    }

    /**
     * Jadvali to'ldirilgan liga yaratadi. Jamoa nomlari oldindan ma'lum:
     * "Widget Team 01" ... — HTML da qidirish uchun.
     *
     * @return array{0: League, 1: list<string>} liga va pozitsiya tartibidagi nomlar
     */
    private function makeLeagueWithStandings(int $rowCount = 7, int $sortOrder = 0, string $group = ''): array
    {
        // Sport kategoriyasini LeagueFactory o'zi yaratadi (->football() emas:
        // u qat'iy 'football' slug'ini beradi, ikkinchi liga UNIQUE'ga urilardi).
        $league = League::factory()->create([
            'name' => 'Widget League '.$sortOrder,
            'sort_order' => $sortOrder,
            'current_season' => '2026-2027',
        ]);

        $names = [];

        for ($position = 1; $position <= $rowCount; $position++) {
            // sort_order nomga kiritiladi — bir nechta liga yaratilganda
            // teams.slug UNIQUE'ga urilmasligi uchun.
            $name = sprintf('Widget Team L%d N%02d', $sortOrder, $position);
            $names[] = $name;

            $team = Team::factory()->named($name)->create();

            Standing::create([
                'league_id' => $league->id,
                'team_id' => $team->id,
                'season' => '2026-2027',
                'group' => $group,
                'position' => $position,
                'played' => 10,
                'won' => $rowCount - $position,
                'drawn' => 0,
                'lost' => $position - 1,
                'goals_for' => 20,
                'goals_against' => 10,
                'goal_diff' => 10,
                'points' => ($rowCount - $position) * 3,
                'form' => null,
                'note' => null,
                'source' => 'test',
            ]);
        }

        return [$league, $names];
    }

    /**
     * So'rov davomida `standings` jadvaliga ketgan so'rovlar soni.
     *
     * assertDatabaseCount/assertNumQueries emas, aynan SQL matni sanaladi —
     * cache ishlayotganini faqat shu isbotlaydi.
     *
     * @param  list<string>  $log  DB::listen to'plagan SQL ro'yxati (havola orqali)
     */
    private function standingsQueryCount(array $log): int
    {
        return count(array_filter(
            $log,
            fn (string $sql): bool => str_contains($sql, 'standings'),
        ));
    }

    /* ───────────────── jadval yo'q — vidjet ham yo'q ───────────────── */

    public function test_home_page_renders_without_the_widget_when_there_are_no_standings(): void
    {
        $response = $this->get('/en');

        $response->assertOk();
        $response->assertDontSee(self::WIDGET_MARKER, false);
    }

    public function test_league_with_has_standings_but_no_rows_is_skipped(): void
    {
        // has_standings = true, lekin birorta qator yo'q — "sarlavha bor,
        // jadval yo'q" holatiga tushmasligi kerak.
        League::factory()->create(['name' => 'Empty League', 'sort_order' => 0]);

        $response = $this->get('/en');

        $response->assertOk();
        $response->assertDontSee(self::WIDGET_MARKER, false);
        $response->assertDontSee('Empty League', false);
    }

    /* ───────────────── jadval bor — vidjet ko'rinadi ───────────────── */

    public function test_widget_shows_at_most_five_rows_with_team_names(): void
    {
        [$league, $names] = $this->makeLeagueWithStandings(7);

        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringContainsString(self::WIDGET_MARKER, $html, 'Vidjet bloki HTML da yo\'q.');
        $this->assertStringContainsString('<table', $html, 'Jadval render qilinmadi.');

        // Liga nomi va to'liq jadvalga havola
        $this->assertStringContainsString(e($league->name), $html);
        $this->assertStringContainsString('/en/standings/'.$league->slug, $html);
        $this->assertStringContainsString('/en/standings"', $html, '"View All" havolasi yo\'q.');

        // Birinchi 5 jamoa bor
        foreach (array_slice($names, 0, 5) as $name) {
            $this->assertStringContainsString(e($name), $html, "Jamoa vidjetda yo'q: {$name}");
        }

        // 6- va 7- jamoa BO'LMASLIGI kerak — bu "maksimum 5 qator" sharti
        foreach (array_slice($names, 5) as $name) {
            $this->assertStringNotContainsString(e($name), $html, "Vidjetda ortiqcha qator: {$name}");
        }
    }

    public function test_widget_uses_the_league_with_the_lowest_sort_order(): void
    {
        // Ikkala liganing ham jadvali to'liq — sort_order hal qiladi.
        [$second] = $this->makeLeagueWithStandings(5, 7);
        [$first] = $this->makeLeagueWithStandings(5, 1);

        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringContainsString('/en/standings/'.$first->slug, $html);
        $this->assertStringNotContainsString('/en/standings/'.$second->slug, $html);
    }

    /* ──────────────────────────── cache ───────────────────────────── */

    public function test_second_request_does_not_touch_the_standings_table(): void
    {
        $this->makeLeagueWithStandings(7);

        $log = [];
        DB::listen(function ($query) use (&$log): void {
            $log[] = $query->sql;
        });

        $this->get('/en')->assertOk();
        $firstPass = $this->standingsQueryCount($log);

        $log = [];
        $this->get('/en')->assertOk()->assertSee(self::WIDGET_MARKER, false);
        $secondPass = $this->standingsQueryCount($log);

        $this->assertGreaterThan(0, $firstPass, 'Birinchi so\'rov jadvalni umuman o\'qimadi.');
        $this->assertSame(0, $secondPass, 'Ikkinchi so\'rov cache\'ni chetlab o\'tdi.');
    }

    public function test_empty_result_is_cached_too(): void
    {
        // Hech qanday liga/jadval yo'q — Cache::remember bu holatda callback'ni
        // HAR SAFAR qayta ishga tushirardi. Sentinel naqshi shuni to'xtatadi.
        $log = [];
        DB::listen(function ($query) use (&$log): void {
            $log[] = $query->sql;
        });

        $this->get('/en')->assertOk();

        $this->assertGreaterThan(0, $this->standingsQueryCount($log), 'Birinchi so\'rov jadvalni tekshirmadi.');
        $this->assertTrue(Cache::has(self::CACHE_KEY), 'Bo\'sh natija cache\'ga yozilmadi.');

        $log = [];
        $this->get('/en')->assertOk()->assertDontSee(self::WIDGET_MARKER, false);

        $this->assertSame(0, $this->standingsQueryCount($log), 'Bo\'sh natija cache\'dan o\'qilmadi.');
    }
}
