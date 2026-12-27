<?php

namespace Tests\Feature;

use App\Jobs\ParseFeedJob;
use App\Models\NewsCategory;
use App\Models\NewsImport;
use App\Models\NewsSource;
use App\Services\News\FeedParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * `news:parse` — dispatcher va `FeedParser`.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * Buyruq 63 ta manbani KETMA-KET aylanib chiqardi: har manba uchun RSS
 * so'rovi + 5 tagacha maqolaning to'liq HTML'i. Eng yomon holatda
 * ~106 daqiqa, cron oynasi esa 30 daqiqa — ya'ni `withoutOverlapping()`
 * keyingi yurishlarni JIMGINA o'tkazib yuborardi. Nosozlik yozilmasdi,
 * shunchaki yangiliklar kelmay qolardi.
 *
 * Endi har manba alohida job. Shu testlar quyidagilarni qo'riqlaydi:
 *   • dispatcher HAQIQATAN job tashlaydi (yana ketma-ket aylanib qolmasin);
 *   • `--sync` va `--dry-run` navbatdan O'TMAYDI (ularning butun ma'nosi —
 *     natijani shu yerda ko'rsatish);
 *   • bitta manbaning yiqilishi qolganini to'xtatmaydi.
 *
 * TARMOQQA CHIQMAYDI: `Http::fake()` + `preventStrayRequests()`.
 */
class NewsParseDispatcherTest extends TestCase
{
    use RefreshDatabase;

