<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\MatchDetail;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Faza 4 — o'yin tafsilotlari (sostav, forma, H2H).
 */
class MatchDetailsTest extends TestCase
{
    use RefreshDatabase;

    private League $league;

    protected function setUp(): void
    {
        parent::setUp();

        $football = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        $this->league = League::create([
            'sports_category_id' => $football->id,
            'name' => 'Premier League', 'slug' => 'premier-league',
            'current_season' => '2026-2027',
            'provider' => 'espn', 'provider_code' => 'soccer/eng.1',
            'is_active' => true,
        ]);
    }

    private function match(array $attributes = []): SportMatch
    {
        return SportMatch::create(array_merge([
            'external_id' => 'espn:401878737',
            'external_source' => 'espn',
            'league_id' => $this->league->id,
            'sports_category_id' => $this->league->sports_category_id,
            'home_team_id' => Team::firstOrCreate(['name' => 'Aston Villa'])->id,
            'away_team_id' => Team::firstOrCreate(['name' => 'Leeds United'])->id,
            'kickoff_at' => now()->addHours(2),
            'status' => 'scheduled',
        ], $attributes));
    }

    private function fakeProvider(?MatchDetailData $detail): void
    {
        $provider = new class($detail) implements SportsDataProvider
        {
            public int $calls = 0;

            public function __construct(private ?MatchDetailData $detail) {}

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
                return collect();
            }

            public function liveScores(League $league): Collection
            {
                return collect();
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                $this->calls++;

                return $this->detail;
            }
        };

        $manager = $this->app->make(SportsDataManager::class);
        $manager->forgetDrivers();
        $manager->extend('espn', fn () => $provider);

