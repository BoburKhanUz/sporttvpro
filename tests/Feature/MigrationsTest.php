<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Faza 2 — ma'lumot modeli migratsiyalari haqiqatan o'tishini va kutilgan
 * sxemani yaratishini tasdiqlaydi.
 */
class MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_yangi_jadvallar_yaratiladi(): void
    {
        $this->assertTrue(Schema::hasTable('leagues'), 'leagues jadvali yo\'q');
        $this->assertTrue(Schema::hasTable('teams'), 'teams jadvali yo\'q');
        $this->assertTrue(Schema::hasTable('standings'), 'standings jadvali yo\'q');
    }

    public function test_matches_jadvaliga_relation_ustunlari_qoshildi(): void
    {
        foreach (['league_id', 'home_team_id', 'away_team_id', 'home_score', 'away_score', 'season', 'round', 'minute'] as $col) {
            $this->assertTrue(
                Schema::hasColumn('matches', $col),
                "matches.{$col} ustuni yo'q"
            );
        }
    }

    private const TEXT_COLUMNS = ['home_team', 'away_team', 'league', 'score'];

    private function dropMigration(): Migration
    {
        return require database_path('migrations/2026_12_26_000002_drop_legacy_text_columns_from_matches_table.php');
    }

    public function test_matn_ustunlari_ochirilgan(): void
    {
        $this->assertSame([], array_intersect(self::TEXT_COLUMNS, Schema::getColumnListing('matches')));
    }

    /** Rollback'dan keyin eski kod ishlashi kerak: ustun bor-u, qiymatsiz bo'lsa nomlar yo'qolardi. */
    public function test_matn_ustunlari_rollback_da_malumoti_bilan_qaytadi(): void
    {
        $match = SportMatch::factory()
            ->between(Team::factory()->named('Arsenal')->create(), Team::factory()->named('Chelsea')->create())
            ->inLeague(League::factory()->create(['name' => 'Premier League']))
            ->finished(10, 0)->create();
        $unknown = SportMatch::factory()->scheduled()->create(['home_team_id' => null, 'league_id' => null]);

        $this->dropMigration()->down();

        $text = fn (SportMatch $m) => array_values((array) DB::table('matches')->where('id', $m->id)->first(self::TEXT_COLUMNS));
        $this->assertSame(['Arsenal', 'Chelsea', 'Premier League', '10-0'], $text($match));
        $this->assertSame(['TBD', $unknown->awayTeam->name, null, null], $text($unknown));

        // Asl sxemadagidek: jamoa majburiy, liga va hisob ixtiyoriy
        $nullable = collect(Schema::getColumns('matches'))->pluck('nullable', 'name');
        $this->assertSame([false, false, true, true], array_map(fn (string $c) => $nullable[$c], self::TEXT_COLUMNS));

        $this->dropMigration()->up();
        $this->assertFalse(Schema::hasColumn('matches', 'home_team'));
        $this->assertSame(10, $match->fresh()->home_score);
    }

    /**
     * Matni bor-u FK si yo'q yozuv bo'lsa migratsiya to'xtasin: ustun bilan
     * birga nomning yagona nusxasi ketardi.
     *
     * @param  array<string, mixed>  $row
     */
    #[DataProvider('unlinkedRows')]
    public function test_bogalanmagan_yozuv_bolsa_ustun_ochirilmaydi(array $row): void
    {
        $match = SportMatch::factory()->finished(1, 0)->create();
        $this->dropMigration()->down();
        DB::table('matches')->where('id', $match->id)->update($row);

        try {
            $this->dropMigration()->up();
            $this->fail('Migratsiya bog\'lanmagan yozuv ustidan o\'tib ketdi.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("ID: {$match->id}.", $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('matches', 'home_team'));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function unlinkedRows(): array
    {
        return [
            'uy' => [['home_team_id' => null, 'home_team' => 'Arsenal']],
            'mehmon' => [['away_team_id' => null, 'away_team' => 'Chelsea']],
            'liga' => [['league_id' => null, 'league' => 'Eski Kubok']],
            'hisob' => [['home_score' => null, 'score' => '2-1']],
        ];
    }

    public function test_standings_group_ustuni_not_null_va_bosh_satr_default(): void
    {
        // KRITIK: Postgres'da NULL != NULL, shuning uchun nullable 'group' bilan
        // unique(['league_id','season','group','team_id']) indeksi ishlamaydi va
        // dublikat qatorlar paydo bo'ladi.
        $league = League::create([
            'sports_category_id' => SportsCategory::create([
                'name' => 'Football', 'slug' => 'football-test', 'is_active' => true,
            ])->id,
            'name' => 'Test Ligasi',
            'slug' => 'test-ligasi',
            'current_season' => '2026-2027',
        ]);

        $team = Team::create(['name' => 'Test Jamoa', 'slug' => 'test-jamoa']);

        $row = Standing::create([
            'league_id' => $league->id,
            'team_id' => $team->id,
            'season' => '2026-2027',
            'position' => 1,
            'points' => 10,
        ]);

        $this->assertSame('', $row->fresh()->group, "standings.group default '' bo'lishi kerak, NULL emas");
    }
}
