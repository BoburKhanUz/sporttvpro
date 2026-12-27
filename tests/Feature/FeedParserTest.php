<?php

namespace Tests\Feature;

use App\Models\NewsImport;
use App\Services\News\FeedParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeedParserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function feed(string $title, string $content): string
    {
        return '<?xml version="1.0"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><item>'
            ."<title>{$title}</title><link>https://feed.test/a</link>"
            ."<content:encoded><![CDATA[{$content}]]></content:encoded></item></channel></rss>";
    }

    /** Haqiqiy lenta: sahifadan matn chiqmaydi, to'liq matn `content:encoded` da. */
    public function test_tribuna_matni_lentadan_olinadi(): void
    {
        Http::fake([
            'tribuna.uz/rss.xml' => Http::response(file_get_contents(base_path('tests/Fixtures/news/tribuna-uz.xml'))),
            'tribuna.uz/news/*' => Http::response('<html><body></body></html>'),
        ]);

        $stats = app(FeedParser::class)->parse(['name' => 'Tribuna', 'rss' => 'https://tribuna.uz/rss.xml', 'language' => 'uz']);

        $this->assertSame([2, 0], [$stats['saved'], $stats['too_short']]);

        $import = NewsImport::orderBy('id')->firstOrFail();
        $this->assertSame('uz', $import->source_language);
        $this->assertStringStartsWith('https://content-cdn.tribuna.uz/', $import->source_image_url);
        $this->assertStringContainsString("\n", $import->source_content);
        $this->assertStringNotContainsString('<p>', $import->source_content);
    }

    public function test_sahifa_matni_lentadagidan_ustun(): void
    {
        Http::fake([
            'feed.test/rss' => Http::response($this->feed('Sarlavha', str_repeat('<p>Lentadagi matn.</p>', 40))),
            'feed.test/a' => Http::response('<html><body><article>'.str_repeat('<p>Sahifadagi to\'liq matn, yetarlicha uzun gap.</p>', 20).'</article></body></html>'),
        ]);

        app(FeedParser::class)->parse(['rss' => 'https://feed.test/rss']);

        $content = NewsImport::firstOrFail()->source_content;
        $this->assertStringContainsString('Sahifadagi', $content);
        $this->assertStringNotContainsString('Lentadagi', $content);
        // Sahifadagi abzaslar ham yopishib qolmasin: "gap.Sahifadagi".
        $this->assertStringNotContainsString('gap.Sahifadagi', $content);
        $this->assertStringContainsString("gap.\n", $content);
    }

    public function test_ikkalasi_ham_qisqa_bolsa_saqlanmaydi(): void
    {
        Http::fake([
            'feed.test/rss' => Http::response($this->feed('Sarlavha', '<p>Qisqa.</p>')),
            'feed.test/a' => Http::response('<html><body></body></html>'),
        ]);

        $this->assertSame(1, app(FeedParser::class)->parse(['rss' => 'https://feed.test/rss'])['too_short']);
        $this->assertSame(0, NewsImport::count());
    }

    public function test_sarlavha_tozalanadi(): void
    {
        Http::fake([
            'feed.test/rss' => Http::response($this->feed("\n   Juventus &amp;#8216;offered&amp;#8217;\n  to United ", str_repeat('<p>Lentadagi matn.</p>', 40))),
            'feed.test/a' => Http::response('', 403),
        ]);

        app(FeedParser::class)->parse(['rss' => 'https://feed.test/rss']);

        $this->assertSame('Juventus ‘offered’ to United', NewsImport::firstOrFail()->source_title);
    }
}
