<?php

namespace Tests\Feature;

use App\Console\Commands\SplitMatchScoresCommand;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Faza 2.4 backfill buyruqlari: teams:backfill va matches:split-scores.
 */
class BackfillCommandsTest extends TestCase
{
    use RefreshDatabase;

    private SportsCategory $football;

    protected function setUp(): void
    {
        parent::setUp();

        $this->football = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);
    }

    private function match(array $attributes = []): SportMatch
    {
        return SportMatch::create(array_merge([
            'sports_category_id' => $this->football->id,
            'home_team' => 'Arsenal',
            'away_team' => 'Chelsea',
            'kickoff_at' => now()->subDays(2),
            'status' => 'finished',
        ], $attributes));
    }

    private function league(string $name, string $slug): League
    {
        return League::create([
            'sports_category_id' => $this->football->id,
            'name' => $name,
            'slug' => $slug,
            'current_season' => '2026-2027',
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
        ]);
    }

    /* ───────────────────────── teams:backfill ───────────────────────── */

    public function test_jamoa_nomlari_fk_ga_boglanadi(): void
    {
        $match = $this->match();

        $this->assertSame(0, Artisan::call('teams:backfill'));

        $match->refresh();
        $this->assertNotNull($match->home_team_id, 'home_team_id bog\'lanmadi');
        $this->assertNotNull($match->away_team_id, 'away_team_id bog\'lanmadi');
        $this->assertSame('Arsenal', Team::find($match->home_team_id)?->name);
    }

    public function test_nom_variantlari_bitta_jamoaga_boglanadi(): void
    {
        $a = $this->match(['home_team' => 'Arsenal', 'away_team' => 'Chelsea']);
        $b = $this->match(['home_team' => 'Arsenal FC', 'away_team' => 'Liverpool']);
        $c = $this->match(['home_team' => 'Brighton & Hove Albion', 'away_team' => 'Everton']);
        $d = $this->match(['home_team' => 'Brighton and Hove Albion', 'away_team' => 'Fulham']);

        Artisan::call('teams:backfill');

        $this->assertSame(
            $a->refresh()->home_team_id,
            $b->refresh()->home_team_id,
            '"Arsenal" va "Arsenal FC" turli jamoaga bog\'landi',
        );
        $this->assertSame(
            $c->refresh()->home_team_id,
            $d->refresh()->home_team_id,
            '"&" va "and" variantlari turli jamoaga bog\'landi',
        );
        $this->assertNotNull($a->home_team_id);
    }

    public function test_dry_run_bazaga_tegmaydi(): void
    {
        $match = $this->match();

        Artisan::call('teams:backfill', ['--dry-run' => true]);

        $this->assertSame(0, Team::count(), 'dry-run jamoa yaratdi');
        $this->assertNull($match->refresh()->home_team_id, 'dry-run FK yozdi');
    }

    /**
     * REGRESSIYA — jonli sinovda topilgan xato (2026-12-22).
     *
     * Artisan buyruq nusxasini konteynerdan qayta ishlatadi. Avval holat
     * tozalanmas edi, shuning uchun --dry-run dan keyingi HAQIQIY run
     * saqlanmagan (exists=false) modellarni teamCache dan qaytarib
     * hech narsa yaratmasdi — buyruq esa exit 0 va "10 ta jamoa yaratildi"
     * deb YOLG'ON hisobot berardi.
     */
    public function test_dry_run_dan_keyin_haqiqiy_run_ishlaydi(): void
    {
        $match = $this->match();

        Artisan::call('teams:backfill', ['--dry-run' => true]);
        $this->assertSame(0, Team::count());

        Artisan::call('teams:backfill');

        $this->assertGreaterThan(0, Team::count(), 'dry-run dan keyingi haqiqiy run hech narsa yaratmadi');
        $this->assertNotNull(
            $match->refresh()->home_team_id,
            'dry-run dan keyingi haqiqiy run FK ni bog\'lamadi — holat tozalanmagan',
        );
    }

    public function test_ikki_marta_ishlasa_dublikat_yasamaydi(): void
    {
        $this->match();

        Artisan::call('teams:backfill');
        $afterFirst = Team::count();

        Artisan::call('teams:backfill');

        $this->assertSame($afterFirst, Team::count(), 'ikkinchi run dublikat jamoa yaratdi');
    }

    public function test_liga_nomi_league_id_ga_boglanadi(): void
    {
        $league = $this->league('Premier League', 'premier-league');
        $match = $this->match(['league' => 'Premier League']);

        Artisan::call('teams:backfill');

        $this->assertSame($league->id, $match->refresh()->league_id);
    }

    public function test_notanish_liga_uchun_yangi_liga_yaratilmaydi(): void
    {
        $match = $this->match(['league' => 'Butunlay Noma\'lum Ligasi']);

        Artisan::call('teams:backfill');

        $this->assertSame(0, League::count(), 'backfill yangi liga yaratdi — LeaguesSeeder javobgar');
        $this->assertNull($match->refresh()->league_id);
    }

    /* ────────────────────── matches:split-scores ────────────────────── */

    public static function scoreProvider(): array
    {
        return [
            'oddiy tire' => ['2-1', 2, 1],
            'probelli tire' => ['2 - 1', 2, 1],
            'ikki nuqta' => ['3:0', 3, 0],
            'en dash' => ["2 \u{2013} 2", 2, 2],
            'em dash' => ["4 \u{2014} 1", 4, 1],
            'unicode minus' => ["5\u{2212}3", 5, 3],
            'qavsli izoh' => ['3 - 2 (AET)', 3, 2],
            'ikki xonali' => ['10-7', 10, 7],
            'nol-nol' => ['0-0', 0, 0],
        ];
    }

    #[DataProvider('scoreProvider')]
    public function test_hisob_formatlari_ajratiladi(string $raw, int $home, int $away): void
    {
        $this->assertSame([$home, $away], SplitMatchScoresCommand::parseScore($raw));
    }

    public static function unparsableProvider(): array
    {
        return [[''], ['—'], ['vs'], ['TBD'], ['? - ?'], ['   ']];
    }

    #[DataProvider('unparsableProvider')]
    public function test_tanilmagan_format_null_qaytaradi(string $raw): void
    {
        $this->assertNull(SplitMatchScoresCommand::parseScore($raw));
    }

    public function test_split_scores_ustunlarni_toldiradi(): void
    {
        $match = $this->match(['score' => '2-1']);

        $this->assertSame(0, Artisan::call('matches:split-scores'));

        $match->refresh();
        $this->assertSame(2, $match->home_score);
        $this->assertSame(1, $match->away_score);
        $this->assertSame('2-1', $match->score, 'eski score matn ustuni o\'chirildi');
    }

    public function test_split_scores_mavjud_qiymatni_ustidan_yozmaydi(): void
    {
        $match = $this->match(['score' => '2-1', 'home_score' => 9, 'away_score' => null]);

        Artisan::call('matches:split-scores');

        $match->refresh();
        $this->assertSame(9, $match->home_score, 'mavjud home_score ustidan yozildi');
        $this->assertSame(1, $match->away_score, 'bo\'sh away_score to\'ldirilmadi');
    }

    public function test_split_scores_tanilmagan_formatni_otkazadi(): void
    {
        $match = $this->match(['score' => 'TBD']);

        $this->assertSame(0, Artisan::call('matches:split-scores'), 'tanilmagan format FAILURE berdi');

        $this->assertNull($match->refresh()->home_score);
    }

    public function test_split_scores_dry_run_bazaga_tegmaydi(): void
    {
        $match = $this->match(['score' => '2-1']);

        Artisan::call('matches:split-scores', ['--dry-run' => true]);

        $this->assertNull($match->refresh()->home_score, 'dry-run bazaga yozdi');
    }

    /** teams:backfill dagi bilan bir xil regressiya — holat tozalanishi. */
    public function test_split_scores_dry_run_dan_keyin_ishlaydi(): void
    {
        $match = $this->match(['score' => '2-1']);

        Artisan::call('matches:split-scores', ['--dry-run' => true]);
        Artisan::call('matches:split-scores');

        $this->assertSame(2, $match->refresh()->home_score, 'dry-run dan keyingi run ishlamadi');
    }
}
