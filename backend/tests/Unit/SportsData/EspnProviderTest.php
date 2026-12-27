<?php

namespace Tests\Unit\SportsData;

use App\Models\League;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\SeasonMismatchException;
use App\Services\SportsData\Providers\EspnProvider;
use Carbon\CarbonPeriod;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * EspnProvider PARSER testlari — tarmoqqa CHIQMAYDI.
 *
 * Hamma javob tests/Fixtures/espn/ ichidagi HAQIQIY ESPN javoblaridan olinadi
 * (2026-12-21 da qo'lda yozib olingan). Http::preventStrayRequests() tufayli
 * fake'lanmagan har qanday URL darhol xato beradi — ya'ni test hech qachon
 * jimgina internetga chiqib ketmaydi.
 *
 * Bu yerda TEKSHIRILADIGAN narsa — ESPN javobining tuzilmasi emas, balki
 * PROVIDER o'sha tuzilmani qanday o'qishi: matn ko'rinishidagi "+14" ni int
 * qilishi, guruhsiz ligada group='' qaytarishi, uy/mehmonni `homeAway`
 * maydoni bo'yicha (massiv tartibi bo'yicha EMAS) ajratishi.
 */
class EspnProviderTest extends TestCase
{
    /** Jadval endpointi (BASE_V2) — fake shu bo'yicha tanlanadi. */
    private const STANDINGS_URL = 'https://site.api.espn.com/apis/v2/sports/soccer/eng.1/standings';

    /** Scoreboard endpointi (BASE_SITE). */
    private const SCOREBOARD_URL = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard';

    protected function setUp(): void
    {
        parent::setUp();

        // CACHE_STORE=array bo'lsa ham kesh/rate-limiter qoldig'i testlar
        // orasida chalkashtirib yubormasligi uchun atayin tozalaymiz:
        // PoliteClient JSON javobni ham, RateLimiter hit'ini ham cache'da saqlaydi.
        Cache::flush();
        RateLimiter::clear('sportsdata:site.api.espn.com');

        Http::preventStrayRequests();
    }

    /* ─────────────────────────────────────────────────────
     * 0. Mavsum himoyasi
     * ───────────────────────────────────────────────────── */

    public function test_standings_boshqa_mavsum_kelsa_yangi_mavsum_nomi_bilan_xato_otadi(): void
    {
        $payload = $this->fixture('standings-eng1.json');
        $payload['children'][0]['standings']['season'] = 2027;
        $this->fakeEspn([self::STANDINGS_URL => $payload]);

        try {
            (new EspnProvider)->standings($this->eplLeague(), '2026-2027');
            $this->fail('Yangi mavsum jadvali eski mavsum nomi bilan qabul qilindi');
        } catch (SeasonMismatchException $e) {
            $this->assertSame('2027-2028', $e->actual);
            $this->assertTrue($e->sourceIsNewer());
        }
    }

    public function test_standings_nba_mavsumi_oxirgi_yil_bilan_solishtiriladi(): void
    {
        // ESPN "2027" = 2026-27 mavsumi; 2028 esa keyingisi
        $payload = $this->fixture('standings-nba-grouped.json');
        foreach ([0, 1] as $i) {
            $payload['children'][$i]['standings']['season'] = 2028;
        }
        $this->fakeEspn(['https://site.api.espn.com/apis/v2/sports/basketball/nba/standings' => $payload]);
        $league = new League([
            'slug' => 'nba', 'provider' => 'espn',
            'provider_code' => 'basketball/nba', 'current_season' => '2026-2027',
        ]);

        try {
            (new EspnProvider)->standings($league, '2026-2027');
            $this->fail('Keyingi mavsum qabul qilindi');
        } catch (SeasonMismatchException $e) {
            $this->assertSame('2027-2028', $e->actual);
        }
    }

    /** MLB: ildizda allaqachon "2027", qatorlar esa hali 2026-mavsumniki. */
    public function test_standings_mavsumi_ildizdan_emas_jadvaldan_olinadi(): void
    {
        $payload = $this->fixture('standings-eng1.json');
        $payload['season']['year'] = 2027;
        $this->fakeEspn([self::STANDINGS_URL => $payload]);

        $this->assertCount(20, (new EspnProvider)->standings($this->eplLeague(), '2026-2027'));
    }

    /* ─────────────────────────────────────────────────────
     * 1. standings() — tekis (guruhsiz) liga
     * ───────────────────────────────────────────────────── */

