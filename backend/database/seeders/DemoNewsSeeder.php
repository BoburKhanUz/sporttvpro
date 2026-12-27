<?php

namespace Database\Seeders;

use App\Models\Language;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsTranslation;
use App\Models\SportsCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 10 ta sinov maqolasi, har biri 5 tilda.
 *
 * Ataylab qoidalar haqida: o'ylab topilgan natija yoki transfer saytda qolib
 * ketsa, haqiqiy odamlar haqida yolg'on xabar bo'lib chiqardi.
 */
class DemoNewsSeeder extends Seeder
{
    public function run(): void
    {
        $languages = Language::pluck('id', 'code');
        $sports = SportsCategory::pluck('id', 'slug');
        $sports['boxing'] ??= $sports['boxing-mma'] ?? null; // eski bazalarda slug boshqacha
        $category = NewsCategory::firstOrCreate(['slug' => 'guides'], ['name' => 'Guides']);

        foreach (require database_path('seeders/data/demo_news.php') as $i => $article) {
            $slugs = collect($article['texts'])->map(
                fn (array $text, string $code) => Str::slug($text[0], '-', $code) ?: $article['sport'].'-'.$code,
            );

            if (NewsTranslation::where('language_id', $languages['en'] ?? null)->where('slug', $slugs['en'])->exists()) {
                continue;
            }

            $news = News::create([
                'news_category_id' => $category->id,
                'sports_category_id' => $sports[$article['sport']] ?? null,
                'status' => 'published',
                'is_featured' => $i === 0,
                'published_at' => now()->subHours($i * 5 + 1),
            ]);

            foreach ($article['texts'] as $code => [$title, $excerpt, $body]) {
                if (! isset($languages[$code])) {
                    continue;
                }

                $news->translations()->create([
                    'language_id' => $languages[$code],
                    'title' => $title,
                    'slug' => $slugs[$code],
                    'excerpt' => $excerpt,
                    'content' => '<p>'.$excerpt.'</p><p>'.$body.'</p>',
                    'meta_description' => $excerpt,
                ]);
            }
        }
    }
}
