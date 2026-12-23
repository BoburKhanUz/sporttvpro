<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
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

    /**
     * Controller'dagi cache kaliti (tilga bog'liq emas).
     *
     * Satr QO'LDA yozilmaydi — konstantadan olinadi. Ilgari bu yerda
     * `'home.standings'` literal turardi, ya'ni controller kalitni
     * o'zgartirsa test baribir yashil qolar va bekor qilish (invalidation)
     * sinovlari hech narsani tekshirmay qo'yardi.
     */
    private const CACHE_KEY = HomeController::CACHE_KEY_STANDINGS;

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

    /* ─────────────── cache BEKOR QILINISHI (invalidation) ─────────────── */

    /**
     * JONLI SINOVDA TOPILGAN XATO.
     *
     * `home.standings` kaliti HECH QAYERDA tozalanmasdi. Eng og'rituvchi
     * ssenariy aynan shu: bo'sh baza → birinchi `standings:sync` → bosh
     * sahifada vidjet 5 daqiqa davomida UMUMAN chiqmaydi, chunki kesh undan
     * oldingi "liga topilmadi" javobini ushlab turadi. Deploydan keyin
     * administrator "jadval ishlamadi" deb o'ylaydi.
     */
    public function test_yangi_jadval_qoshilganda_vidjet_darhol_chiqadi(): void
    {
        // 1) Bo'sh holat cache'ga tushadi.
        $this->get('/en')->assertOk()->assertDontSee(self::WIDGET_MARKER, false);
        $this->assertTrue(Cache::has(self::CACHE_KEY));

        // 2) Jadval paydo bo'ldi (Standing::create → observer ishlashi shart).
        [$league, $names] = $this->makeLeagueWithStandings(5);

        // 3) Vidjet DARHOL ko'rinishi kerak — kesh kutmasdan.
        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringContainsString(
            self::WIDGET_MARKER,
            $html,
            'Jadval qo\'shilgandan keyin ham vidjet chiqmadi — home.standings keshi bekor qilinmayapti.'
        );
        $this->assertStringContainsString(e($names[0]), $html);
        $this->assertStringContainsString('/en/standings/'.$league->slug, $html);
    }

    /** Ochko o'zgarsa vidjetdagi raqam ham o'zgarishi kerak. */
    public function test_ochko_ozgarsa_vidjet_yangilanadi(): void
    {
        [$league] = $this->makeLeagueWithStandings(5);

        $this->get('/en')->assertOk();

        $top = Standing::where('league_id', $league->id)->orderBy('position')->firstOrFail();
        $top->update(['points' => 999]);

        $this->assertStringContainsString(
            '999',
            $this->get('/en')->assertOk()->getContent(),
            'Ochko yangilandi, lekin vidjet eski qiymatni ko\'rsatyapti.'
        );
    }

    /** Liga o'chirilsa (is_active=false) vidjet ham yo'qolishi kerak. */
    public function test_liga_ochirilsa_vidjet_yoqoladi(): void
    {
        [$league] = $this->makeLeagueWithStandings(5);

        $this->get('/en')->assertOk()->assertSee(self::WIDGET_MARKER, false);

        $league->update(['is_active' => false]);

        $this->get('/en')->assertOk()->assertDontSee(
            self::WIDGET_MARKER,
            false,
        );
    }

    /**
     * `standings:sync` va `standings:compute` `upsert()` ishlatadi, upsert esa
     * model hodisasini UMUMAN otmaydi — ya'ni observer ishga tushmaydi va
     * buyruqlar keshni O'ZLARI tozalashi shart.
     *
     * Bu yerda buyruq ishga tushirilmaydi (u tashqi manbaga chiqardi); aynan
     * shu shartnoma tekshiriladi: upsert'dan keyin kalit tozalangan bo'lsin.
     */
    public function test_upsert_observerni_otmaydi_shuning_uchun_kalit_qolda_tozalanadi(): void
    {
        [$league] = $this->makeLeagueWithStandings(5);

        $this->get('/en')->assertOk();
        $this->assertTrue(Cache::has(self::CACHE_KEY));

        // Upsert — observer ishga TUSHMAYDI (shartnomaning birinchi yarmi).
        Standing::upsert(
            [[
                'league_id' => $league->id,
                'team_id' => Standing::where('league_id', $league->id)->value('team_id'),
                'season' => '2026-2027',
                'group' => '',
                'position' => 1,
                'played' => 11,
                'won' => 9,
                'drawn' => 1,
                'lost' => 1,
                'goals_for' => 30,
                'goals_against' => 8,
                'goal_diff' => 22,
                'points' => 28,
                'source' => 'test',
            ]],
            ['league_id', 'season', 'group', 'team_id'],
            ['points', 'played', 'won', 'drawn', 'lost', 'goals_for', 'goals_against', 'goal_diff'],
        );

        $this->assertTrue(
            Cache::has(self::CACHE_KEY),
            'Upsert observer\'ni ishga tushirdi — agar shunday bo\'lsa, buyruqlardagi '
            .'qo\'lda Cache::forget() ortiqcha va bu izohlar yangilanishi kerak.'
        );

        // Shartnomaning ikkinchi yarmi: buyruqlar aynan shu kalitni tozalaydi.
        Cache::forget(HomeController::CACHE_KEY_STANDINGS);

        $this->assertStringContainsString(
            '28',
            $this->get('/en')->assertOk()->getContent(),
            'Kalit tozalangandan keyin ham eski qiymat chiqyapti.'
        );
    }
}