    public function test_standings_flat_returns_twenty_rows(): void
    {
        $this->fakeEspn([self::STANDINGS_URL => $this->fixture('standings-eng1.json')]);

        $rows = (new EspnProvider)->standings($this->eplLeague(), '2026-2027');

        $this->assertCount(20, $rows, 'EPL jadvalida aynan 20 ta jamoa bo\'lishi kerak');
        $this->assertContainsOnlyInstancesOf(StandingRow::class, $rows);
    }

    public function test_standings_flat_maps_arsenal_row_exactly(): void
    {
        $this->fakeEspn([self::STANDINGS_URL => $this->fixture('standings-eng1.json')]);

        $rows = (new EspnProvider)->standings($this->eplLeague(), '2026-2027');

        /** @var StandingRow $arsenal */
        $arsenal = $rows->firstWhere('position', 1);

        $this->assertNotNull($arsenal, '1-o\'rindagi qator topilmadi');
        $this->assertSame('Arsenal', $arsenal->teamName);
        $this->assertSame('espn:359', $arsenal->externalTeamId);
        $this->assertSame(16, $arsenal->played);
        $this->assertSame(11, $arsenal->won);
        $this->assertSame(4, $arsenal->drawn, 'ESPN durangni `ties` deb ataydi');
        $this->assertSame(1, $arsenal->lost);
        $this->assertSame(28, $arsenal->goalsFor, 'ESPN: `pointsFor`');
        $this->assertSame(14, $arsenal->goalsAgainst, 'ESPN: `pointsAgainst`');
        $this->assertSame(37, $arsenal->points);
        $this->assertSame(
            'https://a.espncdn.com/i/teamlogos/soccer/500/359.png',
            $arsenal->teamLogo,
        );
        // `note.description` — jadvaldagi zona izohi
        $this->assertSame('Champions League', $arsenal->note);
    }

    /**
     * ENG EHTIMOLLI PARSING XATOSI: ESPN gol farqini `displayValue: "+14"`
     * ko'rinishida, ya'ni MATN sifatida beradi. "+" belgisi tozalanmasa
     * (int) "+14" → 0 bo'lib ketadi va jadvalda gol farqi nolga aylanadi.
     */
    public function test_standings_converts_plus_prefixed_goal_difference_to_int(): void
    {
        $payload = $this->fixture('standings-eng1.json');

        // Avval xom javobda haqiqatan ham MATN turganiga ishonch hosil qilamiz —
        // aks holda test hech narsani isbotlamaydi
        $raw = collect($payload['children'][0]['standings']['entries'][0]['stats'])
            ->firstWhere('name', 'pointDifferential');

        $this->assertSame('+14', $raw['displayValue'], 'Fixture o\'zgarib ketgan: "+14" kutilgan edi');

        $this->fakeEspn([self::STANDINGS_URL => $payload]);

        $arsenal = (new EspnProvider)->standings($this->eplLeague(), '2026-2027')->firstWhere('position', 1);

        $this->assertSame(14, $arsenal->goalDiff);
        // 0 — aynan "+" tozalanmaganda chiqadigan natija
        $this->assertNotSame(0, $arsenal->goalDiff, '"+" belgisi tozalanmagan ko\'rinadi');
    }

    /**
     * Guruhsiz ligada `group` BO'SH SATR bo'lishi SHART (null emas): standings
     * jadvalidagi unique(league_id, season, group, team_id) indeksi Postgres'da
     * NULL != NULL qoidasi tufayli ishlamay qoladi va har sinxronda dublikat
     * qator paydo bo'ladi.
     *
     * Shu bilan birga: EPL javobida ham entries `children[0]` ichida keladi,
     * lekin u guruh emas — mavsum tuguni ("2026-27 English Premier League").
     * O'sha nom group'ga tushib qolmasligi ham shu yerda tekshiriladi.
     */
    public function test_standings_flat_group_is_empty_string_not_null(): void
    {
        $this->fakeEspn([self::STANDINGS_URL => $this->fixture('standings-eng1.json')]);

        $rows = (new EspnProvider)->standings($this->eplLeague(), '2026-2027');

        foreach ($rows as $row) {
            $this->assertIsString($row->group);
            $this->assertSame('', $row->group);
        }

        $this->assertSame([''], $rows->pluck('group')->unique()->values()->all());
    }

