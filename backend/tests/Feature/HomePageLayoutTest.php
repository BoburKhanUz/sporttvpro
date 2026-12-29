<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use App\Services\Live\LiveScoreboard;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomePageLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    private function match(string $home, string $away, array $attributes): SportMatch
    {
        $league = League::first() ?? League::factory()->create();
        $team = fn (string $name) => Team::factory()->create(['name' => $name, 'short_name' => null, 'sports_category_id' => $league->sports_category_id])->id;

        return SportMatch::factory()->create($attributes + [
            'sports_category_id' => $league->sports_category_id,
            'league_id' => $league->id,
            'home_team_id' => $team($home),
            'away_team_id' => $team($away),
        ]);
    }

    /** Desktop va mobil menyu ilgari alohida yozilgan va bir-biridan farq qilib qolgan edi. */
    #[DataProvider('locales')]
    public function test_turnir_jadvali_ikkala_menyuda(string $locale): void
    {
        $html = $this->get("/{$locale}")->assertOk()->getContent();
        $header = substr($html, 0, strpos($html, '</header>'));

        $this->assertSame(2, substr_count($header, 'href="'.route('standings.index', ['locale' => $locale]).'"'));
    }

    public static function locales(): array
    {
        return [['en'], ['uz'], ['ru'], ['es'], ['ar']];
    }

    public function test_joriy_bolim_menyuda_belgilanadi(): void
    {
        $html = $this->get('/en/standings')->assertOk()->getContent();
        preg_match_all('/<a[^>]*aria-current="page"[^>]*>/', substr($html, 0, strpos($html, '</header>')), $links);

        $this->assertCount(2, $links[0]);
        foreach ($links[0] as $link) {
            $this->assertStringContainsString('/en/standings"', $link);
        }
    }

    /** Yangiligi yo'q sport ilgari yashirilardi: 20 tadan 3 tasi ko'rinardi. */
    public function test_yangiligi_yoq_sport_ham_korinadi(): void
    {
        SportsCategory::create(['name' => 'Curling', 'slug' => 'curling', 'is_active' => true]);
        SportsCategory::create(['name' => 'Polo', 'slug' => 'polo', 'is_active' => false]);

        $this->get('/en')->assertOk()->assertSee('/en/category/curling"', false)->assertDontSee('/en/category/polo"', false);
    }

    public function test_oyin_bosh_sahifada_bir_marta_chiqadi(): void
    {
        $this->match('Hero Home', 'Hero Away', ['status' => 'live', 'kickoff_at' => now()->subHour()]);
        $this->match('Soon Home', 'Soon Away', ['status' => 'scheduled', 'kickoff_at' => now()->addHours(2)]);
        $this->match('Late Home', 'Late Away', ['status' => 'scheduled', 'kickoff_at' => now()->addHours(30)]);

        $html = $this->get('/en')->assertOk()->getContent();
        preg_match('/data-widget="live-scoreboard".*?<\/ul>/s', $html, $board);
        $rows = strip_tags(substr($board[0], strpos($board[0], '<ul')));

        // Yaqin o'yin ham skorbordda, ham keyingi o'yinlar ro'yxatida bor: ikkilanmasin
        foreach (['Hero Home', 'Soon Home', 'Late Home'] as $team) {
            $this->assertSame(1, substr_count($rows, $team), $team);
        }
    }

    /** Hali boshlanmagan o'yin katta kartada turgan bo'lsa, yonidagi ro'yxatda takrorlanmaydi. */
    public function test_katta_kartadagi_oyin_royxatda_takrorlanmaydi(): void
    {
        $hero = $this->match('Hero Home', 'Hero Away', ['status' => 'scheduled', 'kickoff_at' => now()->addHour()]);
        $this->match('Soon Home', 'Soon Away', ['status' => 'scheduled', 'kickoff_at' => now()->addHours(2)]);
        app()->setLocale('en');

        $html = Blade::render('<x-live-scoreboard :initial="$initial" :hide="$hide" />', [
            'initial' => app(LiveScoreboard::class)->payload(),
            'hide' => $hero->id,
        ]);
        $rows = strip_tags(substr($html, strpos($html, '<ul')));

        $this->assertStringNotContainsString('Hero Home', $rows);
        $this->assertSame(1, substr_count($rows, 'Soon Home'));
    }

    /** Hisobi kelmay qolgan kechagi o'yin sahifaning eng tepasida turardi. */
    public function test_vaqti_otib_ketgan_oyin_chiqmaydi(): void
    {
        $this->match('Stale Home', 'Stale Away', ['status' => 'scheduled', 'kickoff_at' => now()->subHours(5)]);
        $this->match('Fresh Home', 'Fresh Away', ['status' => 'scheduled', 'kickoff_at' => now()->addHours(5)]);

        $this->get('/en')->assertOk()->assertSee('Fresh Home')->assertDontSee('Stale Home');
    }
}
