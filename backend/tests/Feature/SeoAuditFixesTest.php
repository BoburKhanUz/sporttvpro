<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Language;
use App\Models\League;
use App\Models\News;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Stream;
use App\Models\Team;
use App\Support\LogoUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** docs/SPORTTV_PRO_AUDIT.md dagi topilmalar qaytib kelmasin. */
class SeoAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private SportsCategory $sport;

    private Language $uz;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-27 09:00:00');

        $this->uz = Language::create(['code' => 'uz', 'name' => 'Uzbek', 'native_name' => "O'zbekcha", 'direction' => 'ltr', 'status' => true, 'is_default' => true]);
        Language::create(['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'status' => true]);
        $this->sport = SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true, 'sort_order' => 1]);
    }

    private function team(string $name, array $extra = []): Team
    {
        return Team::create(['name' => $name, 'slug' => str($name)->slug(), 'sports_category_id' => $this->sport->id] + $extra);
    }

    private function match(array $extra = []): SportMatch
    {
        static $n = 0;
        $n++;

        return SportMatch::create($extra + [
            'home_team_id' => $this->team("Uy {$n}")->id,
            'away_team_id' => $this->team("Mehmon {$n}")->id,
            'slug' => "uy-{$n}-vs-mehmon-{$n}",
            'sports_category_id' => $this->sport->id,
            'kickoff_at' => '2026-12-28 15:00:00',
            'status' => 'scheduled',
        ]);
    }

    private function channel(int $n): Channel
    {
        $channel = Channel::create(['name' => "Kanal {$n}", 'slug' => "kanal-{$n}", 'sports_category_id' => $this->sport->id, 'is_active' => true]);
        Stream::create(['channel_id' => $channel->id, 'label' => 'HD', 'url' => "https://cdn.example.com/{$n}.m3u8", 'is_active' => true, 'health_status' => 1]);

        return $channel;
    }

    private function article(int $n): News
    {
        $news = News::create(['status' => 'published', 'published_at' => now()->subMinutes($n), 'sports_category_id' => $this->sport->id]);
        NewsTranslation::create(['news_id' => $news->id, 'language_id' => $this->uz->id, 'title' => "Maqola {$n}", 'slug' => "maqola-{$n}", 'content' => '<p>Matn</p>', 'excerpt' => 'Qisqa']);

        return $news;
    }

    private function xpath(string $url): \DOMXPath
    {
        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8">'.$this->get($url)->assertOk()->getContent());

        return new \DOMXPath($page);
    }

    private function value(string $url, string $query): string
    {
        return $this->xpath($url)->evaluate("string({$query})");
    }

    /** @return array<string, array<string, mixed>> JSON-LD, `@type` bo'yicha */
    private function schemas(string $url): array
    {
        $found = [];
        foreach ($this->xpath($url)->query('//script[@type="application/ld+json"]') as $node) {
            $data = json_decode($node->textContent, true, flags: JSON_THROW_ON_ERROR);
            // Blade'da `@context` nomli buyruq bor: qochirilmasa kalit PHP kodga aylanib,
            // belgi JSON sifatida to'g'ri, lekin qidiruv tizimi uchun ma'nosiz bo'ladi.
            $this->assertSame('https://schema.org', $data['@context'] ?? null, $url);
            foreach ($data['@graph'] ?? [$data] as $item) {
                $found[$item['@type']] = $item;
            }
        }

        return $found;
    }

    /* ── Canonical va indekslash ── */

    public function test_keyingi_sahifa_ozini_korsatadi_birinchisini_emas(): void
    {
        foreach (range(1, 25) as $n) {
            $this->channel($n);
            $this->article($n);
        }

        foreach (['/uz/live', '/uz/news'] as $path) {
            $this->assertSame(url($path).'?page=2', $this->value("{$path}?page=2", '//link[@rel="canonical"]/@href'));
            $this->assertSame(url($path), $this->value("{$path}?utm_source=x&page=1", '//link[@rel="canonical"]/@href'));
            $this->get("{$path}?page=3")->assertNotFound();
        }

        $this->assertSame(url('/ar/live').'?page=2', $this->value('/uz/live?page=2', '//link[@hreflang="ar"]/@href'));
        // Arabcha tarjima yo'q, demak ar da 2-sahifa ham yo'q
        $this->assertSame('', $this->value('/uz/news?page=2', '//link[@hreflang="ar"]/@href'));
    }

    public function test_natijalar_kuni_oz_manziliga_ega_bosh_kun_indekslanmaydi(): void
    {
        $this->match(['status' => 'finished', 'kickoff_at' => '2026-12-26 15:00:00', 'home_score' => 1, 'away_score' => 0]);
        $this->match(['status' => 'finished', 'kickoff_at' => '2026-12-20 15:00:00', 'home_score' => 1, 'away_score' => 0]);

        $canonical = '//link[@rel="canonical"]/@href';
        $robots = '//meta[@name="robots"]/@content';
        $this->assertSame(url('/uz/results').'?date=2026-12-20', $this->value('/uz/results?date=2026-12-20', $canonical));
        $this->assertSame(url('/uz/results'), $this->value('/uz/results?date=2026-12-26', $canonical));
        $this->assertSame('max-image-preview:large', $this->value('/uz/results?date=2026-12-20', $robots));
        $this->assertSame('noindex, follow', $this->value('/uz/results?date=2026-12-21', $robots));
    }

    public function test_bosh_sahifalar_indeksga_taklif_qilinmaydi(): void
    {
        SportsCategory::create(['name' => 'Golf', 'slug' => 'golf', 'is_active' => true, 'sort_order' => 2]);
        $this->channel(1);
        $this->match();
        [$one, $two] = [$this->article(1), $this->article(2)];
        [$rare, $common] = [NewsTag::create(['name' => 'Rare', 'slug' => 'rare']), NewsTag::create(['name' => 'Common', 'slug' => 'common'])];
        $one->tags()->attach([$rare->id, $common->id]);
        $two->tags()->attach($common->id);

        $robots = '//meta[@name="robots"]/@content';
        foreach (['live/%s', 'matches/%s', 'news/sport/%s', 'category/%s'] as $path) {
            $this->assertSame('noindex, follow', $this->value('/uz/'.sprintf($path, 'golf'), $robots), $path);
            $this->assertSame('max-image-preview:large', $this->value('/uz/'.sprintf($path, 'football'), $robots), $path);
        }
        $this->assertSame('noindex, follow', $this->value('/uz/news/tag/rare', $robots));
        $this->assertSame('max-image-preview:large', $this->value('/uz/news/tag/common', $robots));

        $this->get('/sitemap-pages.xml')->assertSee('/uz/category/football<', false)->assertDontSee('category/golf', false);
    }

    public function test_sitemap_jadvaldagi_jamoani_qoshadi_va_yolgon_sana_yozmaydi(): void
    {
        $league = League::create(['name' => 'Liga', 'slug' => 'liga', 'sports_category_id' => $this->sport->id, 'provider' => 'espn', 'current_season' => '2026-2027', 'has_standings' => true, 'is_active' => true]);
        Standing::create(['league_id' => $league->id, 'team_id' => $this->team('Jadvalda Bor')->id, 'season' => '2026-2027', 'position' => 1]);
        $this->team('Yetim Yozuv');
        Channel::create(['name' => 'Oqimsiz', 'slug' => 'oqimsiz', 'is_active' => true]);
        $this->channel(1);

        $this->assertSame('Jadvalda Bor', $this->schemas('/uz/standings/liga')['ItemList']['itemListElement'][0]['item']['name']);
        $this->get('/sitemap-teams.xml')->assertSee('/uz/team/jadvalda-bor<', false)->assertDontSee('yetim-yozuv', false);
        $this->get('/sitemap-channels.xml')->assertSee('/uz/channel/kanal-1<', false)->assertDontSee('oqimsiz', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('lastmod', false);
    }

    /* ── Sarlavha va tuzilmali ma'lumot ── */

    public function test_oyin_sarlavhasi_oqim_bolmasa_translyatsiya_vada_qilmaydi(): void
    {
        $plain = $this->match();
        $this->assertStringContainsString('boshlanish vaqti', $this->value("/uz/match/{$plain->slug}", '//title'));
        $this->assertStringNotContainsString('translyatsiya', $this->value("/uz/match/{$plain->slug}", '//title'));

        $streamed = $this->match(['channel_id' => $this->channel(1)->id]);
        $this->assertStringContainsString('jonli translyatsiya', $this->value("/uz/match/{$streamed->slug}", '//title'));

        $done = $this->match(['status' => 'finished', 'kickoff_at' => '2026-12-26 15:00:00', 'home_score' => 2, 'away_score' => 1]);
        $this->assertStringContainsString('2-1', $this->value("/uz/match/{$done->slug}", '//title'));
        $this->assertStringContainsString('yakuniy hisob', $this->value("/uz/match/{$done->slug}", '//title'));
    }

    public function test_oyin_belgisi_faqat_haqiqatni_aytadi(): void
    {
        $match = $this->match(['venue' => 'Pakhtakor Stadium']);
        $event = $this->schemas("/uz/match/{$match->slug}")['SportsEvent'];

        $this->assertSame('Pakhtakor Stadium', $event['location']['name']);
        $this->assertSame('Place', $event['location']['@type']);
        $this->assertSame($match->homeTeam->name, $event['homeTeam']['name']);
        $this->assertSame($match->awayTeam->name, $event['awayTeam']['name']);
        $this->assertSame('https://schema.org/EventScheduled', $event['eventStatus']);
        $this->assertArrayNotHasKey('organizer', $event);
        $this->assertArrayNotHasKey('eventAttendanceMode', $event);

        $done = $this->match(['status' => 'finished', 'kickoff_at' => '2026-12-26 15:00:00']);
        $event = $this->schemas("/uz/match/{$done->slug}")['SportsEvent'];
        $this->assertArrayNotHasKey('eventStatus', $event);
        $this->assertArrayNotHasKey('location', $event);
    }

    public function test_kanal_sahifasida_uydirma_efir_yoq(): void
    {
        $this->channel(1);

        $this->assertSame(['BreadcrumbList'], array_keys($this->schemas('/uz/channel/kanal-1')));
        $this->assertStringNotContainsString('HD', $this->value('/uz/channel/kanal-1', '//meta[@name="description"]/@content'));
    }

    public function test_sahifa_yoli_ekranda_va_belgida_bir_xil(): void
    {
        $this->channel(1);
        $items = $this->schemas('/uz/channel/kanal-1')['BreadcrumbList']['itemListElement'];

        $this->assertSame([1, 2, 3], array_column($items, 'position'));
        $this->assertSame([url('/uz'), url('/uz/live')], array_column($items, 'item'));
        $this->assertSame('Kanal 1', $items[2]['name']);
        $this->assertSame('Kanal 1', trim($this->value('/uz/channel/kanal-1', '//nav//*[@aria-current="page"][not(self::a)]')));
    }

    public function test_tashkilot_logosi_va_ijtimoiy_sahifalari(): void
    {
        config(['site.social' => ['telegram' => 'https://t.me/misol', 'twitter' => '']]);
        $news = $this->article(1);

        $home = $this->schemas('/uz')['Organization'];
        $this->assertSame(['https://t.me/misol'], $home['sameAs']);
        $this->assertSame([512, 512], array_slice(getimagesize(public_path(parse_url($home['logo']['url'], PHP_URL_PATH))), 0, 2));
        $this->assertSame($home, $this->schemas("/uz/news/{$news->id}-maqola-1.html")['NewsArticle']['publisher']);
    }

    public function test_ijtimoiy_tarmoq_kartasi(): void
    {
        $team = $this->team('Paxtakor', ['logo' => 'https://a.espncdn.com/i/teamlogos/soccer/500/1.png']);
        $meta = fn (string $url, string $name) => $this->value($url, "//meta[@property='{$name}' or @name='{$name}']/@content");

        $this->assertSame('uz_UZ', $meta('/uz', 'og:locale'));
        $this->assertSame('ar_AR', $meta('/uz', 'og:locale:alternate'));
        $this->assertSame('summary_large_image', $meta('/uz', 'twitter:card'));
        $this->assertSame('1200', $meta('/uz', 'og:image:width'));
        // Jamoa logosi 1200x630 emas
        $this->assertSame('summary', $meta("/uz/team/{$team->slug}", 'twitter:card'));
        $this->assertSame('', $meta("/uz/team/{$team->slug}", 'og:image:width'));
    }

    /* ── Tashqi xizmatlar ── */

    public function test_analitika_va_tasdiqlash_faqat_sozlanganda_chiqadi(): void
    {
        $this->get('/uz')->assertDontSee('googletagmanager', false)->assertDontSee('google-site-verification', false)->assertDontSee('msvalidate', false);

        config(['services.analytics.ga4_id' => 'G-TEST123', 'services.search_console' => ['google' => 'g-kod', 'bing' => 'b-kod']]);
        $this->get('/uz')->assertSee('gtag/js?id=G-TEST123', false)->assertSee('content="g-kod"', false)->assertSee('content="b-kod"', false);

        // GTM bor joyda GA4 alohida yozilmaydi — tashrif ikki marta sanalardi
        config(['services.analytics.gtm_id' => 'GTM-TEST']);
        $this->get('/uz')->assertSee('GTM-TEST', false)->assertDontSee('gtag/js', false);

        config(['services.analytics' => ['gtm_id' => "GTM-X');alert(1)//", 'ga4_id' => 'UA-1']]);
        $this->get('/uz')->assertDontSee('googletagmanager', false);
    }

    public function test_shrift_va_ikonkalar_oz_serverimizdan(): void
    {
        $this->get('/uz')->assertDontSee('fonts.googleapis.com', false)->assertDontSee('cdnjs.cloudflare.com', false);
        $this->assertStringNotContainsString('font-awesome', File::get(resource_path('views/layouts/admin.blade.php')));
        $this->assertStringContainsString('fontawesome-free/css/solid', File::get(resource_path('css/app.css')));
    }

    #[DataProvider('logos')]
    public function test_logo_korsatiladigan_olchamda_soraladi(?string $url, int $size, ?string $expected): void
    {
        $this->assertSame($expected, LogoUrl::at($url, $size));
    }

    public static function logos(): array
    {
        $espn = 'https://a.espncdn.com';

        return [
            'jadval qatori' => ["{$espn}/i/teamlogos/soccer/500/1.png", 20, "{$espn}/combiner/i?img=/i/teamlogos/soccer/500/1.png&w=80&h=80"],
            'sahifa boshi' => ["{$espn}/i/teamlogos/soccer/500-dark/1.png", 80, "{$espn}/combiner/i?img=/i/teamlogos/soccer/500-dark/1.png&w=160&h=160"],
            'allaqachon kichraytirilgan' => ["{$espn}/combiner/i?img=/i/x.png&w=500", 20, "{$espn}/combiner/i?img=/i/x.png&w=500"],
            'boshqa manba' => ['https://x.uz/i/a.png', 20, 'https://x.uz/i/a.png'],
            'logo yoq' => [null, 20, null],
        ];
    }

    public function test_oyinlar_sahifasida_kichik_logo_chiqadi(): void
    {
        $logo = 'https://a.espncdn.com/i/teamlogos/soccer/500/1.png';
        $this->match(['home_team_logo' => $logo, 'away_team_logo' => $logo]);
        $this->match(['home_team_logo' => $logo, 'away_team_logo' => $logo]);

        $html = $this->get('/uz/matches')->assertOk()->assertDontSee('src="'.$logo, false)->getContent();
        $this->assertSame(4, substr_count($html, 'w=80&amp;h=80'));
    }

    /** Qatorlarni faqat JS chizardi: bot ularni ko'rmasdi, ro'yxat kech chiqib sahifani surardi (CLS 0,115). */
    public function test_bosh_sahifada_hisoblar_htmlning_ozida_bor(): void
    {
        $hero = $this->match(['status' => 'live', 'kickoff_at' => now()->subHour(), 'home_score' => 4, 'away_score' => 3]);
        $next = $this->match(['kickoff_at' => now()->addHours(2)]);

        $rows = $this->xpath('/uz');
        foreach ([$hero, $next] as $match) {
            $row = "//*[@data-widget='live-scoreboard']//li[.//a[@href='".url("/uz/match/{$match->slug}")."']]";
            $this->assertStringContainsString($match->homeTeam->name, $rows->evaluate("string({$row})"));
            // Yangilanish kelgach Alpine qatorlari bilan ikkilanib qolmasin
            $this->assertSame('fresh && $el.remove()', $rows->evaluate("string({$row}/@x-effect)"));
        }
        $this->assertSame(1, $rows->query("//*[@data-widget='live-scoreboard']//li[contains(., '4')][contains(., '3')]")->length);
    }

    /** Jamoa o'yin, jadval va o'z sahifasida bitta yozuv bo'lib tanilsin. */
    public function test_jamoa_va_liga_hamma_sahifada_bir_xil_taniladi(): void
    {
        $league = League::factory()->create(['slug' => 'liga', 'sports_category_id' => $this->sport->id, 'is_active' => true, 'has_standings' => true, 'current_season' => '2026-2027']);
        $match = $this->match(['league_id' => $league->id]);
        foreach ([$match->homeTeam, $match->awayTeam] as $i => $team) {
            Standing::create(['league_id' => $league->id, 'team_id' => $team->id, 'season' => '2026-2027', 'position' => $i + 1, 'played' => 1, 'won' => 1, 'drawn' => 0, 'lost' => 0, 'points' => 3]);
        }
        $slug = $match->homeTeam->slug;
        $id = url('/')."/#team-{$slug}";

        $this->assertSame($id, $this->schemas("/uz/match/{$match->slug}")['SportsEvent']['homeTeam']['@id']);
        $this->assertSame(url('/uz/standings/liga'), $this->schemas("/uz/match/{$match->slug}")['SportsEvent']['superEvent']['url']);
        $this->assertSame($id, $this->schemas("/ar/team/{$slug}")['SportsTeam']['@id']);
        $this->assertSame(url("/ar/team/{$slug}"), $this->schemas("/ar/team/{$slug}")['SportsTeam']['url']);

        $page = $this->schemas('/uz/standings/liga');
        $table = $page['ItemList'];
        $league = $page['SportsOrganization']['@id'];
        $this->assertSame($id, $table['itemListElement'][0]['item']['@id']);
        $this->assertSame($league, $table['itemListElement'][0]['item']['memberOf']['@id']);
        $this->assertSame($league, $this->schemas("/uz/team/{$slug}")['SportsTeam']['memberOf']['@id']);

        // Belgining o'zi yetmaydi: odam ham, bot ham jadvaldan jamoaga o'ta olsin
        $this->assertSame(1, $this->xpath('/uz/standings/liga')->query("//table//a[@href='".url("/uz/team/{$slug}")."']")->length);
    }

    public function test_jadvalsiz_jamoada_liga_oylab_topilmaydi(): void
    {
        $team = $this->match()->homeTeam;

        $this->assertArrayNotHasKey('memberOf', $this->schemas("/uz/team/{$team->slug}")['SportsTeam']);
    }

    /** Sana matn o'zgarganda yangilansin: belgi yoki kategoriya almashsa emas. */
    public function test_maqola_sanasi_va_manbasi_rost(): void
    {
        $news = $this->article(1);
        $news->update(['source_url' => 'https://manba.example/asl', 'source_name' => 'Manba']);
        $url = "/uz/news/{$news->id}-maqola-1.html";

        $this->travel(1)->days();
        $news->update(['is_featured' => true]);
        $this->assertSame('2026-12-27', substr($this->schemas($url)['NewsArticle']['dateModified'], 0, 10));

        $news->translations()->first()->update(['content' => '<p>Tuzatilgan matn</p>']);
        $article = $this->schemas($url)['NewsArticle'];
        $this->assertSame('2026-12-28', substr($article['dateModified'], 0, 10));
        $this->assertSame('SPORTTV.PRO', $article['author']['name']);
        $this->assertSame('https://manba.example/asl', $article['isBasedOn']);
        $this->get('/sitemap-news.xml')->assertSee('<lastmod>2026-12-28</lastmod>', false);
    }

    /** "Yangilangan: bugun" har kuni yolg'on edi. */
    public function test_huquqiy_sahifa_sanasi_ozi_ozgarmaydi(): void
    {
        $before = $this->get('/uz/dmca')->assertOk()->getContent();
        $this->travel(40)->days();

        $date = fn (string $html) => preg_match('/<span class="text-slate-300 font-medium">([^<]+)</', $html, $m) ? $m[1] : null;
        $this->assertNotNull($date($before));
        $this->assertSame($date($before), $date($this->get('/uz/dmca')->getContent()));
    }

    /** ChatGPT qidiruvi (OAI-SearchBot), Perplexity va boshqalar to'silmasin, admin esa yopiq qolsin. */
    public function test_robots_ai_qidiruv_botlarini_tosmaydi(): void
    {
        $groups = preg_split('/^User-agent:\s*/mi', $this->get('/robots.txt')->assertOk()->getContent(), -1, PREG_SPLIT_NO_EMPTY);

        $this->assertCount(1, $groups);
        $this->assertStringStartsWith("*\n", $groups[0]);
        $this->assertDoesNotMatchRegularExpression('/^Disallow:\s*\/\s*$/mi', $groups[0]);
        foreach (['/admin', '/api/', '/stream-proxy/'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $groups[0]);
        }
    }

    /* ── Qulaylik ── */

    /** Yopishqoq blokdan keyin yana blok bo'lsa, aylantirganda ular ustma-ust tushadi. */
    public function test_yon_ustunda_yopishqoq_blok_boshqasini_yopmaydi(): void
    {
        $this->channel(1);
        $this->channel(2);
        $news = $this->article(1);
        $this->article(2);

        foreach (['/uz/channel/kanal-1', "/uz/news/{$news->id}-maqola-1.html"] as $url) {
            $page = $this->xpath($url);
            $this->assertGreaterThan(0, $page->query('//main//aside/*')->length, $url);
            $this->assertSame(0, $page->query("//main//aside//*[contains(@class, 'sticky')]/following-sibling::*")->length, $url);
        }
    }

    public function test_sarlavhalar_pogona_sakramaydi(): void
    {
        $this->channel(1);
        $this->channel(2);
        $news = $this->article(1);
        $this->article(2);
        $match = $this->match();
        $this->match();

        foreach (['', '/live', '/matches', '/results', '/news', "/news/{$news->id}-maqola-1.html", '/standings', "/team/{$match->homeTeam->slug}", "/match/{$match->slug}", '/channel/kanal-1', '/category/football', '/contact', '/help', '/privacy'] as $path) {
            Cache::flush();
            $previous = 0;
            foreach ($this->xpath("/uz{$path}")->query('//h1|//h2|//h3|//h4|//h5|//h6') as $heading) {
                $level = (int) $heading->nodeName[1];
                $this->assertLessThanOrEqual($previous + 1, $level, "{$path}: ".trim($heading->textContent));
                $previous = $level;
            }
        }
    }

    public function test_klaviatura_bilan_kontentga_otish_mumkin(): void
    {
        $page = $this->xpath('/uz');

        $this->assertSame('#content', $page->evaluate('string((//body//a)[1]/@href)'));
        $this->assertSame(1, $page->query('//main[@id="content"][@tabindex="-1"]')->length);
    }

    public function test_nginx_statik_fayllarni_keshlaydi_va_himoyalaydi(): void
    {
        $nginx = File::get(base_path('../docker/nginx/default.conf'));

        $this->assertStringContainsString('server_tokens off;', $nginx);
        $this->assertSame(1, preg_match('~location \^\~ /build/ \{([^}]*)\}~', $nginx, $build));
        $this->assertStringContainsString('immutable', $build[1]);
        $this->assertSame(1, preg_match('~location \~\* \\\\\.\(([^)]*)\)\$ \{([^}]*)\}~', $nginx, $static));
        $this->assertContains('webp', explode('|', $static[1]));
        $this->assertStringNotContainsString('immutable', $static[2]);
        foreach ([$build[1], $static[2]] as $block) {
            $this->assertStringContainsString('X-Content-Type-Options "nosniff"', $block);
        }
    }
}
