<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use App\Models\SportsCategory;
use App\Models\User;
use App\Services\LanguageService;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\TranslationWriter;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Ommaviy sahifalar: ko'rinish sharti, til almashtirgich, 404, hreflang, statik meta. */
class NewsPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['ip-api.com/*' => Http::response([])]);

        $this->seed(LanguageSeeder::class);
    }

    /**
     * @param  array<string, string>  $slugs  til kodi => slug
     * @param  array<string, mixed>  $attributes
     */
    private function news(array $slugs, array $attributes = [], string $content = '<p>Matn</p>'): News
    {
        $news = News::create($attributes + ['status' => 'published', 'published_at' => now()->subHour()]);

        // Model sanani o'zi to'ldiradi; bazaga boshqa yo'l bilan tushgan sanasiz
        // yozuvni model'ni chetlab yasaymiz.
        if ($news->published_at !== null && array_key_exists('published_at', $attributes) && $attributes['published_at'] === null) {
            News::whereKey($news->id)->update(['published_at' => null]);
            $news->refresh();
        }

        foreach ($slugs as $code => $slug) {
            $news->translations()->create([
                'language_id' => Language::where('code', $code)->value('id'),
                'title' => "Sarlavha {$slug}", 'slug' => $slug, 'content' => $content,
            ]);
        }

        return $news;
    }

    /** @return array<string, string> til kodi => havola */
    private function hreflangs(string $html): array
    {
        preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"/', $html, $m);

        return array_combine($m[1], $m[2]);
    }

    /** @return array<string, string> Til almashtirgichdagi havolalar. */
    private function switcher(string $html): array
    {
        preg_match_all('/<a href="([^"]+)"[^>]*dir="(?:ltr|rtl)">.*?<span class="text-xs uppercase text-slate-500">(\w+)<\/span>/s', $html, $m);

        return array_combine($m[2], $m[1]);
    }

    /* ── ko'rinish sharti ── */

    public function test_vaqti_kelmagan_yangilik_404(): void
    {
        $this->news(['uz' => 'boshqa']);
        $future = $this->news(['uz' => 'kelajak'], ['published_at' => now()->addDay()]);
        $undated = $this->news(['uz' => 'sanasiz'], ['published_at' => null]);
        $draft = $this->news(['uz' => 'qoralama'], ['status' => 'draft']);
        $live = $this->news(['uz' => 'chiqqan']);

        $this->get("/uz/news/{$future->id}-kelajak.html")->assertNotFound();
        // Slug noto'g'ri bo'lsa ham 301 sarlavhani oshkor qilmasin.
        $this->get("/uz/news/{$future->id}-x.html")->assertNotFound();
        $this->get("/uz/news/{$undated->id}-sanasiz.html")->assertNotFound();
        $this->get("/uz/news/{$draft->id}-qoralama.html")->assertNotFound();
        $this->get("/uz/news/{$live->id}-chiqqan.html")->assertOk();

        $this->travel(2)->days();
        $this->get("/uz/news/{$future->id}-kelajak.html")->assertOk();
    }

    /** isPublished() va scopePublished() ajralib ketmasin. */
    public function test_is_published_scope_bilan_bir_xil(): void
    {
        foreach (['draft', 'ready', 'published', 'archived'] as $status) {
            foreach ([null, now()->subHour(), now()->addHour()] as $date) {
                $this->news([], ['status' => $status, 'published_at' => $date]);
            }
        }

        $expected = News::published()->pluck('id')->sort()->values()->all();
        $actual = News::all()->filter->isPublished()->pluck('id')->sort()->values()->all();

        $this->assertCount(1, $expected);
        $this->assertSame($expected, $actual);
    }

    /* ── til almashtirgich ── */

    public function test_til_almashtirgich_oz_slugi_yoki_royxatga_olib_boradi(): void
    {
        $this->news(['uz' => 'yana-biri', 'ru' => 'esche']);
        $news = $this->news(['uz' => 'katta-oyin', 'ru' => 'bolshoy-match']);

        $html = $this->get("/uz/news/{$news->id}-katta-oyin.html")->assertOk()->getContent();
        $links = $this->switcher($html);

        $this->assertSame(['en', 'ru', 'es', 'ar', 'uz'], array_keys($links));
        $this->assertSame(url("/ru/news/{$news->id}-bolshoy-match.html"), $links['ru']);
        $this->assertSame(url("/uz/news/{$news->id}-katta-oyin.html"), $links['uz']);
        $this->assertSame(url('/en/news'), $links['en']);

        foreach ($links as $link) {
            $this->get($link)->assertOk();
        }

        // Zaxira havola tarjima emas — hreflang'ga tushmasin.
        $this->assertSame(['ru', 'uz', 'x-default'], collect($this->hreflangs($html))->keys()->sort()->values()->all());
    }

    public function test_boshqa_sahifalarda_til_almashtirgich_yolni_saqlaydi(): void
    {
        SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true]);

        $links = $this->switcher($this->get('/en/matches/football')->assertOk()->getContent());

        $this->assertSame('/uz/matches/football', $links['uz']);
    }

    /* ── sport filtri va hreflang ── */

    #[DataProvider('sportPaths')]
    public function test_mavjud_bolmagan_yoki_ochirilgan_sport_404(string $path): void
    {
        SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true]);
        SportsCategory::create(['name' => 'Tennis', 'slug' => 'tennis', 'is_active' => false]);

        $this->get("/en/{$path}/yoq-bunday")->assertNotFound();
        $this->get("/en/{$path}/tennis")->assertNotFound();

        $html = $this->get("/en/{$path}/football")->assertOk()->getContent();
        $this->assertSame(url("/uz/{$path}/football"), $this->hreflangs($html)['uz']);
        $this->assertSame(url("/en/{$path}/football"), $this->hreflangs($html)['x-default']);

        $base = str_replace('/sport', '', $path);
        $html = $this->get("/en/{$base}")->assertOk()->getContent();
        $this->assertSame(url("/uz/{$base}"), $this->hreflangs($html)['uz']);
    }

    /** @return array<string, array{string}> */
    public static function sportPaths(): array
    {
        return ['matches' => ['matches'], 'live' => ['live'], 'news' => ['news/sport']];
    }

    public function test_teg_sahifasi_hreflangi_tegni_saqlaydi(): void
    {
        $tag = NewsTag::create(['name' => 'Arsenal', 'slug' => 'arsenal']);
        $this->news(['en' => 'a'])->tags()->attach($tag);
        $this->news(['en' => 'b'])->tags()->attach($tag);

        $html = $this->get('/en/news/tag/arsenal')->assertOk()->getContent();

        $this->assertSame(url('/uz/news/tag/arsenal'), $this->hreflangs($html)['uz']);
    }

    /* ── o'qish vaqti ── */

    #[DataProvider('readingTexts')]
    public function test_oqish_vaqti_har_qanday_alifboda(string $content, int $minutes): void
    {
        $this->assertSame($minutes, (new NewsTranslation)->forceFill(['content' => $content])->readingMinutes());
    }

    /** @return array<string, array{string, int}> */
    public static function readingTexts(): array
    {
        return [
            'lotin' => ['<p>'.str_repeat('word ', 401).'</p>', 3],
            'kirill' => ['<p>'.str_repeat('слово ', 401).'</p>', 3],
            'arab (harakatli)' => ['<p>'.str_repeat('مُبَاراة ', 401).'</p>', 3],
            'teg chegarasi' => [str_repeat('<p>gol</p>', 401), 3],
            'tutuq belgisi bitta so\'z' => [str_repeat("o'yin ", 200), 1],
            'nbsp ajratadi' => [str_repeat('gol&nbsp;', 401), 3],
            '&amp; so\'z emas' => [str_repeat('gol &amp; pas ', 100), 1],
            'bo\'sh' => ['', 1],
        ];
    }

    public function test_oqish_vaqti_sahifada_chiqadi(): void
    {
        $this->news(['ru' => 'odin']);
        $news = $this->news(['ru' => 'dlinnaya'], content: '<p>'.str_repeat('слово ', 900).'</p>');

        $this->get("/ru/news/{$news->id}-dlinnaya.html")->assertOk()->assertViewHas('readingTime', 5);
    }

    /* ── statik sahifalar ── */

    #[DataProvider('staticPages')]
    public function test_statik_sahifa_metasi_tarjima_qilingan(string $page): void
    {
        $titles = $descriptions = [];

        foreach (['en', 'uz', 'ru', 'es', 'ar'] as $locale) {
            $html = $this->get("/{$locale}/{$page}")->assertOk()->getContent();

            preg_match('/<title>(.*?)<\/title>/', $html, $title);
            preg_match('/<meta name="description" content="(.*?)">/', $html, $description);
            $titles[] = $title[1];
            $descriptions[] = $description[1];

            $hreflangs = $this->hreflangs($html);
            $this->assertCount(6, $hreflangs);
            $this->assertSame(url("/uz/{$page}"), $hreflangs['uz']);
            $this->assertSame(route($page, ['locale' => $locale]), $hreflangs[$locale]);
        }

        $this->assertCount(5, array_unique($titles));
        $this->assertCount(5, array_unique($descriptions));
    }

    /** @return array<string, array{string}> */
    public static function staticPages(): array
    {
        return array_map(fn (string $p): array => [$p], [
            'privacy' => 'privacy', 'terms' => 'terms', 'dmca' => 'dmca', 'help' => 'help', 'contact' => 'contact',
        ]);
    }

    /* ── tarjima yozuvchisi ── */

    /** Ilgari bu yo'l mavjud bo'lmagan `$this->importId` ga murojaat qilib yiqilardi. */
    public function test_tarjima_slugga_aylanmasa_ham_yoziladi(): void
    {
        $id = Language::where('code', 'uz')->value('id');
        $this->news(['uz' => 'news']);

        $import = NewsImport::create([
            'source_url' => 'https://a.test/1', 'source_title' => 'T', 'source_content' => 'C', 'status' => 'processing',
        ]);
        $article = TranslatedArticle::fromArray(['translations' => ['uz' => [
            'title' => '⚽', 'slug' => '⚽', 'body' => '<p>x</p>', 'meta_description' => 'm',
        ]]]);

        $newsId = (new TranslationWriter)->persist($import, $article, app(LanguageService::class));

        $this->assertSame('news-2', NewsTranslation::where('news_id', $newsId)->where('language_id', $id)->value('slug'));
    }

    /** Plagin yo'q edi: `prose` sinflari jim ishlamay, abzas va sarlavhalar yopishib qolgandi. */
    public function test_maqola_matnini_bezaydigan_plagin_ulangan(): void
    {
        $this->assertStringContainsString("@plugin '@tailwindcss/typography';", file_get_contents(resource_path('css/app.css')));
        $this->assertArrayHasKey(
            '@tailwindcss/typography',
            json_decode(file_get_contents(base_path('package.json')), true)['devDependencies'],
        );
    }

    public function test_maqola_sahifasida_rasm_yoki_sport_foni_chiqadi(): void
    {
        $sport = SportsCategory::factory()->create(['icon' => 'fa-basketball']);
        $attrs = ['sports_category_id' => $sport->id];
        $news = $this->news(['ru' => 'a'], $attrs + ['published_at' => '2026-05-09 12:00:00', 'image_path' => 'https://x.test/a.jpg']);
        // Ikki yozuv: lazy loading himoyasi bitta qatorda ishlamaydi
        $this->news(['ru' => 'b'], $attrs + ['image_path' => 'https://x.test/b.jpg']);
        $this->news(['ru' => 'c'], $attrs);

        $html = $this->get("/ru/news/{$news->id}-a.html")->assertOk()->getContent();

        $this->assertStringContainsString('<img src="https://x.test/a.jpg"', $html);
        // b ikki joyda: o'xshash maqolalar va yon ustun
        $this->assertSame(2, substr_count($html, '<img src="https://x.test/b.jpg"'));
        // Sarlavhadagi belgi + 5 ta rasm foni
        $this->assertSame(6, substr_count($html, 'fa-solid fa-basketball'));
        $this->assertStringContainsString('9 мая 2026', $html);
    }

    public function test_admin_tashqi_rasm_manzilini_buzmaydi(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $news = $this->news(['en' => 'a'], ['image_path' => 'https://x.test/a.jpg']);
        $this->news(['en' => 'b']);

        $this->get(route('admin.news.index'))->assertOk()->assertSee('src="https://x.test/a.jpg"', false);
        $this->get(route('admin.news.edit', $news))->assertOk()->assertDontSee('storage/https:', false);
    }
}
