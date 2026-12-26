<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\News;
use App\Models\NewsTranslation;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * MAQOLA MATNI XSS'DAN TOZALANADI.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * `news_translations.content` shablonda XOM chiqadi:
 *     {!! $tr->content !!}   (resources/views/pages/news/show.blade.php)
 * ya'ni unda nima bo'lsa brauzer shuni bajaradi.
 *
 * Unga uch yo'ldan ma'lumot kiradi: admin paneli, Claude tarjimasi va
 * tashqi n8n API. Ilgari faqat admin yo'li `strip_tags($html, $allowed)`
 * bilan tozalanardi — u esa TEGLARNI filtrlaydi, ATRIBUTLARNI emas:
 * `<a>` ruxsat etilgani uchun `<a onclick="...">` bemalol o'tardi.
 *
 * Tozalash endi modelda (NewsTranslation::setContentAttribute), shuning
 * uchun bu testlar ham modeldan boshlanadi — qaysi controller yozishidan
 * qat'i nazar natija bir xil.
 *
 * QOIDA: bu testlardan birortasini ham "yumshatmang". Agar yangi teg
 * kerak bo'lsa — config/purifier.php dagi `news` profiliga ONGLI ravishda
 * qo'shing va nega xavfsizligini izohlang.
 */
class NewsContentSanitizationTest extends TestCase
{
    use RefreshDatabase;

    private function write(string $html): string
    {
        $language = Language::firstOrCreate(
            // languages.code — varchar(5): uzunroq kod SQLite'da o'tadi, Postgres'da yiqiladi
            ['code' => 'xx'],
            ['name' => 'T', 'status' => true, 'sort_order' => 1],
        );

        $news = News::create([
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now(),
        ]);

        $translation = NewsTranslation::create([
            'news_id' => $news->id,
            'language_id' => $language->id,
            'title' => 'T',
            'slug' => 'slug-'.uniqid(),
            'content' => $html,
        ]);

        return (string) $translation->fresh()->content;
    }

