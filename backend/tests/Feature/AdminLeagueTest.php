<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\LeaguesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mavsumni admin paneldan almashtirish va undan keyin saytda nima ko'rinishi.
 */
class AdminLeagueTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function save(League $league, string $season, array $extra = [])
    {
        return $this->actingAs($this->admin())->put("/admin/leagues/{$league->id}", array_merge([
            'current_season' => $season, 'sort_order' => 5, 'is_active' => '1', 'has_standings' => '1',
        ], $extra));
    }

    private function standing(League $league, string $season, string $team): void
    {
        Standing::create([
            'league_id' => $league->id, 'season' => $season, 'group' => '', 'position' => 1, 'points' => 10,
            'team_id' => Team::factory()->create(['name' => $team, 'short_name' => null])->id,
            'source' => 'espn', 'synced_at' => now(),
        ]);
    }

    public function test_admin_bolmagan_kira_olmaydi(): void
    {
        $league = League::factory()->create();

        $this->get('/admin/leagues')->assertRedirect();
        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin/leagues')->assertForbidden();
        $this->actingAs($user)->put("/admin/leagues/{$league->id}", ['current_season' => '2027-2028'])->assertForbidden();
        $this->assertSame('2026-2027', $league->fresh()->current_season);
    }

    public function test_royxat_va_forma_ochiladi_va_yangi_mavsumni_korsatadi(): void
    {
        $leagues = League::factory()->count(2)->create();
        $this->standing($leagues[0], '2026-2027', 'Arsenal');
        cache()->put($leagues[0]->newSeasonCacheKey(), '2027-2028', 60);

        $this->actingAs($this->admin())->get('/admin/leagues')->assertOk()
            ->assertSee($leagues[0]->name)->assertSee($leagues[1]->name)
            ->assertSee('Manbada yangi mavsum: 2027-2028');
        $this->get("/admin/leagues/{$leagues[0]->id}/edit")->assertOk()->assertSee('value="2026-2027"', false);
    }

    public function test_mavsum_saqlanadi(): void
    {
        $league = League::factory()->create();

        $this->save($league, '2027-2028', ['is_active' => null])->assertRedirect('/admin/leagues');

        $league->refresh();
        $this->assertSame('2027-2028', $league->current_season);
        $this->assertSame(5, $league->sort_order);
        $this->assertFalse($league->is_active);
    }

    public function test_mavsum_formati_ozgarmaydi(): void
    {
        $split = League::factory()->create(['current_season' => '2026-2027']);
        $year = League::factory()->create(['current_season' => '2026']);

        foreach (['2027', '2027-2029', '2027/2028', 'abc', ''] as $bad) {
            $this->save($split, $bad)->assertSessionHasErrors('current_season');
        }
        $this->save($year, '2027-2028')->assertSessionHasErrors('current_season');
        $this->assertSame('2026-2027', $split->fresh()->current_season);

        $this->save($year, '2027')->assertSessionHasNoErrors();
        $this->assertSame('2027', $year->fresh()->current_season);
    }

    public function test_almashtirilgach_yangi_jadval_kelguncha_eskisi_korinadi(): void
    {
        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true]);
        $league = League::factory()->create();
        $this->standing($league, '2026-2027', 'Eski Peshqadam');
        $url = "/en/standings/{$league->slug}";
        $this->get($url)->assertOk()->assertSee('Eski Peshqadam');

        $this->save($league, '2027-2028');
        $this->get($url)->assertOk()->assertSee('Eski Peshqadam');
        // Aniq so'ralgan mavsum o'rniga boshqasi ko'rsatilmaydi
        $this->get("{$url}?season=2027-2028")->assertOk()->assertDontSee('Eski Peshqadam');

        cache()->flush();
        $this->standing($league, '2027-2028', 'Yangi Peshqadam');
        $this->get($url)->assertOk()->assertSee('Yangi Peshqadam')->assertDontSee('Eski Peshqadam');
    }

    public function test_takroriy_seed_admin_qoygan_mavsumni_qaytarmaydi(): void
    {
        $this->seed(LeaguesSeeder::class);
        $league = League::where('slug', 'uzbekiston-superligasi')->firstOrFail();
        $this->assertSame('2026', $league->current_season);
        $league->update(['current_season' => '2027', 'is_active' => false, 'name' => 'Xato nom']);

        $this->seed(LeaguesSeeder::class);

        $league->refresh();
        $this->assertSame('2027', $league->current_season);
        $this->assertFalse($league->is_active);
        // Seeder boshqaradigan ustunlar esa yangilanaveradi
        $this->assertNotSame('Xato nom', $league->name);
    }

    public function test_mavsum_eskirgani_yil_boyicha_aniqlanadi(): void
    {
        $league = League::factory()->make(['current_season' => '2026']);

        $this->travelTo('2026-12-31');
        $this->assertFalse($league->seasonLooksOutdated());
        $this->travelTo('2027-01-01');
        $this->assertTrue($league->seasonLooksOutdated());
        $league->current_season = '2026-2027';
        $this->assertFalse($league->seasonLooksOutdated());
    }
}
