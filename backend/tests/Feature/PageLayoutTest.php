<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use App\Services\SportsData\DTO\MatchDetailData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ko'rinishdagi xatolar: brauzerda topilgan, lekin sababi HTML'da ko'rinadiganlari.
 */
class PageLayoutTest extends TestCase
{
    use RefreshDatabase;

    private SportsCategory $football;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        Language::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'status' => true, 'is_default' => true]);
        Language::create(['code' => 'ru', 'name' => 'Russian', 'native_name' => 'Русский', 'direction' => 'ltr', 'status' => true]);
        Language::create(['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'status' => true]);
        $this->football = SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true, 'sort_order' => 1]);
    }

    private function match(string $home, string $away, SportsCategory $sport, array $extra = []): SportMatch
    {
        $team = fn (string $name) => Team::create(['name' => $name, 'slug' => str($name)->slug(), 'sports_category_id' => $sport->id])->id;

        return SportMatch::create($extra + [
            'home_team_id' => $team($home), 'away_team_id' => $team($away),
            'slug' => str("{$home} vs {$away}")->slug(), 'sports_category_id' => $sport->id,
            'kickoff_at' => now()->addDay(), 'status' => 'scheduled',
        ]);
    }

    private function table(?string $form): string
    {
        $rows = collect([1, 2])->map(function (int $position) use ($form) {
            $row = new Standing(['position' => $position, 'played' => 3, 'points' => 9, 'goal_diff' => 5, 'form' => $form, 'group' => '']);

            return $row->setRelation('team', new Team(['name' => "Jamoa {$position}", 'slug' => "jamoa-{$position}"]));
        });

        return Blade::render('<x-standings-table :groups="$groups" :league="$league" />', [
            'groups' => collect(['' => $rows]), 'league' => new League(['name' => 'Liga']),
        ]);
    }

    /** `left` arabchada jamoa ustunini qolgan hamma raqam ustiga surib qo'yardi. */
    public function test_jadvalning_yopishqoq_ustunlari_arabchada_ham_joyida(): void
    {
        $html = $this->table('WWW');

        $this->assertSame(6, substr_count($html, 'inset-inline-start:'));
        $this->assertDoesNotMatchRegularExpression('/[";\s]left:/', $html);
        $this->assertStringContainsString('<bdi dir="ltr">+5</bdi>', $html, 'Arabchada "5+" bo\'lib chiqadi.');
    }

    public function test_forma_ustuni_faqat_malumot_bolsa_chiqadi(): void
    {
        $this->assertStringContainsString(__('Form'), $this->table('WDL'));
        $this->assertStringNotContainsString(__('Form'), $this->table(null));
    }

    /** ESPN sarlavhasi inglizcha va ba'zan yarmida uzilgan keladi. */
    public function test_oyin_voqealari_sahifa_tilida(): void
    {
        app()->setLocale('ru');
        $event = fn (string $type, string $text) => ['type' => ['text' => $type], 'shortText' => $text, 'clock' => ['displayValue' => "5'"]];
        $detail = MatchDetailData::fromArray(['events' => [
            $event('Goal', 'Joao Pedro Goal'),
            $event('Substitution', 'Brandon Thomas-Asante Substituti'),
            $event('Start 2nd Half', 'Start 2nd Half'),
        ]]);

        $html = Blade::render('<x-match-events :detail="$detail" />', compact('detail'));

        foreach (['Гол', 'Замена', 'Второй тайм'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringNotContainsString('Substituti', $html);
        $this->assertStringNotContainsString('2nd Half', $html);
    }

    /** Oldin ruscha manzilda ham inglizcha va tillar ro'yxatisiz chiqardi. */
    public function test_404_sahifasi_manzildagi_tilda(): void
    {
        foreach (['/ru/channel/yoq-kanal', '/ru/yoq-sahifa', '/ru/a/b/c'] as $url) {
            // Oldingi so'rovning tili testda saqlanib qolib, xatoni yashirmasin
            app()->setLocale('en');
            $this->get($url)->assertNotFound()
                ->assertSee('<html lang="ru"', false)
                ->assertSee('Страница не найдена')
                ->assertSee('href="/ar"', false);
        }
        $this->get('/yoq-sahifa')->assertNotFound();
    }

    /** Arabchada mezbon o'ngga o'tib, "1-3" esa o'tmay, hisob teskari o'qilardi. */
    public function test_kategoriyadagi_jonli_hisob_arabchada_teskari_emas(): void
    {
        $this->match('Coventry', 'Chelsea', $this->football, ['status' => 'live', 'home_score' => 1, 'away_score' => 3, 'kickoff_at' => now()->subHour()]);
        $this->match('Arsenal', 'Fulham', $this->football, ['status' => 'live', 'home_score' => 2, 'away_score' => 0, 'kickoff_at' => now()->subHour()]);

        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8">'.$this->get('/ar/category/football')->assertOk()->getContent());
        $scores = (new \DOMXPath($page))->query('//main//*[@dir="ltr"]//span[normalize-space()="1-3" or normalize-space()="2-0"]');

        $this->assertSame(2, $scores->length);
    }

    public function test_oxshash_oyinlarda_avval_shu_sport(): void
    {
        $nfl = SportsCategory::create(['name' => 'NFL', 'slug' => 'nfl', 'is_active' => true, 'sort_order' => 2]);
        $match = $this->match('Hull', 'Leeds', $this->football);
        $this->match('Bears', 'Packers', $nfl, ['kickoff_at' => $match->kickoff_at->copy()->startOfDay()]);
        $this->match('Everton', 'Burnley', $this->football, ['kickoff_at' => now()->addDays(3)]);

        $this->get("/en/match/{$match->slug}")->assertOk()->assertSeeInOrder(['Everton vs Burnley', 'Bears vs Packers']);
    }
}
