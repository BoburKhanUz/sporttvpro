<?php

namespace Tests\Feature;

use App\Models\NewsSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RSS manbalar admin paneli va DB modeli.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * 63 ta manba `config/news_sources.php` da qattiq yozilgan edi: manba
 * qo'shish, o'chirish yoki URL tuzatish uchun DEPLOY kerak bo'lardi.
 *
 * Config'dan ko'chirishda IKKITA haqiqiy xato topildi — ikkita manba bir
 * xil RSS URL ga ishora qilardi ("Sky Sports – Basketball" futbol
 * lentasiga, "BBC Sport – Ice Hockey" qishki sport lentasiga). Ya'ni
 * basketbol va xokkey maqolalari HECH QACHON kelmagan. Shuning uchun
 * `rss` ustuni UNIQUE va bu testlar o'shani qo'riqlaydi.
 */
class NewsSourceAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function source(array $attributes = []): NewsSource
    {
        static $n = 0;
        $n++;

        return NewsSource::create(array_merge([
            'name' => "Feed {$n}",
            'rss' => "https://feed{$n}.test/rss.xml",
            'language' => 'en',
            'enabled' => true,
        ], $attributes));
    }

    /* ───────────────── kirish huquqi ───────────────── */

    public function test_mehmon_kira_olmaydi(): void
    {
        $this->get('/admin/news-sources')->assertRedirect();
    }

    public function test_oddiy_foydalanuvchi_kira_olmaydi(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/admin/news-sources')
            ->assertForbidden();
    }

    /* ───────────────── CRUD ───────────────── */

    public function test_royxat_korinadi(): void
    {
        $this->source(['name' => 'BBC Sport']);

        $this->actingAs($this->admin())
            ->get('/admin/news-sources')
            ->assertOk()
            ->assertSee('BBC Sport');
    }

    public function test_manba_qoshiladi(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/news-sources', [
                'name' => 'Yangi manba',
                'rss' => 'https://yangi.test/feed.xml',
                'language' => 'en',
                'enabled' => '1',
                'default_tags' => 'premier-league, england',
            ])
            ->assertRedirect(route('admin.news-sources.index'));

        $source = NewsSource::where('rss', 'https://yangi.test/feed.xml')->sole();

        $this->assertSame('Yangi manba', $source->name);
        $this->assertTrue($source->enabled);
        // Vergul bilan ajratilgan matn JSON massivga aylanishi kerak.
        $this->assertSame(['premier-league', 'england'], $source->default_tags);
    }

    /**
     * DUBLIKAT URL QABUL QILINMASLIGI KERAK.
     *
     * Config'da aynan shu xato bor edi: ikkita manba bir xil URL ga ishora
     * qilardi, natijada bir lenta ikki marta so'ralib, ikkinchi sportning
     * maqolalari umuman kelmasdi.
     */
    public function test_dublikat_rss_url_qabul_qilinmaydi(): void
    {
        $this->source(['rss' => 'https://band.test/feed.xml']);

        $this->actingAs($this->admin())
            ->post('/admin/news-sources', [
                'name' => 'Boshqa nom, bir xil URL',
                'rss' => 'https://band.test/feed.xml',
                'language' => 'en',
            ])
            ->assertSessionHasErrors('rss');

        $this->assertSame(1, NewsSource::where('rss', 'https://band.test/feed.xml')->count());
    }

    /** Tahrirlashda O'ZINING url'i dublikat deb hisoblanmasligi kerak. */
    public function test_tahrirlashda_oz_url_dublikat_emas(): void
    {
        $source = $this->source(['rss' => 'https://meniki.test/feed.xml']);

        $this->actingAs($this->admin())
            ->put("/admin/news-sources/{$source->id}", [
                'name' => 'Yangilangan nom',
                'rss' => 'https://meniki.test/feed.xml',
                'language' => 'en',
                'enabled' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Yangilangan nom', $source->fresh()->name);
    }

    public function test_manba_ochiriladi(): void
    {
        $source = $this->source();

        $this->actingAs($this->admin())
            ->delete("/admin/news-sources/{$source->id}")
            ->assertRedirect();

        $this->assertNull(NewsSource::find($source->id));
    }

    /* ───────────────── salomatlik ───────────────── */

    /**
     * Salomatlik ustunlari FORMADAN o'zgarmasligi kerak.
     *
     * Ularni faqat `news:check-sources` yozadi. Qo'lda o'zgartirish mumkin
     * bo'lsa, ko'rsatkichga ishonib bo'lmasdi.
     */
    public function test_salomatlik_ustunlari_formadan_ozgarmaydi(): void
    {
        $source = $this->source(['fail_count' => 3]);

        $this->actingAs($this->admin())
            ->put("/admin/news-sources/{$source->id}", [
                'name' => $source->name,
                'rss' => $source->rss,
                'language' => 'en',
                'enabled' => '1',
                // Buzg'unchi qiymatlar — e'tiborga olinmasligi kerak.
                'fail_count' => 0,
                'last_status' => 200,
            ])
            ->assertRedirect();

        $this->assertSame(3, $source->fresh()->fail_count, 'fail_count formadan o\'zgardi.');
    }

    /** Alohida tugma: URL tuzatilgandan keyin hisobni tozalash. */
    public function test_nosozlik_hisobi_tozalanadi(): void
    {
        $source = $this->source(['fail_count' => 5, 'last_error' => 'HTTP 403']);

        $this->actingAs($this->admin())
            ->post("/admin/news-sources/{$source->id}/reset-health")
            ->assertRedirect();

        $fresh = $source->fresh();
        $this->assertSame(0, $fresh->fail_count);
        $this->assertNull($fresh->last_error);
    }

    /* ───────────────── model ───────────────── */

    public function test_unhealthy_scope_chegaradan_oshganlarni_beradi(): void
    {
        $this->source(['fail_count' => 0]);
        $this->source(['fail_count' => NewsSource::UNHEALTHY_AFTER - 1]);
        $bad = $this->source(['fail_count' => NewsSource::UNHEALTHY_AFTER]);

        $unhealthy = NewsSource::unhealthy()->get();

        $this->assertCount(1, $unhealthy);
        $this->assertSame($bad->id, $unhealthy->first()->id);
    }

    /**
     * Bir martalik nosozlik manbani "nosog'lom" qilmasligi kerak — RSS
     * hostlari vaqtincha yiqilib turishi odatiy hol.
     */
    public function test_bir_martalik_nosozlik_manbani_ochirmaydi(): void
    {
        $source = $this->source(['fail_count' => 1]);

        $this->assertTrue($source->is_healthy);
    }

    public function test_parser_massivi_eski_config_shaklida(): void
    {
        $source = $this->source(['default_tags' => ['nba']]);

        $array = $source->toParserArray();

        // Kalitlar ESKI config shakli bilan bir xil bo'lishi shart —
        // FeedParser o'zgarmasligi kerak.
        $this->assertSame(
            ['id', 'name', 'rss', 'language', 'sports_category_id', 'news_category_id', 'default_tags', 'enabled'],
            array_keys($array),
        );
        $this->assertSame(['nba'], $array['default_tags']);
    }

    /* ───────────────── buyruq DB'dan o'qiydimi ───────────────── */

    public function test_news_parse_bazadan_oqiydi(): void
    {
        // Config'da manba BOR, lekin bazada YO'Q → hech narsa topilmasligi
        // kerak. Bu buyruq haqiqatan DB'ga o'tganini isbotlaydi.
        config(['news_sources.sources' => [
            ['name' => 'Config dagi manba', 'rss' => 'https://config.test/f.xml', 'enabled' => true],
        ]]);

        $this->artisan('news:parse')
            ->expectsOutputToContain('Hech qanday manba topilmadi')
            ->assertSuccessful();
    }
}
