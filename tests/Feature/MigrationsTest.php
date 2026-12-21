<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

    public function test_eski_matn_ustunlari_saqlangan(): void
    {
        // O'tish davri uchun eski ustunlar olib tashlanmasligi kerak
        foreach (['home_team', 'away_team', 'league', 'score'] as $col) {
            $this->assertTrue(Schema::hasColumn('matches', $col), "matches.{$col} yo'qolgan");
        }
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