    /* ───────────────── xavfli narsalar O'TMAYDI ───────────────── */

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function xssPayloads(): array
    {
        return [
            'script tegi' => ['<p>Salom</p><script>alert(1)</script>', 'script'],
            'onclick atributi' => ['<a href="https://a.test" onclick="alert(1)">link</a>', 'onclick'],
            'onerror atributi' => ['<img src="x" onerror="alert(1)">', 'onerror'],
            'onload atributi' => ['<body onload="alert(1)">matn</body>', 'onload'],
            'javascript: sxemasi' => ['<a href="javascript:alert(1)">link</a>', 'javascript:'],
            'data: sxemasi' => ['<a href="data:text/html;base64,PHM=">link</a>', 'data:'],
            'iframe' => ['<iframe src="https://evil.test"></iframe>', 'iframe'],
            'object' => ['<object data="evil.swf"></object>', '<object'],
            'embed' => ['<embed src="evil.swf">', '<embed'],
            'form' => ['<form action="https://evil.test"><input name="p"></form>', '<form'],
            'style tegi' => ['<style>body{display:none}</style>', '<style'],
            'inline style' => ['<p style="position:fixed;top:0;width:100%">x</p>', 'style='],
            'svg onload' => ['<svg onload="alert(1)"></svg>', 'onload'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.test">', '<meta'],
            'base tegi' => ['<base href="https://evil.test/">', '<base'],
        ];
    }

    /**
     * @dataProvider xssPayloads
     */
    public function test_xavfli_yuklama_otmaydi(string $payload, string $forbidden): void
    {
        $result = $this->write($payload);

        $this->assertStringNotContainsStringIgnoringCase(
            $forbidden,
            $result,
            "XSS yuklamasi o'tib ketdi.\n  kirish : {$payload}\n  natija : {$result}"
        );
    }

    /** `strip_tags` AYNAN shu holatda yiqilardi — teg ruxsat etilgan, atribut xavfli. */
    public function test_ruxsat_etilgan_tegdagi_xavfli_atribut_olib_tashlanadi(): void
    {
        $result = $this->write('<a href="https://ok.test" onclick="steal()" onmouseover="x()">link</a>');

        $this->assertStringContainsString('ok.test', $result, 'Havolaning o\'zi yo\'qolmasligi kerak edi.');
        $this->assertStringNotContainsString('onclick', $result);
        $this->assertStringNotContainsString('onmouseover', $result);
    }

    /* ───────────────── kerakli narsalar QOLADI ───────────────── */

    /**
     * Tozalash maqolani BUZMASLIGI kerak. Bu test "xavfsizlik uchun
     * hammasini o'chirib tashladik" degan yechimni to'sadi — undan keyin
     * sayt matnsiz qolardi.
     */
    public function test_oddiy_maqola_belgilari_saqlanadi(): void
    {
        $html = '<h2>Sarlavha</h2>'
            .'<p>Oddiy <strong>qalin</strong> va <em>qiya</em> matn.</p>'
            .'<ul><li>Birinchi</li><li>Ikkinchi</li></ul>'
            .'<blockquote>Iqtibos</blockquote>'
            .'<a href="https://sporttv.pro/news">havola</a>'
            .'<img src="https://cdn.test/photo.jpg" alt="rasm">'
            .'<table><tbody><tr><td>katak</td></tr></tbody></table>';

        $result = $this->write($html);

        foreach (['<h2>', '<strong>', '<em>', '<ul>', '<li>', '<blockquote>', '<table>', '<td>'] as $tag) {
            $this->assertStringContainsString($tag, $result, "Kerakli teg yo'qoldi: {$tag}");
        }

        $this->assertStringContainsString('Sarlavha', $result);
        $this->assertStringContainsString('https://sporttv.pro/news', $result);
        $this->assertStringContainsString('https://cdn.test/photo.jpg', $result);
        $this->assertStringContainsString('alt="rasm"', $result);
    }

    /** Idempotent: qayta saqlash matnni buzmasligi kerak. */
    public function test_qayta_tozalash_matnni_buzmaydi(): void
    {
        $once = $this->write('<p>Matn <strong>qalin</strong> va <a href="https://a.test">havola</a>.</p>');
        $twice = $this->write($once);

        $this->assertSame($once, $twice, 'Ikkinchi tozalash natijani o\'zgartirdi — idempotent emas.');
    }

    /**
     * Bo'sh qiymat yiqitmasligi kerak.
     *
     * `content` ustuni bazada NOT NULL, ya'ni null hech qachon saqlanmaydi.
     * Lekin mutator baribir null'ni qabul qila olishi kerak: u `fill()`
     * paytida, INSERT dan OLDIN chaqiriladi, ya'ni null bu yergacha yetib
     * keladi va `clean(null)` TypeError bergan bo'lardi.
     */
    public function test_bosh_qiymat_yiqitmaydi(): void
    {
        $this->assertSame('', $this->write(''));

        // Mutatorning o'zi — bazaga yozmasdan.
        $model = new NewsTranslation;
        $model->content = null;
        $this->assertNull($model->getAttributes()['content']);

        $model->content = '';
        $this->assertSame('', $model->getAttributes()['content']);
    }

    /* ───────────────── sahifada ham xavfsizmi ───────────────── */

    /**
     * Model tozalaydi, lekin shablon `{!! !!}` ishlatadi — zanjirni
     * OXIRIGACHA tekshiramiz: haqiqiy HTTP javobda skript bo'lmasin.
     */
    public function test_sahifada_skript_chiqmaydi(): void
    {
        $this->seed(LanguageSeeder::class);

        $language = Language::where('code', 'en')->firstOrFail();

        $news = News::create([
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now()->subHour(),
        ]);

        NewsTranslation::create([
            'news_id' => $news->id,
            'language_id' => $language->id,
            'title' => 'Arsenal win',
            'slug' => 'arsenal-win',
            'excerpt' => 'x',
            'content' => '<p>Haqiqiy matn</p><script>alert(1)</script>'
                .'<a href="javascript:alert(2)">bos</a>',
        ]);

        $html = $this->get("/en/news/{$news->id}-arsenal-win.html")->assertOk()->getContent();

        $this->assertStringContainsString('Haqiqiy matn', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('javascript:alert(2)', $html);
    }
}
