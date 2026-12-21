<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsTag;
use App\Models\SportsCategory;
use App\Models\Stream;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $football = SportsCategory::where('slug', 'football')->first();
        $basketball = SportsCategory::where('slug', 'basketball')->first();
        $tennis = SportsCategory::where('slug', 'tennis')->first();

        /* ── Channels ── */
        $channels = [
            [
                'name' => 'ESPN Sports',
                'slug' => 'espn',
                'sports_category_id' => $football?->id,
                'description' => 'ESPN live sports broadcasting — the worldwide leader in sports.',
                'country_code' => 'US',
                'country_name' => 'United States',
                'broadcast_language' => 'English',
                'is_active' => true,
                'is_featured' => true,
                'priority' => 100,
                'streams' => [
                    ['label' => '1080p',  'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '1080p', 'is_primary' => true,  'priority' => 1],
                    ['label' => '720p',   'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '720p',  'is_primary' => false, 'priority' => 2],
                    ['label' => 'Backup', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '480p',  'is_primary' => false, 'priority' => 3],
                ],
            ],
            [
                'name' => 'beIN Sports',
                'slug' => 'bein-sports',
                'sports_category_id' => $football?->id,
                'description' => 'beIN Sports — premium football and sports coverage.',
                'country_code' => 'QA',
                'country_name' => 'Qatar',
                'broadcast_language' => 'Arabic',
                'is_active' => true,
                'is_featured' => true,
                'priority' => 90,
                'streams' => [
                    ['label' => '720p',  'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '720p', 'is_primary' => true, 'priority' => 1],
                    ['label' => 'Mobile', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '360p', 'is_primary' => false, 'priority' => 2],
                ],
            ],
            [
                'name' => 'NBA TV',
                'slug' => 'nba-tv',
                'sports_category_id' => $basketball?->id,
                'description' => 'NBA TV — your home for live basketball games and highlights.',
                'country_code' => 'US',
                'country_name' => 'United States',
                'broadcast_language' => 'English',
                'is_active' => true,
                'is_featured' => false,
                'priority' => 80,
                'streams' => [
                    ['label' => '1080p', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '1080p', 'is_primary' => true, 'priority' => 1],
                ],
            ],
            [
                'name' => 'Eurosport',
                'slug' => 'eurosport',
                'sports_category_id' => $tennis?->id,
                'description' => 'Eurosport — premium European sports broadcasting.',
                'country_code' => 'FR',
                'country_name' => 'France',
                'broadcast_language' => 'English',
                'is_active' => true,
                'is_featured' => false,
                'priority' => 70,
                'streams' => [
                    ['label' => '720p', 'url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', 'quality' => '720p', 'is_primary' => true, 'priority' => 1],
                ],
            ],
        ];

        foreach ($channels as $chData) {
            $streams = $chData['streams'];
            unset($chData['streams']);
            $channel = Channel::updateOrCreate(['slug' => $chData['slug']], $chData);
            foreach ($streams as $s) {
                $channel->streams()->updateOrCreate(['label' => $s['label']], $s);
            }
        }

        /* ── News Categories ── */
        $newsCategories = [
            ['slug' => 'transfers', 'name' => 'Transfers'],
            ['slug' => 'match-results', 'name' => 'Match Results'],
            ['slug' => 'interviews', 'name' => 'Interviews'],
            ['slug' => 'breaking', 'name' => 'Breaking News'],
        ];
        foreach ($newsCategories as $nc) {
            NewsCategory::updateOrCreate(['slug' => $nc['slug']], $nc);
        }

        /* ── News Tags ── */
        $tags = [
            ['slug' => 'champions-league', 'name' => 'Champions League'],
            ['slug' => 'premier-league', 'name' => 'Premier League'],
            ['slug' => 'la-liga', 'name' => 'La Liga'],
            ['slug' => 'world-cup', 'name' => 'World Cup'],
            ['slug' => 'transfer-news', 'name' => 'Transfer News'],
        ];
        foreach ($tags as $t) {
            NewsTag::updateOrCreate(['slug' => $t['slug']], $t);
        }

        /* ── Sample News ── */
        $en = Language::where('code', 'en')->first();
        $ru = Language::where('code', 'ru')->first();
        $uz = Language::where('code', 'uz')->first();
        $transfersCat = NewsCategory::where('slug', 'transfers')->first();
        $matchCat = NewsCategory::where('slug', 'match-results')->first();
        $clTag = NewsTag::where('slug', 'champions-league')->first();
        $plTag = NewsTag::where('slug', 'premier-league')->first();

        $newsItems = [
            [
                'news_category_id' => $matchCat?->id,
                'sports_category_id' => $football?->id,
                'status' => 'published',
                'is_featured' => true,
                'published_at' => now()->subHours(2),
                'tags' => [$clTag?->id, $plTag?->id],
                'translations' => [
                    ['language_id' => $en?->id, 'title' => 'Real Madrid Wins Champions League Final', 'slug' => 'real-madrid-wins-champions-league', 'excerpt' => 'Real Madrid claimed their record-extending Champions League title with a dramatic victory.', 'content' => '<p>Real Madrid have won the Champions League for a record-extending time, defeating their opponents in a thrilling final. The match saw incredible goals and dramatic moments that will be remembered for years to come.</p><p>The team showed remarkable resilience and tactical prowess throughout the tournament, cementing their legacy as the greatest club in Champions League history.</p>'],
                    ['language_id' => $ru?->id, 'title' => 'Реал Мадрид выиграл финал Лиги чемпионов', 'slug' => 'real-madrid-vyigral-ligu-chempionov', 'excerpt' => 'Реал Мадрид завоевал очередной титул Лиги чемпионов.', 'content' => '<p>Реал Мадрид в очередной раз выиграл Лигу чемпионов, одержав драматическую победу в финале. Матч был полон невероятных голов и драматических моментов.</p>'],
                    ['language_id' => $uz?->id, 'title' => 'Real Madrid Chempionlar Ligasi finalini yutdi', 'slug' => 'real-madrid-chempionlar-ligasi', 'excerpt' => "Real Madrid Chempionlar Ligasida yana g'olib bo'ldi.", 'content' => "<p>Real Madrid Chempionlar Ligasini yana bir bor qo'lga kiritdi. Final o'yinida ajoyib g'alaba qozondi.</p>"],
                ],
            ],
            [
                'news_category_id' => $transfersCat?->id,
                'sports_category_id' => $football?->id,
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subHours(5),
                'tags' => [$plTag?->id],
                'translations' => [
                    ['language_id' => $en?->id, 'title' => 'Manchester City Signs New Striker for Record Fee', 'slug' => 'manchester-city-signs-new-striker', 'excerpt' => 'Manchester City has completed a world-record transfer for a new striker.', 'content' => '<p>Manchester City have completed the signing of a world-class striker for a record-breaking transfer fee. The deal marks a new era for the club as they look to dominate European football.</p>'],
                    ['language_id' => $ru?->id, 'title' => 'Манчестер Сити подписал нового нападающего', 'slug' => 'manchester-siti-podpisal-napadayuschego', 'excerpt' => 'Манчестер Сити завершил рекордный трансфер нападающего.', 'content' => '<p>Манчестер Сити завершил подписание нападающего мирового класса за рекордную трансферную сумму.</p>'],
                ],
            ],
            [
                'news_category_id' => $matchCat?->id,
                'sports_category_id' => $basketball?->id,
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subHours(8),
                'tags' => [],
                'translations' => [
                    ['language_id' => $en?->id, 'title' => 'Lakers Win NBA Championship in Game 7 Thriller', 'slug' => 'lakers-win-nba-championship', 'excerpt' => 'The Los Angeles Lakers won the NBA Championship in a dramatic Game 7.', 'content' => '<p>The Los Angeles Lakers have won the NBA Championship after a thrilling Game 7 victory. The team showed incredible determination throughout the playoffs.</p>'],
                    ['language_id' => $ru?->id, 'title' => 'Лейкерс выиграли чемпионат НБА', 'slug' => 'leikers-vyigrali-chempionat-nba', 'excerpt' => 'Лос-Анджелес Лейкерс стали чемпионами НБА.', 'content' => '<p>Лос-Анджелес Лейкерс выиграли чемпионат НБА после захватывающей 7-й игры серии.</p>'],
                ],
            ],
            [
                'news_category_id' => $matchCat?->id,
                'sports_category_id' => $tennis?->id,
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subDay(),
                'tags' => [],
                'translations' => [
                    ['language_id' => $en?->id, 'title' => 'Djokovic Wins Record Grand Slam Title', 'slug' => 'djokovic-wins-grand-slam', 'excerpt' => 'Novak Djokovic has won a record-breaking Grand Slam title.', 'content' => '<p>Novak Djokovic claimed yet another Grand Slam title, further cementing his legacy as one of the greatest tennis players of all time.</p>'],
                ],
            ],
        ];

        foreach ($newsItems as $item) {
            $translations = $item['translations'];
            $tagIds = array_filter($item['tags'] ?? []);
            unset($item['translations'], $item['tags']);

            $news = News::create($item);

            foreach ($translations as $tr) {
                if ($tr['language_id']) {
                    $news->translations()->create($tr);
                }
            }

            if (! empty($tagIds)) {
                $news->tags()->sync($tagIds);
            }
        }
    }
}