    private const RSS = <<<'XML'
<?xml version="1.0"?>
<rss version="2.0">
  <channel>
    <item>
      <title>Arsenal beat Chelsea</title>
      <link>https://feed.test/article-1</link>
      <description>Short description</description>
      <pubDate>Mon, 22 Dec 2026 10:00:00 GMT</pubDate>
    </item>
  </channel>
</rss>
XML;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'news_sources.user_agent' => 'SportTV.pro/1.0',
            'news_sources.fetch_timeout' => 5,
            'news_sources.min_content_length' => 50,
            'news_sources.max_items_per_source' => 5,
            'news_sources.keyword_tags' => ['arsenal' => 'arsenal', 'nba' => 'nba'],
        ]);

        // Manbalar BAZADAN o'qiladi (config'dan emas) — 7.5 da ko'chirilgan.
        // Shuning uchun testlar ham qator yaratadi, config'ga yozmaydi.
        NewsSource::create(['name' => 'Feed A', 'rss' => 'https://feed.test/a.xml', 'language' => 'en', 'enabled' => true, 'sort_order' => 1]);
        NewsSource::create(['name' => 'Feed B', 'rss' => 'https://feed.test/b.xml', 'language' => 'en', 'enabled' => true, 'sort_order' => 2]);
        NewsSource::create(['name' => 'Feed OFF', 'rss' => 'https://feed.test/off.xml', 'language' => 'en', 'enabled' => false, 'sort_order' => 3]);
    }

    private function fakeFeed(): void
    {
        $article = '<html><body><article>'
            .str_repeat('<p>Arsenal beat Chelsea 2:1 at the Emirates Stadium last night.</p>', 5)
            .'</article></body></html>';

        Http::fake([
            'feed.test/*.xml' => Http::response(self::RSS, 200),
            'feed.test/article-*' => Http::response($article, 200),
        ]);
    }

    /* ───────────────── dispatcher ───────────────── */

    /** Sukut bo'yicha HAR MANBA uchun alohida job tashlanadi. */
    public function test_har_manba_uchun_alohida_job_tashlanadi(): void
    {
        Queue::fake();

        $this->artisan('news:parse')->assertSuccessful();

        // Faqat YOQILGAN manbalar: "Feed OFF" hisobga olinmaydi.
        Queue::assertPushed(ParseFeedJob::class, 2);

        Queue::assertPushed(ParseFeedJob::class, fn ($job) => $job->source['name'] === 'Feed A');
        Queue::assertPushed(ParseFeedJob::class, fn ($job) => $job->source['name'] === 'Feed B');
        Queue::assertNotPushed(ParseFeedJob::class, fn ($job) => $job->source['name'] === 'Feed OFF');
    }

    public function test_source_filtri_faqat_bitta_job_tashlaydi(): void
    {
        Queue::fake();

        $this->artisan('news:parse', ['--source' => 'Feed B'])->assertSuccessful();

        Queue::assertPushed(ParseFeedJob::class, 1);
        Queue::assertPushed(ParseFeedJob::class, fn ($job) => $job->source['name'] === 'Feed B');
    }

    /**
     * `--sync` va `--dry-run` navbatdan O'TMASLIGI kerak: ularning butun
     * ma'nosi natijani SHU YERDA ko'rsatish, navbatda esa konsol yo'q.
     */
    public function test_sync_va_dry_run_navbatga_tashlamaydi(): void
    {
        $this->fakeFeed();

        Queue::fake();

        $this->artisan('news:parse', ['--sync' => true])->assertSuccessful();
        $this->artisan('news:parse', ['--dry-run' => true])->assertSuccessful();

        Queue::assertNothingPushed();
    }

    /* ───────────────── ketma-ket yo'l ───────────────── */

    public function test_sync_haqiqatan_import_yozadi(): void
    {
        $this->fakeFeed();

        $this->artisan('news:parse', ['--sync' => true])->assertSuccessful();

        // Ikkala manba ham bir xil maqolaga ishora qiladi — `source_url`
        // bo'yicha dublikat tekshiruvi tufayli faqat BITTA yozuv bo'lishi kerak.
        $this->assertSame(1, NewsImport::count());

        $import = NewsImport::sole();
        $this->assertSame('https://feed.test/article-1', $import->source_url);
        $this->assertSame('Arsenal beat Chelsea', $import->source_title);
        $this->assertSame('pending', $import->status);
        $this->assertContains('arsenal', $import->metadata['suggested_tags']);
    }

    public function test_dry_run_bazaga_yozmaydi(): void
    {
        $this->fakeFeed();

        $this->artisan('news:parse', ['--dry-run' => true])
            ->expectsOutputToContain('[DRY-RUN]')
            ->assertSuccessful();

        $this->assertSame(0, NewsImport::count());
    }

    /**
     * HAMMA manba bo'sh qaytsa — bu nosozlik (tarmoq yo'q, User-Agent
     * bloklangan, config buzilgan). Cron qizarishi KERAK, aks holda
     * yangilik oqimi to'xtaganini hech kim bilmaydi.
     */
    public function test_hamma_manba_bosh_bolsa_failure(): void
    {
        Http::fake(['feed.test/*' => Http::response('', 500)]);

        $this->artisan('news:parse', ['--sync' => true])->assertFailed();
    }

    /** Bitta manbaning yiqilishi qolganini TO'XTATMASLIGI kerak. */
    public function test_bitta_manba_yiqilsa_qolgani_oqiladi(): void
    {
        $article = '<html><body><article>'
            .str_repeat('<p>Arsenal beat Chelsea 2:1 at the Emirates Stadium last night.</p>', 5)
            .'</article></body></html>';

        Http::fake([
            'feed.test/a.xml' => Http::response('', 500),   // A yiqildi
            'feed.test/b.xml' => Http::response(self::RSS, 200),
            'feed.test/*' => Http::response($article, 200),
        ]);

        $this->artisan('news:parse', ['--sync' => true])->assertSuccessful();

        $this->assertSame(1, NewsImport::count(), 'B manbasi o\'qilmadi.');
    }

    /* ───────────────── kategoriya ───────────────── */

    /**
     * Kategoriya SLUG bo'yicha topiladi, qattiq yozilgan ID bo'yicha emas.
     *
     * Ilgari `detectNewsCategory()` 1..4 ID larini qaytarardi. O'sha
     * qatorlar bo'lmasa (o'chirilgan, qayta yaratilgan yoki yangi muhitda
     * hali seed qilinmagan) `NewsImport::create()` FK buzilishi bilan
     * yiqilardi, xato esa `catch` da yutilib maqola JIMGINA yo'qolardi.
     * Shu test aynan o'sha holatni modellashtiradi: bazada birorta ham
     * kategoriya yo'q.
     */
    public function test_kategoriya_yoq_bolsa_ham_maqola_saqlanadi(): void
    {
        $this->fakeFeed();

        $this->assertSame(0, NewsCategory::count(), 'Test sharti: kategoriya bo\'lmasligi kerak.');

        $this->artisan('news:parse', ['--sync' => true])->assertSuccessful();

        $import = NewsImport::sole();

        $this->assertNull($import->news_category_id, 'Mavjud bo\'lmagan kategoriya ID yozilgan.');
        $this->assertSame('pending', $import->status);
    }

    /** Kategoriya BOR bo'lsa — to'g'ri slug tanlanadi. */
    public function test_kategoriya_slug_boyicha_tanlanadi(): void
    {
        $this->fakeFeed();

        $results = NewsCategory::create(['name' => 'Match Results', 'slug' => 'match-results']);
        NewsCategory::create(['name' => 'Breaking', 'slug' => 'breaking']);

        $this->artisan('news:parse', ['--sync' => true])->assertSuccessful();

        // Sarlavha "Arsenal beat Chelsea" — `\bbeats?\b` naqshi mos keladi.
        $this->assertSame($results->id, NewsImport::sole()->news_category_id);
    }

    /* ───────────────── job ───────────────── */

    public function test_job_parserni_chaqiradi_va_import_yozadi(): void
    {
        $this->fakeFeed();

        $job = new ParseFeedJob(['name' => 'Feed A', 'rss' => 'https://feed.test/a.xml', 'language' => 'en']);

        $job->handle(app(FeedParser::class));

        $this->assertSame(1, NewsImport::count());
    }

    /** Qulf MANBA bo'yicha — nomi bir xil bo'lmagan joblar bir-birini to'smasin. */
    public function test_job_qulfi_manba_boyicha(): void
    {
        $a = new ParseFeedJob(['name' => 'Feed A', 'rss' => 'https://feed.test/a.xml']);
        $b = new ParseFeedJob(['name' => 'Feed B', 'rss' => 'https://feed.test/b.xml']);

        $keyOf = function (ParseFeedJob $job): string {
            $middleware = $job->middleware()[0];
            $property = new \ReflectionProperty($middleware, 'key');

            return (string) $property->getValue($middleware);
        };

        $this->assertNotSame($keyOf($a), $keyOf($b), 'Ikki manba bitta qulfni baham ko\'ryapti.');
        $this->assertSame($keyOf($a), $keyOf(new ParseFeedJob(['name' => 'Feed A'])));
    }
}
