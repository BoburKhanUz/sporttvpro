<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * matches:fetch — provider qatlami orqali o'yin jadvali va jonli hisob.
 * Tarmoqqa chiqmaydi: provider soxta driver bilan almashtiriladi.
 */
class FetchMatchesTest extends TestCase
{
    use RefreshDatabase;

    private SportsCategory $football;

    private League $league;

    protected function setUp(): void
    {
        parent::setUp();

        $this->football = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        $this->league = League::create([
            'sports_category_id' => $this->football->id,
            'name' => 'Premier League',
            'slug' => 'premier-league',
            'current_season' => '2026-2027',
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
            'is_active' => true,
        ]);
    }

    /** @param  array<int, FixtureData>  $fixtures */
    private function fakeProvider(array $fixtures, array $live = []): void
    {
        $provider = new class($fixtures, $live) implements SportsDataProvider
        {
            public function __construct(private array $fixtures, private array $live) {}

            public function name(): string
            {
                return 'espn';
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, string $season): Collection
            {
                return collect();
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                return collect($this->fixtures);
            }

            public function liveScores(League $league): Collection
            {
                return collect($this->live);
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        };

        $manager = $this->app->make(SportsDataManager::class);
        $manager->extend('espn', fn () => $provider);
        $manager->forgetDrivers();
        $manager->extend('espn', fn () => $provider);
    }

    private function fixture(array $overrides = []): FixtureData
    {
        return new FixtureData(
            externalId: $overrides['externalId'] ?? 'espn:401878737',
            homeTeamName: $overrides['homeTeamName'] ?? 'Arsenal',
            awayTeamName: $overrides['awayTeamName'] ?? 'Chelsea',
            homeTeamLogo: $overrides['homeTeamLogo'] ?? 'https://cdn.espn.com/arsenal.png',
            awayTeamLogo: $overrides['awayTeamLogo'] ?? null,
            kickoffAt: $overrides['kickoffAt'] ?? Carbon::parse('2026-12-26 15:00', 'UTC'),
            status: $overrides['status'] ?? FixtureData::STATUS_SCHEDULED,
            homeScore: $overrides['homeScore'] ?? null,
            awayScore: $overrides['awayScore'] ?? null,
            minute: $overrides['minute'] ?? null,
            league: $overrides['league'] ?? 'English Premier League',
            round: $overrides['round'] ?? 'Matchday 18',
            venue: $overrides['venue'] ?? 'Emirates Stadium',
            season: $overrides['season'] ?? '2026-2027',
        );
    }

    /* ──────────────────────────── fixture ──────────────────────────── */

    public function test_fixture_yozuv_yaratadi_va_fk_larni_toldiradi(): void
    {
        $this->fakeProvider([$this->fixture()]);

        $this->assertSame(0, Artisan::call('matches:fetch', ['--league' => 'premier-league']));

        $match = SportMatch::sole();
        $this->assertSame('espn:401878737', $match->external_id);
        $this->assertSame('espn', $match->external_source);
        $this->assertSame($this->league->id, $match->league_id);
        $this->assertSame($this->football->id, $match->sports_category_id);
        $this->assertNotNull($match->home_team_id, 'home_team_id bog\'lanmadi');
        $this->assertNotNull($match->away_team_id, 'away_team_id bog\'lanmadi');
        $this->assertSame('Matchday 18', $match->round);
        $this->assertSame('2026-2027', $match->season);
    }

    /**
     * Pley-off juftligi hali noma'lum: ESPN "TBD" beradi. Jamoa yaratilmaydi,
     * lekin o'yin saqlanadi va juftlik aniqlangach o'sha yozuv to'ldiriladi.
     */
    public function test_nomalum_jamoa_tbd_bolib_saqlanadi_keyin_toldiriladi(): void
    {
        $this->fakeProvider([$this->fixture(['homeTeamName' => 'TBD', 'homeTeamLogo' => null])]);
        $this->assertSame(0, Artisan::call('matches:fetch', ['--league' => 'premier-league']));

        $match = SportMatch::with(['homeTeam', 'awayTeam'])->sole();
        $this->assertSame(['TBD', 'Chelsea'], [$match->displayHomeTeam(), $match->displayAwayTeam()]);
        $this->assertSame('tbd-vs-chelsea-live-stream', $match->slug);
        $this->assertSame(1, Team::count());

        $this->fakeProvider([$this->fixture()]);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $match = SportMatch::with('homeTeam')->sole();
        $this->assertSame('Arsenal', $match->displayHomeTeam());
    }

    /** DTO bazada yo'q ustun bersa butun import SQL xatosi bilan to'xtardi. */
    public function test_dto_faqat_mavjud_ustunlarni_beradi(): void
    {
        $columns = Schema::getColumnListing('matches');
        $fixture = $this->fixture();

        $this->assertSame([], array_diff(array_keys($fixture->toArray() + $fixture->toLiveArray()), $columns));
    }

    public function test_eski_sportsdb_yozuvi_bilan_toqnashmaydi(): void
    {
        $old = SportMatch::create([
            'external_id' => 'sportsdb_12345',
            'external_source' => 'thesportsdb',
            'sports_category_id' => $this->football->id,
            'home_team_id' => Team::factory()->named('Arsenal')->create(['sports_category_id' => $this->football->id])->id,
            'away_team_id' => Team::factory()->named('Chelsea')->create(['sports_category_id' => $this->football->id])->id,
            'kickoff_at' => now()->addDay(), 'status' => 'scheduled',
        ]);

        $this->fakeProvider([$this->fixture()]);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertSame(2, SportMatch::count(), 'eski yozuv ustidan yozildi yoki o\'chdi');
        $this->assertSame('sportsdb_12345', $old->refresh()->external_id);
    }

    public function test_ikki_marta_ishlasa_dublikat_yasamaydi(): void
    {
        $this->fakeProvider([$this->fixture()]);

        Artisan::call('matches:fetch', ['--league' => 'premier-league']);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertSame(1, SportMatch::count());
        $this->assertSame(1, Team::where('name', 'Arsenal')->count());
    }

    public function test_null_qiymat_mavjud_maydonni_ochirmaydi(): void
    {
        $this->fakeProvider([$this->fixture(['homeScore' => 2, 'awayScore' => 1, 'status' => FixtureData::STATUS_FINISHED])]);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertSame(2, SportMatch::sole()->home_score);

        // Keyingi so'rovda manba hisobni bermadi — mavjud qiymat saqlanishi kerak
        $this->fakeProvider([$this->fixture(['homeScore' => null, 'awayScore' => null])]);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $match = SportMatch::sole();
        $this->assertSame(2, $match->home_score, 'null hisob mavjud qiymatni o\'chirdi');
        $this->assertSame(1, $match->away_score);
    }

    public function test_tbd_jamoa_nomi_uchun_jamoa_yaratilmaydi(): void
    {
        $this->fakeProvider([$this->fixture(['homeTeamName' => 'TBD', 'awayTeamName' => 'TBD'])]);

        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertSame(0, Team::count(), 'TBD uchun jamoa yaratildi');
        $this->assertNull(SportMatch::sole()->home_team_id);
    }

    public function test_dry_run_bazaga_tegmaydi(): void
    {
        $this->fakeProvider([$this->fixture()]);

        Artisan::call('matches:fetch', ['--league' => 'premier-league', '--dry-run' => true]);

        $this->assertSame(0, SportMatch::count());
        $this->assertSame(0, Team::count());
    }

    public function test_nomalum_liga_failure(): void
    {
        $this->fakeProvider([$this->fixture()]);

        $this->assertSame(1, Artisan::call('matches:fetch', ['--league' => 'yoq-bunday-liga']));
    }

    public function test_provider_yiqilsa_failure(): void
    {
        $provider = new class implements SportsDataProvider
        {
            public function name(): string
            {
                return 'espn';
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, string $season): Collection
            {
                return collect();
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                throw new ProviderException('manba yiqildi');
            }

            public function liveScores(League $league): Collection
            {
                throw new ProviderException('manba yiqildi');
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        };

        $manager = $this->app->make(SportsDataManager::class);
        $manager->forgetDrivers();
        $manager->extend('espn', fn () => $provider);
        $manager->extend('computed', fn () => $provider);

        $this->assertSame(
            1,
            Artisan::call('matches:fetch', ['--league' => 'premier-league']),
            'barcha liga yiqilganda FAILURE qaytmadi',
        );
    }

    /** Observer ishga tushishi kerak — mass update() emas, save() ishlatilgani uchun. */
    public function test_yozuv_saqlanganda_cache_tozalanadi(): void
    {
        Cache::put('home.matches', 'eski', 600);

        $this->fakeProvider([$this->fixture()]);
        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertNull(Cache::get('home.matches'), 'SitemapCacheObserver ishga tushmadi');
    }

    /* ──────────────────────────── jonli hisob ──────────────────────── */

    public function test_scores_mavjud_yozuvni_yangilaydi(): void
    {
        $match = SportMatch::create([
            'external_id' => 'espn:401878737',
            'external_source' => 'espn',
            'league_id' => $this->league->id,
            'sports_category_id' => $this->football->id,
            'home_team_id' => Team::factory()->named('Arsenal')->create(['sports_category_id' => $this->football->id])->id,
            'away_team_id' => Team::factory()->named('Chelsea')->create(['sports_category_id' => $this->football->id])->id,
            'kickoff_at' => now()->subMinutes(30), 'status' => 'scheduled',
        ]);

        $this->fakeProvider([], [$this->fixture([
            'status' => FixtureData::STATUS_LIVE, 'homeScore' => 1, 'awayScore' => 0, 'minute' => 34,
        ])]);

        Artisan::call('matches:fetch', ['--scores' => true]);

        $match->refresh();
        $this->assertSame('live', $match->status);
        $this->assertSame(1, $match->home_score);
        $this->assertSame(34, $match->minute);
    }

    public function test_scores_yangi_yozuv_yaratmaydi(): void
    {
        $this->fakeProvider([], [$this->fixture()]);

        Artisan::call('matches:fetch', ['--scores' => true, '--all' => true]);

        $this->assertSame(0, SportMatch::count(), 'jonli rejim yangi yozuv yaratdi');
    }

    /**
     * Rate-limit optimizatsiyasi: bugun o'yini yo'q bo'lsa provider umuman
     * chaqirilmaydi (16 liga x har 5 daqiqa = kuniga ~4600 bekor so'rov).
     */
    public function test_scores_bugun_oyin_yoq_bolsa_sorov_yubormaydi(): void
    {
        $this->fakeProvider([], [$this->fixture()]);

        $this->assertSame(0, Artisan::call('matches:fetch', ['--scores' => true]));
        $this->assertStringContainsString('o\'yini bor liga yo\'q', Artisan::output());
    }

    public function test_scores_all_bayrogi_filtrni_ochiradi(): void
    {
        SportMatch::create([
            'external_id' => 'espn:401878737',
            'league_id' => $this->league->id,
            'sports_category_id' => $this->football->id,
            'home_team_id' => Team::factory()->named('Arsenal')->create(['sports_category_id' => $this->football->id])->id,
            'away_team_id' => Team::factory()->named('Chelsea')->create(['sports_category_id' => $this->football->id])->id,
            'kickoff_at' => now()->addMonths(2), 'status' => 'scheduled',
        ]);

        $this->fakeProvider([], [$this->fixture(['status' => FixtureData::STATUS_FINISHED, 'homeScore' => 3, 'awayScore' => 0])]);

        Artisan::call('matches:fetch', ['--scores' => true, '--all' => true]);

        $this->assertSame(3, SportMatch::sole()->home_score, '--all filtrni ochmadi');
    }

    /** Artisan buyruq nusxasini qayta ishlatadi — holat tozalanishi shart. */
    public function test_dry_run_dan_keyin_haqiqiy_run_ishlaydi(): void
    {
        $this->fakeProvider([$this->fixture()]);

        Artisan::call('matches:fetch', ['--league' => 'premier-league', '--dry-run' => true]);
        $this->assertSame(0, SportMatch::count());

        Artisan::call('matches:fetch', ['--league' => 'premier-league']);

        $this->assertSame(1, SportMatch::count(), 'dry-run dan keyingi haqiqiy run hech narsa yozmadi');
    }
}
