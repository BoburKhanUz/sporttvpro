<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\LeaguesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhereToWatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LanguageSeeder::class);
    }

    private function match(array $attributes = []): SportMatch
    {
        $league = League::factory()->create(['slug' => 'premier-league']);

        return SportMatch::factory()->create($attributes + [
            'league_id' => $league->id,
            'sports_category_id' => $league->sports_category_id,
            'status' => 'scheduled',
            'kickoff_at' => now()->addHours(3),
        ]);
    }

    private function channel(string $slug, ?int $sportId): Channel
    {
        $channel = Channel::create(['name' => ucfirst($slug), 'slug' => $slug, 'is_active' => true, 'sports_category_id' => $sportId]);
        $channel->streams()->create(['label' => 'HD', 'url' => 'https://cdn.example.com/a.m3u8', 'is_active' => true]);

        return $channel;
    }

    /** Ilgari sahifada faqat bo'sh pleyer turardi: o'yinni qayerda ko'rish noma'lum edi. */
    public function test_oqimsiz_oyinda_rasmiy_va_ochiq_kanallar(): void
    {
        $match = $this->match();
        $this->channel('same-one', $match->sports_category_id);
        $this->channel('same-two', $match->sports_category_id);
        $this->channel('other', SportsCategory::factory()->create()->id);

        $this->get("/en/match/{$match->slug}")->assertOk()
            ->assertSee('data-widget="where-to-watch"', false)
            ->assertSee('href="https://setantasports.com/"', false)
            ->assertDontSee('zortv.uz')
            ->assertSee('/en/channel/same-one"', false)
            ->assertSee('/en/channel/same-two"', false)
            ->assertDontSee('/en/channel/other"', false);
    }

    public function test_oz_oqimi_bor_oyinda_chiqmaydi(): void
    {
        $match = $this->match();
        $match->channels()->attach($this->channel('own', $match->sports_category_id));

        $this->get("/en/match/{$match->slug}")->assertOk()
            ->assertDontSee('data-widget="where-to-watch"', false)
            ->assertDontSee('data-widget="open-channels"', false);
    }

    public function test_tugagan_oyinda_chiqmaydi(): void
    {
        $match = $this->match(['status' => 'finished', 'kickoff_at' => now()->subDay(), 'home_score' => 1, 'away_score' => 0]);
        $this->channel('same', $match->sports_category_id);

        $this->get("/en/match/{$match->slug}")->assertOk()
            ->assertDontSee('data-widget="where-to-watch"', false)
            ->assertDontSee('data-widget="open-channels"', false);
    }

    /** Xato yozilgan kalit sahifada 500 yoki jimgina bo'sh blok beradi. */
    public function test_royxat_kalitlari_togri(): void
    {
        $this->seed(LeaguesSeeder::class);

        foreach (config('watch_guide.leagues') as $slug => $providers) {
            $this->assertTrue(League::where('slug', $slug)->exists(), $slug);
            foreach ($providers as $key) {
                $this->assertStringStartsWith('https://', (string) config("watch_guide.providers.{$key}.url"), $key);
            }
        }
    }
}
