<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\League;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use App\Support\LogoUrl;
use Database\Seeders\LeaguesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Jamoalar sportlar orasida aralashmasin, logolar esa bor va ko'rinadigan bo'lsin.
 */
class LogoAndTeamIdentityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> Bitta jamoali ESPN jadvali */
    private function table(string $team, string $logo): array
    {
        return ['children' => [['name' => 'A', 'standings' => ['season' => 2026, 'entries' => [[
            'team' => ['id' => '15', 'displayName' => $team, 'logos' => [['href' => $logo]]],
            'stats' => [['name' => 'wins', 'value' => 5]],
        ]]]]]];
    }

    public function test_bir_xil_raqamli_turli_sport_jamoalari_qoshilib_ketmaydi(): void
    {
        $nfl = League::factory()->espn('football/nfl')->create();
        $mlb = League::factory()->espn('baseball/mlb')->create();
        Http::preventStrayRequests();
        Http::fake([
            '*football/nfl/standings*' => Http::response($this->table('Miami Dolphins', 'https://x/mia.png')),
            '*baseball/mlb/standings*' => Http::response($this->table('Atlanta Braves', 'https://x/atl.png')),
        ]);

        $this->artisan('standings:sync')->assertExitCode(0);

        $this->assertSame('Miami Dolphins', $nfl->standings()->firstOrFail()->team()->value('name'));
        $this->assertSame('Atlanta Braves', $mlb->standings()->firstOrFail()->team()->value('name'));
        $this->assertSame(
            ['Atlanta Braves' => 'https://x/atl.png', 'Miami Dolphins' => 'https://x/mia.png'],
            Team::orderBy('name')->pluck('logo', 'name')->all(),
        );
    }

    public function test_migratsiya_aralashgan_id_va_qatorlarni_tozalaydi(): void
    {
        $football = SportsCategory::factory()->create(['slug' => 'football']);
        $basketball = SportsCategory::factory()->create(['slug' => 'basketball']);
        $nba = League::factory()->create(['sports_category_id' => $basketball->id]);
        $epl = League::factory()->create(['sports_category_id' => $football->id]);
        $bucks = Team::factory()->create(['sports_category_id' => $basketball->id, 'external_id' => 'espn:15']);
        $new = Team::factory()->create(['sports_category_id' => $basketball->id, 'external_id' => 'espn:nba:9']);
        $arsenal = Team::factory()->create(['sports_category_id' => $football->id, 'external_id' => 'espn:359']);
        $row = fn (League $l, Team $t) => Standing::create([
            'league_id' => $l->id, 'team_id' => $t->id, 'season' => '2026-2027', 'group' => '', 'position' => 1, 'points' => 1,
        ])->id;
        $keep = [$row($nba, $bucks), $row($epl, $arsenal)];
        $row($epl, $bucks);

        (require database_path('migrations/2026_12_27_000001_clear_ambiguous_espn_team_ids.php'))->up();

        $this->assertNull($bucks->fresh()->external_id);
        $this->assertSame('espn:nba:9', $new->fresh()->external_id);
        $this->assertSame('espn:359', $arsenal->fresh()->external_id);
        $this->assertSame($keep, Standing::orderBy('id')->pluck('id')->all());
    }

    public function test_har_bir_turnirning_logosi_bor_va_royxatda_chiqadi(): void
    {
        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true]);
        $this->seed(LeaguesSeeder::class);

        foreach (League::all() as $league) {
            $this->assertNotNull($league->logo_url, "{$league->slug} logosi yo'q");
        }

        $league = League::where('slug', 'premier-league')->firstOrFail();
        $this->get('/en/standings')->assertOk()->assertSee(LogoUrl::at($league->logo_url, 40));

        // Bazadagi logo ustun
        $league->logo = 'https://x/oz.png';
        $this->assertSame('https://x/oz.png', $league->logo_url);
    }

    public function test_qorongi_fonda_korinmaydigan_logo_almashtiriladi(): void
    {
        $espn = 'https://a.espncdn.com/i/teamlogos';
        $url = fn (string $logo) => (new Team(['logo' => $logo]))->logo_url;

        $this->assertSame("{$espn}/soccer/500-dark/367.png", $url("{$espn}/soccer/500/367.png"));
        $this->assertSame("{$espn}/nba/500-dark/bkn.png", $url("{$espn}/nba/500/bkn.png"));
        // Ro'yxatda yo'q futbol klubining "dark" varianti 404 bo'lishi mumkin
        $this->assertSame("{$espn}/soccer/500/359.png", $url("{$espn}/soccer/500/359.png"));
        $this->assertSame('https://x/500/367.png', $url('https://x/500/367.png'));
    }
}