    /**
     * ESPN jadvalida `form` STAT'I UMUMAN YO'Q (mavjud nomlar: gamesPlayed,
     * losses, pointDifferential, points, pointsAgainst, pointsFor, ties, wins,
     * advanced, deductions, ppg, rank, rankChange, overall).
     *
     * Shuning uchun bu yerda null KUTILADI — "forma" ustunini keyinchalik
     * ComputedProvider o'yin natijalaridan hisoblab to'ldirishi kerak.
     * Agar bir kuni bu test yiqilsa, demak ESPN yangi maydon qo'shgan.
     */
    public function test_standings_form_is_null_because_espn_does_not_provide_it(): void
    {
        $payload = $this->fixture('standings-eng1.json');

        $statNames = collect($payload['children'][0]['standings']['entries'][0]['stats'])
            ->pluck('name')
            ->all();

        $this->assertNotContains('form', $statNames, 'ESPN javobida `form` paydo bo\'libdi');

        $this->fakeEspn([self::STANDINGS_URL => $payload]);

        $rows = (new EspnProvider)->standings($this->eplLeague(), '2026-2027');

        foreach ($rows as $row) {
            $this->assertNull($row->form);
        }
    }

    /* ─────────────────────────────────────────────────────
     * 2. standings() — guruhlangan liga (NBA konferensiyalari)
     * ───────────────────────────────────────────────────── */

    public function test_standings_grouped_returns_thirty_rows_in_two_named_groups(): void
    {
        $this->fakeEspn([
            'https://site.api.espn.com/apis/v2/sports/basketball/nba/standings' => $this->fixture('standings-nba-grouped.json'),
        ]);

        $league = new League([
            'name' => 'NBA',
            'slug' => 'nba',
            'provider' => 'espn',
            'provider_code' => 'basketball/nba',
            'current_season' => '2026-2027',
        ]);

        $rows = (new EspnProvider)->standings($league, '2026-2027');

        $this->assertCount(30, $rows, 'NBA: 2 konferensiya × 15 jamoa');

        // Raqam boshqa ligalarda takrorlanadi — liga nomisiz jamoalar qo'shilib ketadi
        $this->assertSame([], $rows->reject(fn (StandingRow $r) => preg_match('/^espn:nba:\d+$/', $r->externalTeamId) === 1)->all());

        $groups = $rows->pluck('group')->unique()->values();

        $this->assertCount(2, $groups, 'Aynan ikkita guruh kutilgan edi');

        foreach ($groups as $group) {
            $this->assertNotSame('', $group, 'Guruhlangan ligada group bo\'sh qolmasligi kerak');
        }

        $this->assertEqualsCanonicalizing(
            ['Eastern Conference', 'Western Conference'],
            $groups->all(),
        );

        // Har bir guruhda 15 tadan jamoa — guruhlar aralashib ketmagan
        $this->assertSame(
            [15, 15],
            $rows->groupBy('group')->map->count()->values()->sort()->values()->all(),
        );
    }

    /* ─────────────────────────────────────────────────────
     * 3. fixtures() — uy/mehmon ajratish
     * ───────────────────────────────────────────────────── */

    public function test_fixtures_returns_seven_events_for_the_day(): void
    {
        $this->fakeEspn([self::SCOREBOARD_URL => $this->fixture('scoreboard-eng1-20261226.json')]);

        $fixtures = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay());

        $this->assertCount(7, $fixtures);
        $this->assertContainsOnlyInstancesOf(FixtureData::class, $fixtures);

