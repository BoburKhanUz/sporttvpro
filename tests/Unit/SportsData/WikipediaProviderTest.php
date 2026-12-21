<?php

namespace Tests\Unit\SportsData;

use App\Models\League;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Providers\WikipediaProvider;
use Carbon\CarbonPeriod;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * WikipediaProvider PARSER testlari — tarmoqqa CHIQMAYDI.
 *
 * Fixture `tests/Fixtures/wikipedia/uzb-superliga-2026.html` — bu
 * uz.wikipedia.org dagi "Futbol boʻyicha 2026-yilgi Oʻzbekiston Superligasi"
 * maqolasining HAQIQIY HTML'idan ko'chirilgan 4 ta `wikitable` (to'liq javob
 * 1.76 MB bo'lgani uchun hammasi emas) + 1 ta qo'lda yozilgan chalg'ituvchi
 * jadval. Tafsilot fixture ichidagi izohda.
 *
 * Bu test ANIQ NIMANI tekshiradi:
 *   1. 5 ta `wikitable` ichidan AYNAN turnir jadvali tanlanishi
 *      (u ataylab birinchi emas, o'rtada turadi);
 *   2. uz.wikipedia sarlavhalari `<abbr title>` ichida yashiringanda ham
 *      ustunlar to'g'ri joylashishi — bu eng xavfli joy, chunki o'zbekcha
 *      "GF" = Gol FARQ (ingliz "GF" = goals for) va "O" = Ochko
 *      (o'zbekcha "Oʻyn" = o'yinlar);
 *   3. jamoa nomi `<a>` TEG MATNIDAN olinishi (title atributida
 *      "Neftchi (futbol klubi)" kabi ajratuvchi qavslar bor);
 *   4. "+40" va unicode minus "−42" (U+2212) to'g'ri int'ga aylanishi;
 *   5. "—" va bo'sh katak 0 bo'lishi;
 *   6. fixtures()/liveScores() EXCEPTION OTMASDAN bo'sh qaytarishi;
 *   7. jadval topilmasa jim `[]` emas, ProviderException otilishi.
 */
class WikipediaProviderTest extends TestCase
{
    /** MediaWiki `action=parse` endpointi — Http::fake shu bo'yicha ushlanadi. */
    private const API_URL = 'https://uz.wikipedia.org/w/api.php';

    /** Fixture ichidagi turnir jadvalidagi jamoalar soni. */
    private const TEAM_COUNT = 16;

    protected function setUp(): void
    {
        parent::setUp();

        // PoliteClient javobni ham, RateLimiter hit'ini ham cache'da saqlaydi —
        // testlar bir-biriga qarab qolmasligi uchun ikkalasini ham tozalaymiz.
        Cache::flush();
        RateLimiter::clear('sportsdata:uz.wikipedia.org');

        // Fake'lanmagan har qanday URL darhol xato beradi: test hech qachon
        // jimgina internetga chiqib ketmaydi.
        Http::preventStrayRequests();
    }

    /* ─────────────────────────────────────────────────────
     * 1. Jadvalni tanlash va umumiy tuzilma
     * ───────────────────────────────────────────────────── */

    public function test_standings_picks_the_tournament_table_among_five_wikitables(): void
    {
        $this->fakeArticle($this->fixture());

        $rows = (new WikipediaProvider)->standings($this->league(), '2026');

        $this->assertCount(
            self::TEAM_COUNT,
            $rows,
            '2026-yilgi Superligada 16 ta jamoa bor — demak boshqa wikitable tanlangan',
        );
        $this->assertContainsOnlyInstancesOf(StandingRow::class, $rows);

        // Jadval fixture'da BIRINCHI emas — ya'ni "birinchisini ol" bilan o'tib ketmaydi
        $this->assertSame('Neftchi', $rows->first()->teamName);
    }

    public function test_standings_requests_the_season_specific_article(): void
    {
        $this->fakeArticle($this->fixture());

        (new WikipediaProvider)->standings($this->league(), '2026');

        Http::assertSent(function (Request $request) {
            $query = $request->data();

            return str_starts_with($request->url(), self::API_URL)
                && $query['action'] === 'parse'
                && $query['prop'] === 'text'
                && $query['format'] === 'json'
                // provider_code dagi {year} mavsumdan to'ldirilgan bo'lishi kerak
                && $query['page'] === 'Futbol boʻyicha 2026-yilgi Oʻzbekiston Superligasi';
        });
    }

    /* ─────────────────────────────────────────────────────
     * 2. Birinchi o'rin — ustunlar joyida ekanining isboti
     * ───────────────────────────────────────────────────── */

    public function test_standings_maps_the_leader_row_exactly(): void
    {
        $this->fakeArticle($this->fixture());

        $leader = (new WikipediaProvider)->standings($this->league(), '2026')->first();

        // Maqoladagi xom qator: 1 | Neftchi | 30 | 20 | 5 | 5 | 69 | 29 | +40 | 65
        $this->assertSame('Neftchi', $leader->teamName);
        $this->assertSame(1, $leader->position);
        $this->assertSame(65, $leader->points, '"O" ustuni (Ochkolar) points ga tushishi kerak');
        $this->assertSame(30, $leader->played, '"Oʻyn" ustuni played ga tushishi kerak');
        $this->assertSame(20, $leader->won);
        $this->assertSame(5, $leader->drawn);
        $this->assertSame(5, $leader->lost);
        $this->assertSame(69, $leader->goalsFor, '"GU" = Gollar urilgan');
        $this->assertSame(29, $leader->goalsAgainst, '"GOʻ" = Gollar oʻtkazilgan');
        $this->assertSame('Elit Chempionlar Ligasi guruh bosqichi', $leader->note);

        // Logotiplar — himoyalangan gerblar, ataylab olinmaydi
        $this->assertNull($leader->teamLogo);

        // ESPN'dan kelgan "espn:359" bilan to'qnashmasligi uchun prefiks majburiy
        $this->assertSame('wikipedia:neftchi', $leader->externalTeamId);
    }

    /**
     * Eng xavfli xato — o'zbekcha "O" ni played, "GF" ni goals_for deb o'qish.
     * Unda points umuman bo'lmay qolardi, gol farqi esa urilgan golga aylanardi.
     */
    public function test_standings_does_not_confuse_uzbek_abbreviations(): void
    {
        $this->fakeArticle($this->fixture());

        $leader = (new WikipediaProvider)->standings($this->league(), '2026')->first();

        $this->assertNotSame(65, $leader->played, '"O" (Ochkolar) played ga tushib ketgan');
        $this->assertNotSame(40, $leader->goalsFor, '"GF" (Gol farq) goals_for ga tushib ketgan');
        $this->assertGreaterThan(0, $leader->points, 'points ustuni umuman topilmagan');
    }

    /* ─────────────────────────────────────────────────────
     * 3. Jamoa nomi <a> teg MATNIDAN olinadi
     * ───────────────────────────────────────────────────── */

    /**
     * Maqolada havola shunday: <a title="Lokomotiv (futbol klubi, Toshkent)">Lokomotiv</a>.
     * Agar nom `title` atributidan olinsa, jadvalga ajratuvchi qavslar tushadi.
     */
    public function test_standings_takes_team_name_from_link_text_not_title_attribute(): void
    {
        $this->fakeArticle($this->fixture());

        $names = (new WikipediaProvider)->standings($this->league(), '2026')
            ->pluck('teamName')
            ->all();

        $this->assertContains('Lokomotiv', $names);
        $this->assertContains('Neftchi', $names);

        foreach ($names as $name) {
            $this->assertStringNotContainsString(
                '(',
                $name,
                "Jamoa nomi title atributidan olingan ko'rinadi: {$name}",
            );
        }
    }

    /**
     * `clean()` tutuq belgilarini (U+02BB / U+02BC) oddiy apostrofga keltiradi —
     * aks holda DB'dagi nomlar bilan hech qachon mos kelmaydi.
     */
    public function test_standings_normalizes_uzbek_apostrophes_in_team_names(): void
    {
        $this->fakeArticle($this->fixture());

        $names = (new WikipediaProvider)->standings($this->league(), '2026')
            ->pluck('teamName')
            ->all();

        $this->assertContains("So'g'diyona", $names, 'Soʻgʻdiyona (U+02BB) normallashmagan');
        $this->assertContains("Mash'al", $names, 'Mashʼal (U+02BC) normallashmagan');
        $this->assertContains("Qo'qon 1912", $names);
    }

    /* ─────────────────────────────────────────────────────
     * 4. Raqamlarni o'qish: "+40" va unicode minus "−42"
     * ───────────────────────────────────────────────────── */

    public function test_standings_parses_signed_goal_difference(): void
    {
        $this->fakeArticle($this->fixture());

        $rows = (new WikipediaProvider)->standings($this->league(), '2026')->keyBy('teamName');

        // Maqolada "+40" — ASCII plus
        $this->assertSame(40, $rows['Neftchi']->goalDiff);

        // Maqolada "−42" — U+2212 UNICODE MINUS, oddiy "-" emas
        $this->assertSame(-42, $rows["Mash'al"]->goalDiff);
        $this->assertSame(-6, $rows['Qizilqum']->goalDiff);

        // Barcha qatorlarda GD = GU − GOʻ bo'lishi kerak: ustun almashmaganining isboti
        foreach ($rows as $row) {
            $this->assertSame(
                $row->goalsFor - $row->goalsAgainst,
                $row->goalDiff,
                "{$row->teamName}: gol farqi urilgan/o'tkazilgan bilan mos emas",
            );
        }
    }

    public function test_standings_sums_match_played_count(): void
    {
        $this->fakeArticle($this->fixture());

        foreach ((new WikipediaProvider)->standings($this->league(), '2026') as $row) {
            $this->assertSame(
                $row->played,
                $row->won + $row->drawn + $row->lost,
                "{$row->teamName}: G'+D+M o'ynalgan o'yinlar soniga teng emas",
            );
        }
    }

    public function test_standings_treats_dash_and_empty_cells_as_zero(): void
    {
        // Maqolada "—" li katak yo'q, shuning uchun aynan shu holat uchun
        // minimal jadval yasaymiz: "Bo'shliq" qatorida D ustuni bo'sh,
        // GU/GOʻ/GF esa em-dash.
        $this->fakeArticle($this->sparseTable());

        $rows = (new WikipediaProvider)->standings($this->league(), '2026')->keyBy('teamName');

        $sparse = $rows["Bo'shliq"];

        $this->assertSame(0, $sparse->drawn, 'bo\'sh katak 0 bo\'lishi kerak');
        $this->assertSame(0, $sparse->goalsFor, '"—" 0 bo\'lishi kerak');
        $this->assertSame(0, $sparse->goalsAgainst, 'bo\'sh katak 0 bo\'lishi kerak');
        $this->assertSame(0, $sparse->goalDiff, '"—" 0 bo\'lishi kerak');

        // Qolgan ustunlar baribir o'qilgan bo'lishi kerak
        $this->assertSame(18, $sparse->played);
        $this->assertSame(27, $sparse->points);
        $this->assertNull($sparse->note, 'bo\'sh izoh katagi null bo\'lishi kerak');
    }

    /* ─────────────────────────────────────────────────────
     * 5. group — DB unique indeksi uchun '' bo'lishi SHART
     * ───────────────────────────────────────────────────── */

    /**
     * `standings` jadvalida unique(league_id, season, group, team_id) bor.
     * Postgres'da NULL != NULL, shuning uchun group NULL bo'lsa har sinxronda
     * dublikat qator paydo bo'ladi. Superliga guruhsiz — demak ''.
     */
    public function test_standings_returns_empty_string_group_not_null(): void
    {
        $this->fakeArticle($this->fixture());

        foreach ((new WikipediaProvider)->standings($this->league(), '2026') as $row) {
            $this->assertSame('', $row->group);
            $this->assertStringStartsWith('|wikipedia:', $row->uniqueKey());
        }
    }

    /* ─────────────────────────────────────────────────────
     * 6. Qo'llab-quvvatlanmaydigan imkoniyatlar — JIM, lekin XATOSIZ
     * ───────────────────────────────────────────────────── */

    /**
     * Vikipediyada o'yin kalendari mashina o'qiydigan ko'rinishda yo'q.
     * Bu KUTILGAN holat: bo'sh Collection qaytadi, EXCEPTION OTILMAYDI va
     * hech qanday so'rov ham yuborilmaydi.
     */
    public function test_fixtures_returns_empty_collection_without_throwing(): void
    {
        Http::fake();

        $result = (new WikipediaProvider)->fixtures(
            $this->league(),
            CarbonPeriod::create('2026-12-01', '2026-12-31'),
        );

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertTrue($result->isEmpty());

        Http::assertNothingSent();
    }

    public function test_live_scores_returns_empty_collection_without_throwing(): void
    {
        Http::fake();

        $result = (new WikipediaProvider)->liveScores($this->league());

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertTrue($result->isEmpty());

        Http::assertNothingSent();
    }

    /* ─────────────────────────────────────────────────────
     * 7. Nosozliklar — JIM QOLMASLIK
     * ───────────────────────────────────────────────────── */

    public function test_standings_throws_when_no_wikitable_is_present(): void
    {
        // Maqola bor, lekin jadvali yo'q (redaktor jadvalni olib tashlagan holat)
        $this->fakeArticle(
            '<div class="mw-parser-output"><p>Maqola qayta yozilmoqda.</p></div>',
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/jadval topilmadi/u');

        (new WikipediaProvider)->standings($this->league(), '2026');
    }

    /**
     * `wikitable` bor, lekin turnir jadvali emas (ochko/o'yin ustunlari yo'q) —
     * bu ham "tuzilma o'zgardi" degani, jim `[]` qaytarib bo'lmaydi.
     */
    public function test_standings_throws_when_only_irrelevant_wikitables_exist(): void
    {
        $this->fakeArticle($this->decoyOnlyArticle());

        $this->expectException(ProviderException::class);

        (new WikipediaProvider)->standings($this->league(), '2026');
    }

    /** MediaWiki xatoni 200 OK bilan qaytaradi — u ham yutilmasligi kerak. */
    public function test_standings_throws_on_media_wiki_error_payload(): void
    {
        Http::fake([
            self::API_URL.'*' => Http::response([
                'error' => ['code' => 'missingtitle', 'info' => 'The page you specified doesn\'t exist.'],
            ], 200),
        ]);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/sahifani bermadi/u');

        (new WikipediaProvider)->standings($this->league(), '2026');
    }

    /* ─────────────────────────────────────────────────────
     * 8. Atribut (CC BY-SA) — tarmoqqa chiqmaydi
     * ───────────────────────────────────────────────────── */

    public function test_attribution_is_network_free_and_points_at_the_article(): void
    {
        Http::fake();

        $attribution = (new WikipediaProvider)->attribution($this->league(), '2026');

        $this->assertSame('Vikipediya', $attribution['source']);
        $this->assertSame('CC BY-SA 4.0', $attribution['license']);
        $this->assertStringStartsWith('https://uz.wikipedia.org/wiki/', $attribution['url']);
        $this->assertStringContainsString('2026', $attribution['page']);

        Http::assertNothingSent();
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * MediaWiki `action=parse` javobini taqlid qiladi.
     *
     * DIQQAT: HTML `parse.text` ichidagi `*` KALITIDA keladi (formatversion=1).
     * Aynan shu yerda ishlab chiqarish kodida xato bor edi — pastdagi
     * WikipediaProvider::fetchPageHtml() izohiga qarang.
     */
    private function fakeArticle(string $html): void
    {
        Http::fake([
            self::API_URL.'*' => Http::response([
                'parse' => [
                    'title' => 'Futbol boʻyicha 2026-yilgi Oʻzbekiston Superligasi',
                    'pageid' => 1234567,
                    'text' => ['*' => $html],
                ],
            ], 200),
        ]);
    }

    private function fixture(): string
    {
        $path = base_path('tests/Fixtures/wikipedia/uzb-superliga-2026.html');

        $this->assertFileExists($path, 'Vikipediya fixture fayli yo\'q');

        return (string) file_get_contents($path);
    }

    private function league(): League
    {
        $league = new League;

        $league->id = 7;
        $league->slug = 'uzbekiston-superligasi';
        $league->name = 'Oʻzbekiston Superligasi';
        $league->provider = WikipediaProvider::NAME;
        $league->provider_code = 'Futbol boʻyicha {year}-yilgi Oʻzbekiston Superligasi';
        $league->current_season = '2026';

        return $league;
    }

    /**
     * "—" va bo'sh kataklar uchun minimal turnir jadvali.
     * Sarlavhalar AYNAN uz.wikipedia uslubida — to'liq so'z `<abbr title>` da.
     */
    private function sparseTable(): string
    {
        $head = <<<'HTML'
        <div class="mw-parser-output"><table class="wikitable"><tbody>
        <tr>
          <th><abbr title="Oʻrin">Oʻ</abbr></th><th>Jamoa</th>
          <th><abbr title="Oʻyinlar">Oʻyn</abbr></th>
          <th><abbr title="Gʻalaba">Gʻ</abbr></th>
          <th><abbr title="Durang">Dur</abbr></th>
          <th><abbr title="Magʻlubiyat">M</abbr></th>
          <th><abbr title="Gollar urilgan">GU</abbr></th>
          <th><abbr title="Gollar oʻtkazilgan">GOʻ</abbr></th>
          <th><abbr title="Gol farq">GF</abbr></th>
          <th><abbr title="Ochkolar">O</abbr></th>
          <th>Kvalifikatsiya yoki chiqish</th>
        </tr>
        HTML;

        $rows = '';

        // 9 ta oddiy qator — MIN_ROWS (8) dan o'tishi uchun
        for ($i = 1; $i <= 9; $i++) {
            $won = 20 - $i;
            $lost = $i;
            $rows .= sprintf(
                '<tr><td>%d</td><th scope="row"><a href="/wiki/Jamoa_%d" title="Jamoa %d (futbol klubi)">Jamoa %d</a></th>'
                .'<td>20</td><td>%d</td><td>%d</td><td>%d</td><td>%d</td><td>%d</td><td>+%d</td><td>%d</td><td></td></tr>',
                $i, $i, $i, $i,
                $won, 0, $lost, 40 - $i, 10 + $i, 30 - 2 * $i, $won * 3,
            );
        }

        // 10-qator: D bo'sh, GU/GOʻ/GF "—" (em-dash), izoh bo'sh
        $rows .= '<tr><td>10</td><th scope="row">'
            .'<a href="/wiki/Bo%CA%BBshliq" title="Boʻshliq (futbol klubi)">Boʻshliq</a></th>'
            .'<td>18</td><td>9</td><td></td><td>9</td><td>—</td><td></td><td>—</td><td>27</td><td> </td></tr>';

        return $head.$rows.'</tbody></table></div>';
    }

    /**
     * Faqat chalg'ituvchi jadvallar — turnir jadvali YO'Q.
     * Qator soni yetarli, lekin ochko/o'yin ustunlari bo'lmagani uchun
     * evristika hech narsa tanlamasligi kerak.
     */
    private function decoyOnlyArticle(): string
    {
        $rows = '';

        for ($i = 1; $i <= 12; $i++) {
            $rows .= "<tr><td>{$i}</td><td>Murabbiy {$i}</td><td>Toshkent</td></tr>";
        }

        return '<div class="mw-parser-output"><table class="wikitable"><tbody>'
            .'<tr><th>№</th><th>Bosh murabbiy</th><th>Shahar</th></tr>'
            .$rows
            .'</tbody></table></div>';
    }
}
