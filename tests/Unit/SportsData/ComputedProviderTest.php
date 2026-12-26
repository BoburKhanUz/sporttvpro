<?php

namespace Tests\Unit\SportsData;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Standing;
use App\Models\Team;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Providers\ComputedProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ComputedProvider — tarmoqsiz zaxira driver: turnir jadvalini loyihaning
 * O'Z `matches` jadvalidan hisoblaydi.
 *
 * Bu yerda kutilgan ochkolar QO'LDA hisoblangan (3/1/0 qoidasi), ya'ni test
 * driverning o'z mantiqini takrorlamaydi — mustaqil tekshiradi.
 */
class ComputedProviderTest extends TestCase
{
    use RefreshDatabase;

    private const SEASON = '2026-2027';

    private ComputedProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        // Factory yaratgan sport'ning ID si oldindan noma'lum: Postgres'da
        // rollback sequence'ni qaytarmaydi va ID tasodifan boshqa sportga
        // (masalan 2 — hokkey) tushib, 3/1/0 o'rniga uning qoidasi olinardi.
        config(['sports_data.sport_keys' => []]);

        $this->provider = new ComputedProvider;
    }

    /* ────────────────────────── (1) Ochko hisoblash ─────────────────────── */

    #[Test]
    public function it_calculates_points_with_three_one_zero_rule(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta', 'Gamma', 'Delta']);

        // QO'LDA yozilgan o'yinlar (hammasi tugagan):
        $this->play($league, $teams['Alfa'], $teams['Beta'], 2, 0);   // Alfa W
        $this->play($league, $teams['Alfa'], $teams['Gamma'], 1, 0);  // Alfa W
        $this->play($league, $teams['Alfa'], $teams['Delta'], 3, 1);  // Alfa W
        $this->play($league, $teams['Beta'], $teams['Gamma'], 2, 2);  // durang
        $this->play($league, $teams['Beta'], $teams['Delta'], 1, 0);  // Beta W
        $this->play($league, $teams['Gamma'], $teams['Delta'], 0, 2); // Delta W

        $rows = $this->standings($league);

        $this->assertCount(4, $rows);

        // Alfa: 3 g'alaba → 3*3 = 9 ochko, 6:1
        $alfa = $rows['Alfa'];
        $this->assertSame(3, $alfa->played);
        $this->assertSame(3, $alfa->won);
        $this->assertSame(0, $alfa->drawn);
        $this->assertSame(0, $alfa->lost);
        $this->assertSame(6, $alfa->goalsFor);
        $this->assertSame(1, $alfa->goalsAgainst);
        $this->assertSame(5, $alfa->goalDiff);
        $this->assertSame(9, $alfa->points);

        // Beta: 1 g'alaba + 1 durang → 3 + 1 = 4 ochko, 3:4
        $beta = $rows['Beta'];
        $this->assertSame(3, $beta->played);
        $this->assertSame(1, $beta->won);
        $this->assertSame(1, $beta->drawn);
        $this->assertSame(1, $beta->lost);
        $this->assertSame(3, $beta->goalsFor);
        $this->assertSame(4, $beta->goalsAgainst);
        $this->assertSame(-1, $beta->goalDiff);
        $this->assertSame(4, $beta->points);

        // Gamma: 1 durang → 1 ochko, 2:5
        $gamma = $rows['Gamma'];
        $this->assertSame(0, $gamma->won);
        $this->assertSame(1, $gamma->drawn);
        $this->assertSame(2, $gamma->lost);
        $this->assertSame(2, $gamma->goalsFor);
        $this->assertSame(5, $gamma->goalsAgainst);
        $this->assertSame(1, $gamma->points);

        // Delta: 1 g'alaba → 3 ochko, 3:4
        $delta = $rows['Delta'];
        $this->assertSame(1, $delta->won);
        $this->assertSame(0, $delta->drawn);
        $this->assertSame(2, $delta->lost);
        $this->assertSame(3, $delta->points);

        // Ochkolar yig'indisi: 6 o'yin, 5 tasi g'olibli (3 ochko) + 1 durang (2 ochko)
        $this->assertSame(17, collect($rows)->sum(fn (StandingRow $r) => $r->points));
    }

    #[Test]
    public function it_uses_external_team_id_as_row_key(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);

        $home = Team::factory()->named('Alfa')->create(['external_id' => 'espn:359']);
        $away = Team::factory()->named('Beta')->local()->create();

        $this->play($league, $home, $away, 1, 0);

        $rows = $this->standings($league);

        $this->assertSame('espn:359', $rows['Alfa']->externalTeamId);
        // external_id bo'lmasa — 'local:{id}' (sinxron keyin nom bo'yicha topadi)
        $this->assertSame('local:'.$away->getKey(), $rows['Beta']->externalTeamId);
    }

    /* ───────────────────────────── (2) Tartiblash ───────────────────────── */

    #[Test]
    public function it_ranks_equal_points_by_goal_difference(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['BigWin', 'SmallWin', 'BigLoss', 'SmallLoss']);

        // Ikkala g'olib ham 3 ochko oladi, lekin gol farqi har xil
        $this->play($league, $teams['BigWin'], $teams['BigLoss'], 5, 0);     // GD +5
        $this->play($league, $teams['SmallWin'], $teams['SmallLoss'], 1, 0); // GD +1

        $rows = $this->standings($league);

        $this->assertSame(3, $rows['BigWin']->points);
        $this->assertSame(3, $rows['SmallWin']->points);
        $this->assertSame(5, $rows['BigWin']->goalDiff);
        $this->assertSame(1, $rows['SmallWin']->goalDiff);

        // Teng ochkoda gol farqi katta bo'lgani yuqorida
        $this->assertSame(1, $rows['BigWin']->position);
        $this->assertSame(2, $rows['SmallWin']->position);
        $this->assertLessThan($rows['SmallWin']->position, $rows['BigWin']->position);
    }

    #[Test]
    public function it_ranks_equal_goal_difference_by_goals_scored(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Scorer', 'Grinder', 'LoserOne', 'LoserTwo']);

        // Ikkalasi ham 3 ochko va GD +1 — farq faqat urilgan golda
        $this->play($league, $teams['Scorer'], $teams['LoserOne'], 3, 2);  // GF 3
        $this->play($league, $teams['Grinder'], $teams['LoserTwo'], 1, 0); // GF 1

        $rows = $this->standings($league);

        $this->assertSame(3, $rows['Scorer']->points);
        $this->assertSame(3, $rows['Grinder']->points);
        $this->assertSame(1, $rows['Scorer']->goalDiff);
        $this->assertSame(1, $rows['Grinder']->goalDiff);

        $this->assertSame(1, $rows['Scorer']->position);
        $this->assertSame(2, $rows['Grinder']->position);
    }

    /* ──────────────────────── (3) position ketma-ketligi ────────────────── */

    #[Test]
    public function it_numbers_positions_sequentially_from_one(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta', 'Gamma', 'Delta']);

        $this->play($league, $teams['Alfa'], $teams['Beta'], 2, 0);
        $this->play($league, $teams['Alfa'], $teams['Gamma'], 1, 0);
        $this->play($league, $teams['Alfa'], $teams['Delta'], 3, 1);
        $this->play($league, $teams['Beta'], $teams['Gamma'], 2, 2);
        $this->play($league, $teams['Beta'], $teams['Delta'], 1, 0);
        $this->play($league, $teams['Gamma'], $teams['Delta'], 0, 2);

        $rows = $this->standings($league);

        // Kutilgan tartib: Alfa 9, Beta 4, Delta 3, Gamma 1
        $this->assertSame(
            ['Alfa', 'Beta', 'Delta', 'Gamma'],
            collect($rows)->sortBy(fn (StandingRow $r) => $r->position)
                ->map(fn (StandingRow $r) => $r->teamName)
                ->values()
                ->all()
        );

        $positions = collect($rows)->map(fn (StandingRow $r) => $r->position)->sort()->values()->all();
        $this->assertSame([1, 2, 3, 4], $positions, 'position 1 dan boshlanib ketma-ket bo\'lishi kerak');

        // Guruhsiz liga — group doim bo'sh satr (NULL EMAS, unique indeks uchun)
        foreach ($rows as $row) {
            $this->assertSame('', $row->group);
            $this->assertNull($row->note);
        }
    }

    /* ──────────────── (4) Faqat finished + hisobi bor o'yinlar ──────────── */

    #[Test]
    public function it_counts_only_finished_matches_with_a_score(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta', 'Gamma']);

        // Hisobga OLINADI
        $this->play($league, $teams['Alfa'], $teams['Beta'], 3, 0);

        // Hisobga OLINMAYDI
        SportMatch::factory()
            ->inLeague($league)
            ->between($teams['Alfa'], $teams['Gamma'])
            ->scheduled()
            ->create();

        SportMatch::factory()
            ->inLeague($league)
            ->between($teams['Beta'], $teams['Gamma'])
            ->live(5, 0)
            ->create();

        SportMatch::factory()
            ->inLeague($league)
            ->between($teams['Gamma'], $teams['Alfa'])
            ->finishedWithoutScore()
            ->create();

        // Test bo'sh o'tib ketmasligi uchun: chetlatilgan o'yinlar DB'da BOR
        $this->assertDatabaseCount('matches', 4);
        $this->assertSame(
            1,
            SportMatch::query()->where('league_id', $league->getKey())->where('status', 'live')->count(),
        );
        $this->assertSame(
            1,
            SportMatch::query()->where('league_id', $league->getKey())->where('status', 'scheduled')->count(),
        );

        $rows = $this->standings($league);

        // Gamma faqat scheduled/live/hisobsiz o'yinlarda qatnashgan → jadvalda YO'Q
        $this->assertCount(2, $rows);
        $this->assertArrayNotHasKey('Gamma', $rows);

        $this->assertSame(1, $rows['Alfa']->played);
        $this->assertSame(3, $rows['Alfa']->points);
        $this->assertSame(3, $rows['Alfa']->goalsFor);

        $this->assertSame(1, $rows['Beta']->played);
        $this->assertSame(0, $rows['Beta']->points);
        // Jonli 5:0 hisobi Beta'ning golini ko'tarmagan bo'lishi kerak
        $this->assertSame(0, $rows['Beta']->goalsFor);
        $this->assertSame(3, $rows['Beta']->goalsAgainst);
    }

    #[Test]
    public function it_ignores_matches_from_other_seasons_and_leagues(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $other = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta']);

        $this->play($league, $teams['Alfa'], $teams['Beta'], 1, 0);

        // Boshqa mavsum
        SportMatch::factory()
            ->inLeague($league, '2025-2026')
            ->between($teams['Alfa'], $teams['Beta'])
            ->finished(9, 0)
            ->create();

        // Boshqa liga
        SportMatch::factory()
            ->inLeague($other, self::SEASON)
            ->between($teams['Alfa'], $teams['Beta'])
            ->finished(9, 0)
            ->create();

        // Uchala o'yin ham tugagan va hisobli — farq faqat mavsum/ligada
        $this->assertDatabaseCount('matches', 3);
        $this->assertSame(3, SportMatch::query()->where('status', 'finished')->count());

        $rows = $this->standings($league);

        $this->assertSame(1, $rows['Alfa']->played);
        $this->assertSame(1, $rows['Alfa']->goalsFor);
    }

    #[Test]
    public function it_reads_legacy_score_text_when_score_columns_are_empty(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta']);

        SportMatch::factory()
            ->inLeague($league)
            ->between($teams['Alfa'], $teams['Beta'])
            ->legacyScore('2-1')
            ->create();

        $rows = $this->standings($league);

        $this->assertSame(2, $rows['Alfa']->goalsFor);
        $this->assertSame(1, $rows['Alfa']->goalsAgainst);
        $this->assertSame(3, $rows['Alfa']->points);
        $this->assertSame(0, $rows['Beta']->points);
    }

    /* ───────────────────────────── (5) form maydoni ─────────────────────── */

    #[Test]
    public function it_fills_form_with_newest_result_first(): void
    {
        // Docblock (ComputedProvider::formString): "oxirgi 5 o'yin natijasi,
        // ENG YANGISI BIRINCHI — ESPN konvensiyasi bilan bir xil".
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $alfa = Team::factory()->named('Alfa')->create();

        $script = [
            ['2027-01-01 18:00:00', 1, 0], // W  ← eng eski, 5 talikka SIG'MAYDI
            ['2027-01-08 18:00:00', 0, 1], // L
            ['2027-01-15 18:00:00', 2, 2], // D
            ['2027-01-22 18:00:00', 3, 0], // W
            ['2027-01-29 18:00:00', 0, 0], // D
            ['2027-02-05 18:00:00', 1, 2], // L  ← eng yangi
        ];

        foreach ($script as $i => [$at, $home, $away]) {
            $rival = Team::factory()->named('Rival '.$i)->create();
            $this->play($league, $alfa, $rival, $home, $away, $at);
        }

        $rows = $this->standings($league);
        $form = $rows['Alfa']->form;

        $this->assertNotNull($form, 'ComputedProvider form maydonini to\'ldirishi kerak');
        $this->assertSame(ComputedProvider::FORM_LENGTH, strlen($form));

        // Xronologiya: W L D W D L. Eng yangisi birinchi, oxirgi 5 ta:
        // L(02-05) D(01-29) W(01-22) D(01-15) L(01-08)
        $this->assertSame('LDWDL', $form);

        // Eng oxirgi o'yin natijasi satrning BIRINCHI belgisi bo'lsin
        $this->assertSame('L', $form[0]);

        // Raqiblar bitta o'yin o'ynagan — formasi ham bitta harf
        $this->assertSame('L', $rows['Rival 0']->form);
        $this->assertSame('W', $rows['Rival 5']->form);
    }

    #[Test]
    public function form_string_orders_entries_by_timestamp_descending(): void
    {
        // Sof birlik: DB'siz, to'g'ridan-to'g'ri yordamchi metod
        $this->assertSame('WDL', ComputedProvider::formString([
            ['at' => 100, 'r' => 'L'],
            ['at' => 300, 'r' => 'W'],
            ['at' => 200, 'r' => 'D'],
        ]));

        $this->assertNull(ComputedProvider::formString([]));
    }

    /* ─────────────────── (6) Manfiy gol farqi / signed ustunlar ─────────── */

    #[Test]
    public function it_produces_negative_goal_difference(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Winner', 'Loser']);

        $this->play($league, $teams['Winner'], $teams['Loser'], 4, 0);

        $rows = $this->standings($league);

        $this->assertSame(-4, $rows['Loser']->goalDiff);
        $this->assertLessThan(0, $rows['Loser']->goalDiff);
        $this->assertSame(0, $rows['Loser']->goalsFor);
        $this->assertSame(4, $rows['Loser']->goalsAgainst);

        // DTO → massiv aylanishida ham manfiylik yo'qolmaydi
        $this->assertSame(-4, $rows['Loser']->toArray()['goal_diff']);
    }

    #[Test]
    public function standings_table_accepts_negative_values(): void
    {
        // `standings` migratsiyasida goals_for/goals_against/goal_diff/points —
        // smallInteger (unsigned EMAS), ya'ni manfiy qiymat saqlanishi shart
        // (gol farqi, ochko yechimi/deduction).
        $league = League::factory()->create();
        $team = Team::factory()->create();

        $standing = Standing::create([
            'league_id' => $league->getKey(),
            'team_id' => $team->getKey(),
            'season' => self::SEASON,
            'group' => '',
            'position' => 20,
            'played' => 10,
            'won' => 0,
            'drawn' => 1,
            'lost' => 9,
            'goals_for' => -2,
            'goals_against' => -3,
            'goal_diff' => -25,
            'points' => -8,
            'source' => ComputedProvider::NAME,
        ]);

        $fresh = Standing::findOrFail($standing->getKey());

        $this->assertSame(-2, $fresh->goals_for);
        $this->assertSame(-3, $fresh->goals_against);
        $this->assertSame(-25, $fresh->goal_diff);
        $this->assertSame(-8, $fresh->points);
    }

    /* ───────────────────────── Qo'shimcha: chetki holatlar ──────────────── */

    #[Test]
    public function it_returns_empty_collection_for_a_league_without_standings(): void
    {
        $league = League::factory()->withoutStandings()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta']);

        $this->play($league, $teams['Alfa'], $teams['Beta'], 1, 0);

        $this->assertTrue($this->provider->standings($league, self::SEASON)->isEmpty());
    }

    #[Test]
    public function it_skips_matches_without_team_relations(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $teams = $this->teams(['Alfa', 'Beta']);

        $this->play($league, $teams['Alfa'], $teams['Beta'], 1, 0);

        // Faqat eski matn ustunlari to'ldirilgan (FK yo'q) — backfill bajarilmagan holat
        SportMatch::factory()->inLeague($league)->finished(5, 0)->create([
            'home_team_id' => null,
            'away_team_id' => null,
            'home_team' => 'Ghost Home',
            'away_team' => 'Ghost Away',
        ]);

        $rows = $this->standings($league);

        $this->assertCount(2, $rows);
        $this->assertArrayNotHasKey('Ghost Home', $rows);
    }

    #[Test]
    public function it_skips_a_match_where_a_team_plays_itself(): void
    {
        $league = League::factory()->create(['current_season' => self::SEASON]);
        $alfa = Team::factory()->named('Alfa')->create();

        $this->play($league, $alfa, $alfa, 1, 1);

        $this->assertTrue($this->provider->standings($league, self::SEASON)->isEmpty());
    }

    #[Test]
    public function aggregate_can_be_called_without_the_database(): void
    {
        // Docblock va'dasi: aggregate() DB'dan ajratilgan — soxta modellar bilan
        // ham ishlaydi.
        $home = new Team(['name' => 'Alfa']);
        $home->id = 1;
        $away = new Team(['name' => 'Beta']);
        $away->id = 2;

        $match = new SportMatch(['home_score' => 2, 'away_score' => 1]);
        $match->setRelation('homeTeam', $home);
        $match->setRelation('awayTeam', $away);
        $match->kickoff_at = '2027-01-01 18:00:00';

        $rows = $this->provider->aggregate([$match], ComputedProvider::DEFAULT_POINTS);

        $this->assertSame(3, $rows['local:1']['points']);
        $this->assertSame(0, $rows['local:2']['points']);
        $this->assertSame(1, $rows['local:1']['goal_diff']);
        $this->assertSame(-1, $rows['local:2']['goal_diff']);
    }

    /* ───────────────────────────── yordamchilar ─────────────────────────── */

    /**
     * @param  list<string>  $names
     * @return array<string, Team>
     */
    private function teams(array $names): array
    {
        $teams = [];

        foreach ($names as $name) {
            $teams[$name] = Team::factory()->named($name)->create();
        }

        return $teams;
    }

    private function play(
        League $league,
        Team $home,
        Team $away,
        int $homeScore,
        int $awayScore,
        ?string $at = null,
    ): SportMatch {
        $factory = SportMatch::factory()
            ->inLeague($league, self::SEASON)
            ->between($home, $away)
            ->finished($homeScore, $awayScore);

        if ($at !== null) {
            $factory = $factory->at($at);
        }

        return $factory->create();
    }

    /**
     * Jadvalni jamoa nomi bo'yicha indekslab qaytaradi.
     *
     * @return array<string, StandingRow>
     */
    private function standings(League $league, ?string $season = null): array
    {
        $rows = $this->provider->standings($league, $season ?? self::SEASON);

        $this->assertInstanceOf(Collection::class, $rows);

        return $rows->keyBy(fn (StandingRow $row) => $row->teamName)->all();
    }
}
