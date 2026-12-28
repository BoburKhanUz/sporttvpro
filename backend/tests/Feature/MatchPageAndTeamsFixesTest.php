<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatchPageAndTeamsFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    private function match(array $attributes = [], string $league = 'uzbekiston-superligasi'): SportMatch
    {
        $league = League::factory()->create(['slug' => $league]);

        return SportMatch::factory()->create($attributes + [
            'league_id' => $league->id,
            'sports_category_id' => $league->sports_category_id,
            'status' => 'scheduled',
            'kickoff_at' => now()->addHours(3),
        ]);
    }

    public function test_oyin_sahifasida_bitta_h1_bor(): void
    {
        $match = $this->match();
        $html = $this->get("/en/match/{$match->slug}")->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString(e($match->displayHomeTeam()).' vs '.e($match->displayAwayTeam()).'</h1>', $html);
    }

    /** "Boshlanish vaqti … 1 soat avval" degan ma'nosiz yozuv chiqardi. */
    public function test_vaqti_otgan_oyinda_boshlanish_vaqti_yozilmaydi(): void
    {
        $late = $this->match(['kickoff_at' => now()->subHour()], 'premier-league');
        $this->get("/en/match/{$late->slug}")->assertOk()
            ->assertSee('The match should have started.')
            ->assertDontSee('Match starts at');

        $next = $this->match([], 'la-liga');
        $this->get("/en/match/{$next->slug}")->assertOk()
            ->assertSee('Match starts at')
            ->assertDontSee('The match should have started.');
    }

    public function test_superliga_efiri_faqat_oyin_boshlangach(): void
    {
        $match = $this->match();
        $embed = 'https://www.youtube.com/embed/live_stream?channel=UCX3bgh9TKwq6dv3vE5jYR3w';

        $this->get("/en/match/{$match->slug}")->assertOk()->assertDontSee($embed, false);

        $match->update(['status' => 'live', 'kickoff_at' => now()->subMinutes(10)]);
        $this->get("/en/match/{$match->slug}")->assertOk()->assertSee($embed, false);

        $match->update(['status' => 'finished']);
        $this->get("/en/match/{$match->slug}")->assertOk()->assertDontSee($embed, false);

        $other = $this->match(['status' => 'live'], 'premier-league');
        $this->get("/en/match/{$other->slug}")->assertOk()->assertDontSee('youtube.com/embed', false);
    }

    public function test_telefon_menyusi_va_aloqa_maydonlarining_nomi_bor(): void
    {
        $response = $this->get(route('contact', ['locale' => 'en']))->assertOk()
            ->assertSee('aria-label="Menu"', false);

        foreach (['name', 'email', 'subject', 'message'] as $field) {
            $response->assertSee("for=\"contact-{$field}\"", false)->assertSee("id=\"contact-{$field}\"", false);
        }
    }

    /** Ikkalasi ham telefonda (360px) butun sahifani yon tomonga kengaytirardi. */
    public function test_telefonda_sahifani_kengaytiradigan_joylar(): void
    {
        $this->get(route('contact', ['locale' => 'ru']))->assertOk()
            ->assertSee('hidden sm:block text-[9px]', false);

        $league = League::factory()->create();
        $team = Team::factory()->create(['sports_category_id' => $league->sports_category_id]);
        Standing::create(['position' => 1, 'league_id' => $league->id, 'team_id' => $team->id, 'season' => '2026', 'group' => '']);
        $groups = Standing::with('team')->get()->groupBy('group');

        $this->blade('<x-standings-table :groups="$groups" :league="$league" />', compact('groups', 'league'))
            ->assertSee('relative overflow-x-auto', false);
    }

    /** Manbalar imlosi farq qilgani uchun har sinxronda ikkinchi yozuv yaratilardi. */
    public function test_ikki_xil_imlo_bitta_jamoani_topadi(): void
    {
        $sport = SportsCategory::factory()->create();
        $paxtakor = Team::factory()->create(['name' => 'Paxtakor', 'short_name' => null, 'sports_category_id' => $sport->id]);
        $neftchi = Team::factory()->create(['name' => 'Neftchi Fergana', 'short_name' => null, 'sports_category_id' => $sport->id]);

        $this->assertSame($paxtakor->id, Team::matchByName('Pakhtakor', $sport->id)?->id);
        $this->assertSame($neftchi->id, Team::matchByName('Neftchi', $sport->id)?->id);
        $this->assertNull(Team::matchByName('Neftchi Baku', $sport->id));
    }

    public function test_takror_jamoalar_birlashadi(): void
    {
        $league = League::factory()->create();
        $sport = ['sports_category_id' => $league->sports_category_id];
        $keep = Team::factory()->create($sport + ['name' => 'Paxtakor', 'external_id' => 'wikipedia:paxtakor']);
        $dup = Team::factory()->create($sport + ['name' => 'Pakhtakor', 'external_id' => 'espn:7123']);
        $home = SportMatch::factory()->create($sport + ['league_id' => $league->id, 'home_team_id' => $dup->id]);
        $away = SportMatch::factory()->create($sport + ['league_id' => $league->id, 'away_team_id' => $dup->id]);
        // Birinchi mavsumda ikkalasi ham bor (unique to'qnashuvi), ikkinchisida faqat takrori
        foreach ([[$keep, '2025'], [$dup, '2025'], [$dup, '2026']] as [$team, $season]) {
            Standing::create(['position' => 1, 'league_id' => $league->id, 'team_id' => $team->id, 'season' => $season, 'group' => '']);
        }

        (require database_path('migrations/2026_12_28_000001_merge_duplicate_uzbek_teams.php'))->up();

        $this->assertNull(Team::find($dup->id));
        $this->assertSame($keep->id, $home->fresh()->home_team_id);
        $this->assertSame($keep->id, $away->fresh()->away_team_id);
        $this->assertSame(['2025', '2026'], Standing::where('team_id', $keep->id)->orderBy('season')->pluck('season')->all());
        $this->assertSame(2, Standing::count());
    }
}