        // Scoreboard sana oralig'ini qo'llamaydi — har kun alohida `dates=Ymd`
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'dates=20261226'));
    }

    /**
     * ESPN'da `competitors[0]` DOIM uy egasi emas — `homeAway` maydoni hal
     * qiladi. Shuning uchun kutilgan natijani fixture'ning O'ZIDAN, ya'ni
     * haqiqiy `homeAway` qiymatidan yig'amiz va provider natijasi bilan
     * solishtiramiz.
     */
    public function test_fixtures_split_home_and_away_by_home_away_field(): void
    {
        $payload = $this->fixture('scoreboard-eng1-20261226.json');

        $expected = [];

        foreach ($payload['events'] as $event) {
            $competitors = $event['competitions'][0]['competitors'];

            $home = collect($competitors)->firstWhere('homeAway', 'home');
            $away = collect($competitors)->firstWhere('homeAway', 'away');

            $this->assertNotNull($home, 'Fixture\'da homeAway=home yo\'q');
            $this->assertNotNull($away, 'Fixture\'da homeAway=away yo\'q');

            $expected['espn:'.$event['id']] = [
                $home['team']['displayName'],
                $away['team']['displayName'],
            ];
        }

        $this->fakeEspn([self::SCOREBOARD_URL => $payload]);

        $fixtures = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay());

        $actual = $fixtures
            ->mapWithKeys(fn (FixtureData $f) => [$f->externalId => [$f->homeTeamName, $f->awayTeamName]])
            ->all();

        $this->assertSame($expected, $actual);

        // Nazorat nuqtasi: ESPN event nomi "Leeds United at Aston Villa",
        // ya'ni "<mehmon> at <uy egasi>" — teskari o'qilsa shu yerda yiqiladi
        $this->assertSame(
            ['Aston Villa', 'Leeds United'],
            $actual['espn:401878737'],
        );
    }

    /**
     * Uy/mehmon TARTIBGA tayanmasligini isbotlaymiz: competitors massivini
     * teskari aylantiramiz, natija O'ZGARMASLIGI kerak.
     */
    public function test_fixtures_ignore_competitor_order_when_home_away_present(): void
    {
        $payload = $this->fixture('scoreboard-eng1-20261226.json');

        foreach ($payload['events'] as $i => $event) {
            $payload['events'][$i]['competitions'][0]['competitors'] = array_reverse(
                $event['competitions'][0]['competitors'],
            );
        }

        $this->fakeEspn([self::SCOREBOARD_URL => $payload]);

        $reversed = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay())
            ->firstWhere('externalId', 'espn:401878737');

        $this->assertSame('Aston Villa', $reversed->homeTeamName);
        $this->assertSame('Leeds United', $reversed->awayTeamName);
    }

    public function test_fixtures_map_kickoff_venue_season_and_logos(): void
    {
        $this->fakeEspn([self::SCOREBOARD_URL => $this->fixture('scoreboard-eng1-20261226.json')]);

        $fixture = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay())
            ->firstWhere('externalId', 'espn:401878737');

        $this->assertSame('2026-12-26 12:30:00', $fixture->kickoffAt->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $fixture->kickoffAt->getTimezone()->getName());
        $this->assertSame('Villa Park', $fixture->venue);
        $this->assertSame('Premier League', $fixture->league, 'DB\'dagi liga nomi ustun turishi kerak');
        // `season.slug` = "2026-27-english-premier-league" → liga formatida "2026-2027"
        $this->assertSame('2026-2027', $fixture->season);
        $this->assertSame(
            'https://a.espncdn.com/i/teamlogos/soccer/500/362.png',
            $fixture->homeTeamLogo,
        );
    }

    /* ─────────────────────────────────────────────────────
     * 4. Status normallashtirish
     * ───────────────────────────────────────────────────── */

    /**
     * Fixture'dagi 7 ta o'yinning HAMMASI `STATUS_SCHEDULED` / state=pre —
     * bu haqiqiy javobdagi yagona status, shuning uchun uni to'g'ridan-to'g'ri
     * tasdiqlaymiz.
     */
    public function test_scheduled_events_are_normalized_and_have_null_scores(): void
    {
        $payload = $this->fixture('scoreboard-eng1-20261226.json');

        $rawStatuses = collect($payload['events'])
            ->map(fn (array $e) => $e['competitions'][0]['status']['type']['name'])
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['STATUS_SCHEDULED'], $rawStatuses, 'Fixture\'da faqat STATUS_SCHEDULED bor');

        // ESPN boshlanmagan o'yinda ham "0" yozadi — bizda null bo'lishi shart,
        // aks holda 0:0 durang bilan aralashib ketadi
        $this->assertSame('0', $payload['events'][0]['competitions'][0]['competitors'][0]['score']);

        $this->fakeEspn([self::SCOREBOARD_URL => $payload]);

        $fixtures = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay());

        foreach ($fixtures as $fixture) {
            $this->assertSame(FixtureData::STATUS_SCHEDULED, $fixture->status);
            $this->assertNull($fixture->homeScore, 'Boshlanmagan o\'yinda hisob null bo\'lsin');
            $this->assertNull($fixture->awayScore);
            $this->assertNull($fixture->minute);
            $this->assertNull($fixture->scoreText());
        }
    }

    /**
     * Qolgan to'rt status haqiqiy fixture'da yo'q, shuning uchun o'sha
     * fixture'ning O'ZINI tahrirlab (faqat `status.type` blokini almashtirib)
     * provider xaritasini tekshiramiz. Boshqa hamma maydon haqiqiy bo'lib qoladi.
     *
     * DIQQAT: surish/bekor qilish `state` da KO'RINMAYDI (ESPN u yerda
     * pre/post yozaveradi) — faqat `name` da. Shuning uchun `name` `state` dan
     * ustun turishi shart.
     */
    public function test_espn_status_names_are_mapped_to_project_statuses(): void
    {
        $cases = [
            // [state, name, displayClock] => kutilgan status
            'scheduled' => ['pre', 'STATUS_SCHEDULED', "0'", FixtureData::STATUS_SCHEDULED],
            'final' => ['post', 'STATUS_FINAL', "90'", FixtureData::STATUS_FINISHED],
            'in_progress' => ['in', 'STATUS_IN_PROGRESS', "67'", FixtureData::STATUS_LIVE],
            // `state` ATAYIN "pre"/"post" — provider nomga qarashi kerak
            'postponed' => ['pre', 'STATUS_POSTPONED', "0'", FixtureData::STATUS_POSTPONED],
            'cancelled' => ['post', 'STATUS_CANCELED', "0'", FixtureData::STATUS_CANCELLED],
        ];

        $payload = $this->fixture('scoreboard-eng1-20261226.json');
        $template = $payload['events'][0];

        $events = [];
        $i = 0;

        foreach ($cases as $key => [$state, $name, $clock, $expected]) {
            $event = $template;
            $event['id'] = (string) (900000001 + $i++);
            $event['competitions'][0]['id'] = $event['id'];

            $status = [
                'clock' => 0.0,
                'displayClock' => $clock,
                'period' => 2,
                'type' => ['state' => $state, 'name' => $name, 'completed' => $state === 'post'],
            ];

            $event['status'] = $status;
            $event['competitions'][0]['status'] = $status;

            // Hisobni 2:1 qilib qo'yamiz — tugagan/jonli o'yinda o'qilishi,
            // qolganlarida esa null bo'lishi kerak
            $event['competitions'][0]['competitors'][0]['score'] = '2';
            $event['competitions'][0]['competitors'][1]['score'] = '1';

            $events[] = $event;
            $cases[$key] = $expected;
        }

        $payload['events'] = $events;

        $this->fakeEspn([self::SCOREBOARD_URL => $payload]);

        $fixtures = (new EspnProvider)->fixtures($this->eplLeague(), $this->oneDay())
            ->keyBy(fn (FixtureData $f) => $f->externalId);

        $this->assertCount(5, $fixtures);

        $actual = [];
        $index = 0;

        foreach (array_keys($cases) as $key) {
            $actual[$key] = $fixtures['espn:'.(900000001 + $index++)]->status;
        }

        $this->assertSame($cases, $actual);

        // Hisob faqat live/finished holatida o'qiladi
        $finished = $fixtures['espn:900000002'];
        $this->assertSame(2, $finished->homeScore);
        $this->assertSame(1, $finished->awayScore);
        $this->assertSame('2-1', $finished->scoreText());

        $live = $fixtures['espn:900000003'];
        $this->assertSame(FixtureData::STATUS_LIVE, $live->status);
        $this->assertSame(67, $live->minute, "futbolda displayClock \"67'\" → 67-daqiqa");

        foreach (['espn:900000004', 'espn:900000005'] as $offId) {
            $this->assertTrue($fixtures[$offId]->isOff());
            $this->assertNull($fixtures[$offId]->homeScore, 'Surilgan/bekor qilingan o\'yinda hisob bo\'lmaydi');
            $this->assertNull($fixtures[$offId]->awayScore);
        }
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * Tayyor ESPN javobi (tests/Fixtures/espn/).
     *
     * @return array<string, mixed>
     */
    private function fixture(string $file): array
    {
        $path = base_path('tests/Fixtures/espn/'.$file);

        $this->assertFileExists($path);

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * URL (query'siz) → JSON javob. Boshqa har qanday manzil
     * preventStrayRequests() tufayli xato beradi.
     *
     * @param  array<string, array<string, mixed>>  $responses
     */
    private function fakeEspn(array $responses): void
    {
        Http::fake(function (Request $request) use ($responses) {
            $url = (string) strtok($request->url(), '?');

            if (! isset($responses[$url])) {
                return null;
            }

            return Http::response($responses[$url], 200, ['Content-Type' => 'application/json']);
        });
    }

    private function eplLeague(): League
    {
        return new League([
            'name' => 'Premier League',
            'slug' => 'premier-league',
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
            'current_season' => '2026-2027',
        ]);
    }

    /** Fixture faylidagi kun — 2026-12-26 (bitta so'rov). */
    private function oneDay(): CarbonPeriod
    {
        return CarbonPeriod::create('2026-12-26', '2026-12-26');
    }
}