        $this->provider = $provider;
    }

    private object $provider;

    /** ESPN'ning haqiqiy javob tuzilishi (jonli tekshirilgan 2026-12-22). */
    private function realisticDetail(bool $withPlayers = false): MatchDetailData
    {
        return new MatchDetailData(
            lineups: [
                ['homeAway' => 'home', 'team' => ['displayName' => 'Aston Villa']]
                + ($withPlayers ? ['roster' => [['athlete' => ['displayName' => 'Ollie Watkins']]]] : []),
                ['homeAway' => 'away', 'team' => ['displayName' => 'Leeds United']],
            ],
            lastFiveGames: [
                ['team' => ['displayName' => 'Aston Villa'], 'events' => [
                    ['gameResult' => 'W', 'score' => '2-1', 'opponent' => ['displayName' => 'Everton']],
                    ['gameResult' => 'D', 'score' => '3-3', 'opponent' => ['displayName' => 'Crystal Palace']],
                ]],
            ],
            h2h: [[
                'summary' => 'AVL leads series 3-0-2',
                'seriesScore' => '3-2-0',
                'events' => [
                    ['date' => '2026-02-21T15:00:00Z', 'competitors' => [
                        ['homeAway' => 'home', 'score' => '1', 'team' => ['displayName' => 'Aston Villa']],
                        ['homeAway' => 'away', 'score' => '1', 'team' => ['displayName' => 'Leeds United']],
                    ]],
                ],
            ]],
        );
    }

    /* ─────────────────────────── DTO ─────────────────────────── */

    /**
     * ESPN kelajakdagi o'yinda ham `rosters` qaytaradi — har jamoa uchun
     * bittadan element, lekin `roster` kaliti BO'LMAYDI. Sodda `!== []`
     * tekshiruvi tufayli sahifada bo'sh sostav bloki chiqardi.
     */
    public function test_oyinchisiz_sostav_has_lineups_false_qaytaradi(): void
    {
        $this->assertFalse(
            $this->realisticDetail(withPlayers: false)->hasLineups(),
            'o\'yinchisiz "jamoa qobig\'i" sostav deb hisoblandi',
        );
    }

    public function test_oyinchi_bor_sostav_true_qaytaradi(): void
    {
        $this->assertTrue($this->realisticDetail(withPlayers: true)->hasLineups());
    }

    public function test_is_empty_oyinchisiz_sostavni_tola_deb_hisoblamaydi(): void
    {
        $onlyEmptyRosters = new MatchDetailData(lineups: [
            ['team' => ['displayName' => 'Aston Villa']],
            ['team' => ['displayName' => 'Leeds United']],
        ]);

        $this->assertTrue($onlyEmptyRosters->isEmpty(), 'bo\'sh sostav "to\'la" deb hisoblandi');
    }

    public function test_h2h_va_forma_bayroqlari(): void
    {
        $detail = $this->realisticDetail();

        $this->assertTrue($detail->hasH2h());
        $this->assertTrue($detail->hasForm());
        $this->assertFalse($detail->hasEvents());
        $this->assertFalse($detail->isEmpty());
    }

    public function test_h2h_to_array_va_from_array_aylanishida_saqlanadi(): void
    {
        $original = $this->realisticDetail();
        $restored = MatchDetailData::fromArray($original->toArray());

        $this->assertSame($original->h2h, $restored->h2h, 'h2h aylanishda yo\'qoldi');
        $this->assertSame($original->lastFiveGames, $restored->lastFiveGames);
    }

    /* ────────────────────── matches:sync-details ────────────────────── */

    public function test_tafsilot_bazaga_saqlanadi(): void
    {
        $match = $this->match();
        $this->fakeProvider($this->realisticDetail());

        $this->assertSame(0, Artisan::call('matches:sync-details'));

        $detail = MatchDetail::sole();
        $this->assertSame($match->id, $detail->match_id);
        $this->assertSame('espn', $detail->source);
        $this->assertNotNull($detail->synced_at);
        $this->assertSame('AVL leads series 3-0-2', $detail->h2h[0]['summary']);
    }

    public function test_bazadan_oqilgan_tafsilot_dto_ga_aylanadi(): void
    {
        $this->match();
        $this->fakeProvider($this->realisticDetail());
        Artisan::call('matches:sync-details');

        $data = MatchDetail::sole()->toData();

        $this->assertTrue($data->hasH2h());
        $this->assertTrue($data->hasForm());
        $this->assertSame('AVL leads series 3-0-2', $data->h2h[0]['summary']);
    }

    public function test_ikki_marta_ishlasa_dublikat_yasamaydi(): void
    {
        $this->match();
        $this->fakeProvider($this->realisticDetail());

        Artisan::call('matches:sync-details', ['--force' => true]);
        Artisan::call('matches:sync-details', ['--force' => true]);

        $this->assertSame(1, MatchDetail::count());
    }

    /** Yangi tafsilot darhol ko'rinishi uchun sahifa cache'i tozalanishi kerak. */
    public function test_sync_sahifa_cache_ini_tozalaydi(): void
    {
        $match = $this->match();
        Cache::put("match.detail.{$match->id}", 'eski', 600);

        $this->fakeProvider($this->realisticDetail());
        Artisan::call('matches:sync-details');

        $this->assertNull(Cache::get("match.detail.{$match->id}"));
    }

    /**
     * Bloklar bo'sh bo'lishi XATO EMAS — ESPN sostavni kikoffga ~1 soat
     * qolganda beradi. Lekin synced_at baribir yangilanishi kerak, aks holda
     * buyruq o'sha o'yinni har safar qayta so'rardi.
     */
    public function test_bosh_bloklar_xato_emas_lekin_synced_at_yangilanadi(): void
    {
        $this->match();
        $this->fakeProvider(new MatchDetailData);

        $this->assertSame(0, Artisan::call('matches:sync-details'));

        $detail = MatchDetail::sole();
        $this->assertNotNull($detail->synced_at, 'bo\'sh blokda synced_at yozilmadi');
        $this->assertTrue($detail->toData()->isEmpty());
    }

    public function test_provider_null_qaytarsa_yozuv_yaratilmaydi(): void
    {
        $this->match();
        $this->fakeProvider(null);

        $this->assertSame(0, Artisan::call('matches:sync-details'));

        $this->assertSame(0, MatchDetail::count());
    }

    /** Qamrov tor bo'lishi kerak — aks holda minglab bekor tashqi so'rov. */
    public function test_uzoq_kelajakdagi_oyin_sorovga_tushmaydi(): void
    {
        $this->match(['kickoff_at' => now()->addMonths(2)]);
        $this->fakeProvider($this->realisticDetail());

        Artisan::call('matches:sync-details');

        $this->assertSame(0, MatchDetail::count(), 'uzoq kelajakdagi o\'yin so\'raldi');
        $this->assertSame(0, $this->provider->calls);
    }

    public function test_live_bayrogi_faqat_jonli_oyinlarni_oladi(): void
    {
        $this->match(['status' => 'scheduled', 'kickoff_at' => now()->addHour()]);
        $live = $this->match([
            'external_id' => 'espn:999', 'status' => 'live', 'kickoff_at' => now()->subMinutes(20),
        ]);

        $this->fakeProvider($this->realisticDetail());
        Artisan::call('matches:sync-details', ['--live' => true]);

        $this->assertSame(1, MatchDetail::count());
        $this->assertSame($live->id, MatchDetail::sole()->match_id);
    }

    public function test_stale_bolmagan_tafsilot_qayta_sorallmaydi(): void
    {
        $this->match();
        $this->fakeProvider($this->realisticDetail());

        Artisan::call('matches:sync-details');
        $callsAfterFirst = $this->provider->calls;

        Artisan::call('matches:sync-details');

        $this->assertSame($callsAfterFirst, $this->provider->calls, 'yangi tafsilot qayta so\'raldi');
    }

    public function test_nomalum_oyin_failure(): void
    {
        $this->fakeProvider($this->realisticDetail());

        $this->assertSame(1, Artisan::call('matches:sync-details', ['--match' => 'yoq-bunday']));
    }

    public function test_limit_sorovlar_sonini_cheklaydi(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->match(['external_id' => "espn:{$i}", 'kickoff_at' => now()->addHour()]);
        }

        $this->fakeProvider($this->realisticDetail());
        Artisan::call('matches:sync-details', ['--limit' => 2]);

        $this->assertSame(2, MatchDetail::count());
    }
}
