<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Standing;
use App\Models\Team;
use App\Services\Monitoring\AlertService;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\SeasonMismatchException;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * standings:sync va standings:compute buyruqlarining xulqi.
 *
 * Diqqat aynan jimgina ma'lumot yo'qotish xavfi bor joylarga qaratilgan:
 *   • bo'sh yoki qisqargan javob bazadagi haqiqiy jadvalni o'chirmasin;
 *   • `form` ustuni provider null bergani uchun yo'qolmasin;
 *   • qayta-qayta ishga tushirish dublikat qator yasamasin;
 *   • standings:compute tashqi manba statistikasini ustidan yozmasin.
 */
class StandingsCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function fakeProvider(string $name, array|\Closure $rows): SportsDataProvider
    {
        return new class($name, $rows) implements SportsDataProvider
        {
            public function __construct(private string $n, private $rows) {}

            public function name(): string
            {
                return $this->n;
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, string $season): Collection
            {
                $r = $this->rows;

                return collect($r instanceof \Closure ? $r($league, $season) : $r);
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                return collect();
            }

            public function liveScores(League $league): Collection
            {
                return collect();
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        };
    }

    private function bind(string $name, SportsDataProvider $p): void
    {
        $this->app->singleton(SportsDataManager::class, function ($app) use ($name, $p) {
            $m = new SportsDataManager($app);
            $m->extend($name, fn () => $p);

            return $m;
        });
    }

    private function row(array $o = []): StandingRow
    {
        return new StandingRow(
            externalTeamId: $o['ext'] ?? 'espn:1',
            teamName: $o['name'] ?? 'Arsenal',
            teamLogo: $o['logo'] ?? 'https://x/a.png',
            position: $o['pos'] ?? 1,
            played: $o['pl'] ?? 10,
            won: $o['w'] ?? 7,
            drawn: $o['d'] ?? 2,
            lost: $o['l'] ?? 1,
            goalsFor: $o['gf'] ?? 20,
            goalsAgainst: $o['ga'] ?? 8,
            goalDiff: $o['gd'] ?? 12,
            points: $o['pts'] ?? 23,
            form: $o['form'] ?? null,
            note: $o['note'] ?? null,
            group: $o['group'] ?? '',
        );
    }

    /* ───────── standings:sync ───────── */

    public function test_sync_yangi_jamoa_yaratib_qator_yozadi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'soccer/eng.1']);
        $this->bind('espn', $this->fakeProvider('espn', [
            $this->row(['ext' => 'espn:1', 'name' => 'Arsenal', 'pos' => 1]),
            $this->row(['ext' => 'espn:2', 'name' => 'Chelsea', 'pos' => 2, 'gd' => -3]),
        ]));

        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(2, Standing::count());
        $this->assertSame(2, Team::count());
        $a = Standing::whereHas('team', fn ($q) => $q->where('name', 'Arsenal'))->first();
        $this->assertSame('espn', $a->source);
        $this->assertSame(-3, Standing::orderByDesc('position')->first()->goal_diff);
        $this->assertNotNull($a->synced_at);
    }

    public function test_sync_mavjud_formani_null_bilan_ochirmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $team = Team::factory()->create(['external_id' => 'espn:1', 'name' => 'Arsenal']);
        Standing::create([
            'league_id' => $league->id, 'team_id' => $team->id, 'season' => '2026-2027',
            'group' => '', 'position' => 5, 'played' => 1, 'won' => 1, 'drawn' => 0, 'lost' => 0,
            'goals_for' => 1, 'goals_against' => 0, 'goal_diff' => 1, 'points' => 3,
            'form' => 'WWDLW', 'source' => 'computed', 'synced_at' => now(),
        ]);

        $this->bind('espn', $this->fakeProvider('espn', [$this->row(['form' => null])]));
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame('WWDLW', Standing::first()->form, 'form null bilan ustidan yozildi!');
        $this->assertSame(10, Standing::first()->played);
        $this->assertSame(1, Standing::count());
    }

    public function test_sync_bosh_javobda_bazaga_tegmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $team = Team::factory()->create(['external_id' => 'espn:1']);
        Standing::create([
            'league_id' => $league->id, 'team_id' => $team->id, 'season' => '2026-2027',
            'group' => '', 'position' => 1, 'points' => 99, 'source' => 'espn',
        ]);

        $this->bind('espn', $this->fakeProvider('espn', []));
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(99, Standing::first()->points);
    }

    public function test_sync_nomalum_liga_failure(): void
    {
        $this->artisan('standings:sync', ['--league' => 'yoq-bunday'])->assertExitCode(1);
    }

    public function test_sync_barcha_ligalar_yiqilsa_failure(): void
    {
        // Liga provideri 'computed' — ya'ni zaxira driverning O'ZI, tushadigan
        // joy qolmaydi va exception yuqoriga otiladi
        League::factory()->create(['provider' => 'computed']);
        $this->bind('computed', $this->fakeProvider('computed', function () {
            throw new ProviderException('manba o\'ldi', ['reason' => 'test']);
        }));

        $this->artisan('standings:sync')->assertExitCode(1);
    }

    public function test_sync_guruhli_qatorlar_dublikat_yasamaydi(): void
    {
        League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $this->bind('espn', $this->fakeProvider('espn', [
            $this->row(['ext' => 'espn:1', 'name' => 'Celtics', 'group' => 'Eastern Conference']),
            $this->row(['ext' => 'espn:2', 'name' => 'Lakers', 'group' => 'Western Conference']),
        ]));

        $this->artisan('standings:sync')->assertExitCode(0);
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(2, Standing::count(), 'ikkinchi sinxronda dublikat paydo bo\'ldi');
    }

    public function test_sync_priority_faqat_bugungi_oyinli_ligani_oladi(): void
    {
        $today = League::factory()->create(['provider' => 'espn', 'provider_code' => 'a', 'slug' => 'bugun']);
        $other = League::factory()->create(['provider' => 'espn', 'provider_code' => 'b', 'slug' => 'ertaga']);
        SportMatch::factory()->create(['league_id' => $today->id, 'kickoff_at' => now(), 'status' => 'scheduled']);

        $this->bind('espn', $this->fakeProvider('espn', [$this->row()]));
        $this->artisan('standings:sync', ['--priority' => true])->assertExitCode(0);

        $this->assertSame(1, Standing::count());
        $this->assertSame($today->id, Standing::first()->league_id);
    }

    public function test_sync_manba_logo_bermasa_royxatdagi_logo_qoyiladi(): void
    {
        config(['team_logos' => [
            'espn:1' => 'https://l/1.png', 'espn:2' => 'https://l/2.png',
            'espn:3' => 'https://l/3.png', 'espn:4' => 'https://l/4.png',
        ]]);
        League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        Team::factory()->create(['external_id' => 'espn:2', 'logo' => null]);
        Team::factory()->create(['external_id' => 'espn:3', 'logo' => 'teams/admin.png']);
        $row = fn (int $n, string $logo = '') => $this->row(['ext' => "espn:{$n}", 'name' => "Klub {$n}", 'logo' => $logo]);
        $this->bind('espn', $this->fakeProvider('espn', [$row(1), $row(2), $row(3), $row(4, 'https://espn/4.png'), $row(5)]));

        $this->artisan('standings:sync')->assertExitCode(0);

        $logos = Team::pluck('logo', 'external_id');
        $this->assertSame('https://l/1.png', $logos['espn:1'], 'yangi jamoa');
        $this->assertSame('https://l/2.png', $logos['espn:2'], 'oldin logosiz yaratilgan jamoa');
        $this->assertSame('teams/admin.png', $logos['espn:3'], 'admin yuklagan logo ustidan yozildi');
        $this->assertSame('https://espn/4.png', $logos['espn:4'], 'manba logosi ustun');
        $this->assertEmpty($logos['espn:5']);
    }

    /** Kalitlar haqiqiy manba id'lariga mos: xato yozilgani jimgina ishlamay qolardi. */
    public function test_royxatdagi_wikipedia_kalitlari_jadvaldagi_jamoalarga_mos(): void
    {
        $html = file_get_contents(base_path('tests/Fixtures/wikipedia/uzb-superliga-2026.html'));
        Http::fake(['*' => Http::response(['parse' => ['text' => $html]])]);
        $league = League::factory()->create(['provider' => 'wikipedia', 'provider_code' => 'uz:Sahifa', 'current_season' => '2026']);

        $ids = app(SportsDataManager::class)->standings($league)->pluck('externalTeamId')->all();
        $keys = array_filter(array_keys(config('team_logos')), fn ($k) => str_starts_with($k, 'wikipedia:'));

        $this->assertCount(15, $keys);
        $this->assertSame([], array_values(array_diff($keys, $ids)));
        $this->assertSame(['wikipedia:mashal'], array_values(array_diff($ids, $keys)));
    }

    /** Ishonchli (ESPN'dan olingan) to'liq qator. */
    private function trustedRow(League $league, Team $team, array $o = []): Standing
    {
        return Standing::create(array_merge([
            'league_id' => $league->id, 'team_id' => $team->id, 'season' => '2026-2027', 'group' => '',
            'position' => 1, 'played' => 18, 'won' => 12, 'drawn' => 0, 'lost' => 6,
            'goals_for' => 30, 'goals_against' => 10, 'goal_diff' => 20, 'points' => 36,
            'note' => 'Champions League', 'source' => 'espn', 'synced_at' => now()->subDay(),
        ], $o));
    }

    /** Zaxira hisob shu bitta o'yindan boshqacha jadval yasab berardi. */
    private function finishedMatch(League $league): Team
    {
        $h = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 0, 'away_score' => 1, 'status' => 'finished', 'season' => '2026-2027',
        ]);

        return $h;
    }

    public function test_sync_manba_yiqilsa_zaxira_ishonchli_jadvalni_buzmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $row = $this->trustedRow($league, $this->finishedMatch($league));
        $before = $row->fresh()->getAttributes();

        $this->bind('espn', $this->fakeProvider('espn', fn () => throw new ProviderException('HTTP 500')));

        // Yozilgan narsa yo'q — buyruq buni "muvaffaqiyat" deb yashirmasligi kerak
        $this->artisan('standings:sync')->assertExitCode(1);

        $this->assertSame(1, Standing::count());
        $this->assertSame($before, $row->fresh()->getAttributes());
    }

    public function test_sync_driver_ishlamasa_ham_zaxira_ishonchli_jadvalni_buzmaydi(): void
    {
        // provider_code bo'sh: supports() = false, forLeague() zaxirani o'zi qaytaradi
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => null]);
        $row = $this->trustedRow($league, $this->finishedMatch($league));
        $before = $row->fresh()->getAttributes();

        $this->artisan('standings:sync')->assertExitCode(1);

        $this->assertSame(1, Standing::count());
        $this->assertSame($before, $row->fresh()->getAttributes());
    }

    public function test_sync_jadval_yoq_bolsa_zaxira_toldiradi_va_oz_nomi_bilan_yozadi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $this->finishedMatch($league);
        $this->bind('espn', $this->fakeProvider('espn', fn () => throw new ProviderException('HTTP 500')));

        // Ikkinchi yurishda ham zaxira ishlashi kerak: 'computed' qator himoyalanmaydi
        $this->artisan('standings:sync')->assertExitCode(0);
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(['computed', 'computed'], Standing::pluck('source')->all());
    }

    public function test_sync_boshqa_mavsum_kelsa_jadval_qoladi_va_admin_ogohlantiriladi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $row = $this->trustedRow($league, $this->finishedMatch($league));
        $before = $row->fresh()->getAttributes();

        $this->bind('espn', $this->fakeProvider('espn',
            fn () => throw SeasonMismatchException::make('2026-2027', '2027-2028')));

        // Buyruq kuniga o'nlab marta ishlaydi, xabar esa bitta bo'lsin
        $this->mock(AlertService::class)->shouldReceive('send')->once();
        $this->artisan('standings:sync')->assertExitCode(0);
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(1, Standing::count());
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame('2027-2028', $league->pendingSeason());

        $league->update(['current_season' => '2027-2028']);
        $this->assertNull($league->pendingSeason());
    }

    public function test_sync_manba_eski_mavsumda_bolsa_ogohlantirmaydi(): void
    {
        $league = League::factory()->create([
            'provider' => 'espn', 'provider_code' => 'c', 'current_season' => '2027-2028',
        ]);
        $this->bind('espn', $this->fakeProvider('espn',
            fn () => throw SeasonMismatchException::make('2027-2028', '2026-2027')));
        $this->mock(AlertService::class)->shouldNotReceive('send');

        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(0, Standing::count());
        $this->assertNull($league->pendingSeason());
    }

    /* ───────── standings:compute ───────── */

    public function test_compute_oz_matchlaridan_jadval_yasaydi(): void
    {
        $league = League::factory()->create(['provider' => 'computed']);
        $h = Team::factory()->create(['name' => 'Home FC', 'sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['name' => 'Away FC', 'sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 2, 'away_score' => 1,
            'status' => 'finished', 'season' => '2026-2027',
        ]);

        $this->artisan('standings:compute')->assertExitCode(0);

        $this->assertSame(2, Standing::count());
        $win = Standing::where('team_id', $h->id)->first();
        $this->assertSame('computed', $win->source);
        $this->assertSame(3, $win->points);
        $this->assertSame('W', $win->form);
        $this->assertSame(1, $win->position);
    }

    public function test_compute_toldirish_rejimi_espn_qatorini_buzmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $h = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 2, 'away_score' => 1,
            'status' => 'finished', 'season' => '2026-2027',
        ]);
        Standing::create([
            'league_id' => $league->id, 'team_id' => $h->id, 'season' => '2026-2027',
            'group' => 'Eastern Conference', 'position' => 4, 'played' => 30, 'won' => 20,
            'drawn' => 0, 'lost' => 10, 'goals_for' => 90, 'goals_against' => 70,
            'goal_diff' => 20, 'points' => 60, 'form' => null, 'note' => 'Playoff',
            'source' => 'espn', 'synced_at' => now(),
        ]);

        $this->artisan('standings:compute')->assertExitCode(0);

        $row = Standing::where('team_id', $h->id)->first();
        $this->assertSame('W', $row->form, 'form to\'ldirilmadi');
        $this->assertSame(30, $row->played, 'ESPN statistikasi ustidan yozildi!');
        $this->assertSame(60, $row->points);
        $this->assertSame(4, $row->position);
        $this->assertSame('espn', $row->source);
        $this->assertSame('Playoff', $row->note);
        $this->assertSame('Eastern Conference', $row->group);
        // Bazada bo'lmagan jamoa uchun yangi qator qo'shiladi
        $this->assertSame(2, Standing::count());
    }

    public function test_compute_force_qayta_yozadi_lekin_notega_tegmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $h = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 2, 'away_score' => 1,
            'status' => 'finished', 'season' => '2026-2027',
        ]);
        Standing::create([
            'league_id' => $league->id, 'team_id' => $h->id, 'season' => '2026-2027',
            'group' => '', 'position' => 4, 'played' => 30, 'won' => 20, 'drawn' => 0,
            'lost' => 10, 'goals_for' => 90, 'goals_against' => 70, 'goal_diff' => 20,
            'points' => 60, 'form' => null, 'note' => 'Playoff', 'source' => 'espn',
        ]);

        $this->artisan('standings:compute', ['--force' => true])->assertExitCode(0);

        $row = Standing::where('team_id', $h->id)->first();
        $this->assertSame(1, $row->played, '--force statistikani almashtirmadi');
        $this->assertSame(3, $row->points);
        $this->assertSame('computed', $row->source);
        $this->assertSame('Playoff', $row->note, 'note tegilmasligi kerak edi');
        $this->assertSame(1, $row->position);
    }

    public function test_compute_oyin_yoq_bolsa_otkazadi(): void
    {
        League::factory()->create(['provider' => 'computed']);
        $this->artisan('standings:compute')->assertExitCode(0);
        $this->assertSame(0, Standing::count());
    }

    public function test_sync_aniq_cache_kalitlarini_tozalaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c', 'slug' => 'epl']);
        Cache::put('standings.index', 'eski', 600);
        Cache::put('standings.epl.2026-2027', 'eski', 600);

        $this->bind('espn', $this->fakeProvider('espn', [$this->row()]));
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertNull(Cache::get('standings.index'));
        $this->assertNull(Cache::get('standings.epl.2026-2027'));
    }

    public function test_compute_aniq_cache_kalitlarini_tozalaydi(): void
    {
        $league = League::factory()->create(['provider' => 'computed', 'slug' => 'epl']);
        $h = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 2, 'away_score' => 1,
            'status' => 'finished', 'season' => '2026-2027',
        ]);
        Cache::put('standings.index', 'eski', 600);
        Cache::put('standings.epl.2026-2027', 'eski', 600);

        $this->artisan('standings:compute')->assertExitCode(0);

        $this->assertNull(Cache::get('standings.index'));
        $this->assertNull(Cache::get('standings.epl.2026-2027'));
    }

    public function test_sync_guruh_nomi_ozgarsa_eski_qator_tozalanadi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        $t1 = Team::factory()->create(['external_id' => 'espn:1']);
        $t2 = Team::factory()->create(['external_id' => 'espn:2']);
        foreach ([$t1, $t2] as $i => $t) {
            Standing::create([
                'league_id' => $league->id, 'team_id' => $t->id, 'season' => '2026-2027',
                'group' => '', 'position' => $i + 1, 'points' => 10, 'source' => 'espn',
            ]);
        }

        // Endi provider guruh nomi bilan qaytaradi
        $this->bind('espn', $this->fakeProvider('espn', [
            $this->row(['ext' => 'espn:1', 'group' => 'Group A', 'pos' => 1]),
            $this->row(['ext' => 'espn:2', 'group' => 'Group A', 'pos' => 2]),
        ]));
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(2, Standing::count(), 'eski group="" qatorlari tozalanmadi');
        $this->assertSame(0, Standing::where('group', '')->count());
    }

    public function test_sync_javob_qisqarsa_eski_qatorni_ochirmaydi(): void
    {
        $league = League::factory()->create(['provider' => 'espn', 'provider_code' => 'c']);
        foreach ([1, 2, 3] as $i) {
            Standing::create([
                'league_id' => $league->id,
                'team_id' => Team::factory()->create(['external_id' => "espn:{$i}"])->id,
                'season' => '2026-2027', 'group' => '', 'position' => $i,
                'points' => 10, 'source' => 'espn',
            ]);
        }

        // Provider faqat bittasini qaytardi — qisman javob
        $this->bind('espn', $this->fakeProvider('espn', [$this->row(['ext' => 'espn:1'])]));
        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame(3, Standing::count(), 'qisman javobda eski qatorlar o\'chirildi!');
    }

    public function test_compute_ikki_marta_ishlasa_dublikat_yasamaydi(): void
    {
        $league = League::factory()->create(['provider' => 'computed']);
        $h = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        $a = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        SportMatch::factory()->create([
            'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'home_score' => 2, 'away_score' => 1,
            'status' => 'finished', 'season' => '2026-2027',
        ]);

        $this->artisan('standings:compute')->assertExitCode(0);
        $this->artisan('standings:compute')->assertExitCode(0);

        $this->assertSame(2, Standing::count());
    }
}
