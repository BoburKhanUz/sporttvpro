<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\League;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use App\Services\LanguageService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    protected int $cacheTtl = 3600; // 1 hour

    public function __construct(
        protected LanguageService $languageService,
    ) {}

    /**
     * Generate the sitemap index (links to sub-sitemaps).
     */
    public function index(): Response
    {
        $xml = Cache::remember('sitemap.index', $this->cacheTtl, function () {
            $sitemaps = [
                url('/sitemap-pages.xml'),
                url('/sitemap-channels.xml'),
                url('/sitemap-matches.xml'),
                url('/sitemap-news.xml'),
                url('/sitemap-standings.xml'),
                url('/sitemap-teams.xml'),
            ];

            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($sitemaps as $loc) {
                $xml .= "  <sitemap>\n";
                $xml .= "    <loc>{$loc}</loc>\n";
                // lastmod YO'Q: ilgari har doim "bugun" yozilardi, qidiruv tizimi yolg'on
                // sanani payqasa shu saytning hamma lastmod'iga ishonmay qo'yadi.
                $xml .= "  </sitemap>\n";
            }

            $xml .= '</sitemapindex>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Static pages sitemap (home, live, matches, news) × languages.
     */
    public function pages(): Response
    {
        $xml = Cache::remember('sitemap.pages', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();
            $routes = [
                ['name' => 'home',          'priority' => '1.0', 'changefreq' => 'hourly'],
                ['name' => 'live.index',    'priority' => '0.9', 'changefreq' => 'always'],
                ['name' => 'matches.index', 'priority' => '0.8', 'changefreq' => 'hourly'],
                ['name' => 'matches.results', 'priority' => '0.7', 'changefreq' => 'hourly'],
                ['name' => 'news.index',    'priority' => '0.8', 'changefreq' => 'hourly'],
                ['name' => 'standings.index', 'priority' => '0.8', 'changefreq' => 'daily'],
                ['name' => 'help',          'priority' => '0.4', 'changefreq' => 'monthly'],
                ['name' => 'contact',       'priority' => '0.4', 'changefreq' => 'monthly'],
                ['name' => 'privacy',       'priority' => '0.3', 'changefreq' => 'yearly'],
                ['name' => 'terms',         'priority' => '0.3', 'changefreq' => 'yearly'],
                ['name' => 'dmca',          'priority' => '0.3', 'changefreq' => 'yearly'],
            ];

            $xml = $this->openUrlset(true);

            foreach ($routes as $routeInfo) {
                foreach ($languages as $lang) {
                    $loc = route($routeInfo['name'], ['locale' => $lang->code]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= "    <changefreq>{$routeInfo['changefreq']}</changefreq>\n";
                    $xml .= "    <priority>{$routeInfo['priority']}</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route($routeInfo['name'], ['locale' => $altLang->code]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            // Category pages
            $categories = SportsCategory::active()
                // Bo'sh sport sahifasi `noindex` — sitemap uni taklif qilmasin
                ->where(fn ($q) => $q
                    ->whereHas('channels', fn ($c) => $c->active()->whereHas('activeStreams'))
                    ->orWhereHas('matches', fn ($m) => $m->active())
                    ->orWhereHas('news', fn ($n) => $n->published()))
                ->orderBy('sort_order')->get();
            foreach ($categories as $category) {
                foreach ($languages as $lang) {
                    $loc = route('category.show', ['locale' => $lang->code, 'category' => $category->slug]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= "    <changefreq>hourly</changefreq>\n";
                    $xml .= "    <priority>0.8</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route('category.show', ['locale' => $altLang->code, 'category' => $category->slug]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Channels sitemap.
     */
    public function channels(): Response
    {
        $xml = Cache::remember('sitemap.channels', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();
            $channels = Channel::active()->whereHas('activeStreams')->orderBy('priority')->cursor(); // oqimsiz kanal 404

            $xml = $this->openUrlset(true);

            foreach ($channels as $channel) {
                foreach ($languages as $lang) {
                    $loc = route('channel.show', ['locale' => $lang->code, 'channel' => $channel->slug]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= "    <changefreq>hourly</changefreq>\n";
                    $xml .= "    <priority>0.7</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route('channel.show', ['locale' => $altLang->code, 'channel' => $channel->slug]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Matches sitemap.
     */
    public function matches(): Response
    {
        $xml = Cache::remember('sitemap.matches', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();
            $matches = SportMatch::active()->orderByDesc('kickoff_at')->limit(500)->cursor();

            $xml = $this->openUrlset(true);

            foreach ($matches as $match) {
                foreach ($languages as $lang) {
                    $loc = route('matches.show', ['locale' => $lang->code, 'match' => $match->slug]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= '    <lastmod>'.($match->updated_at?->toDateString() ?? now()->toDateString())."</lastmod>\n";
                    $xml .= "    <changefreq>hourly</changefreq>\n";
                    $xml .= '    <priority>'.($match->status === 'live' ? '0.9' : '0.6')."</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route('matches.show', ['locale' => $altLang->code, 'match' => $match->slug]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * News sitemap.
     */
    public function news(): Response
    {
        $xml = Cache::remember('sitemap.news', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();
            $newsItems = News::published()
                ->with('translations')
                ->orderByDesc('published_at')
                ->limit(1000)
                ->cursor();

            $xml = $this->openUrlset(true);

            foreach ($newsItems as $news) {
                foreach ($languages as $lang) {
                    $tr = $news->translations->firstWhere('language_id', $lang->id);
                    if (! $tr) {
                        continue;
                    }

                    $loc = route('news.show', [
                        'locale' => $lang->code,
                        'news' => $news->id,
                        'slug' => $tr->slug,
                    ]);

                    $xml .= "  <url>\n";
                    $xml .= '    <loc>'.htmlspecialchars($loc)."</loc>\n";
                    $xml .= '    <lastmod>'.($tr->updated_at?->max($news->published_at) ?? $news->published_at)->toDateString()."</lastmod>\n";
                    $xml .= "    <changefreq>weekly</changefreq>\n";
                    $xml .= '    <priority>'.($news->is_featured ? '0.8' : '0.6')."</priority>\n";

                    foreach ($languages as $altLang) {
                        $altTr = $news->translations->firstWhere('language_id', $altLang->id);
                        if ($altTr) {
                            $href = route('news.show', [
                                'locale' => $altLang->code,
                                'news' => $news->id,
                                'slug' => $altTr->slug,
                            ]);
                            $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"".htmlspecialchars($href)."\" />\n";
                        }
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Standings sitemap.
     *
     * Faqat `is_active` va `has_standings` bo'lgan ligalar uchun URL beriladi.
     * Mavsum bo'yicha alohida URL yaratilmaydi — ?season=... faqat filtr,
     * kanonik sahifa esa joriy mavsumni ko'rsatadi.
     */
    public function standings(): Response
    {
        $xml = Cache::remember('sitemap.standings', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();
            $leagues = League::active()
                ->withStandings()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->cursor();

            $xml = $this->openUrlset(true);

            foreach ($leagues as $league) {
                foreach ($languages as $lang) {
                    $loc = route('standings.show', ['locale' => $lang->code, 'league' => $league->slug]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= '    <lastmod>'.($league->updated_at?->toDateString() ?? now()->toDateString())."</lastmod>\n";
                    $xml .= "    <changefreq>daily</changefreq>\n";
                    $xml .= "    <priority>0.7</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route('standings.show', ['locale' => $altLang->code, 'league' => $league->slug]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Jamoa sahifalari.
     *
     * FAQAT o'yini yoki jadvalda o'rni bor jamoalar kiritiladi: backfill natijasida `teams` da
     * nomi bir marta uchragan "yetim" yozuvlar ham bo'lishi mumkin — ularning
     * sahifasi bo'sh bo'ladi va sitemap'ga tushmasligi kerak.
     */
    public function teams(): Response
    {
        $xml = Cache::remember('sitemap.teams', $this->cacheTtl, function () {
            $languages = $this->languageService->getEnabled();

            $teams = Team::query()
                ->where(fn ($q) => $q->whereHas('homeMatches')->orWhereHas('awayMatches')->orWhereHas('standings'))
                ->orderBy('name')
                ->cursor();

            $xml = $this->openUrlset(true);

            foreach ($teams as $team) {
                foreach ($languages as $lang) {
                    $loc = route('team.show', ['locale' => $lang->code, 'team' => $team->slug]);
                    $xml .= "  <url>\n";
                    $xml .= "    <loc>{$loc}</loc>\n";
                    $xml .= '    <lastmod>'.($team->updated_at?->toDateString() ?? now()->toDateString())."</lastmod>\n";
                    $xml .= "    <changefreq>weekly</changefreq>\n";
                    $xml .= "    <priority>0.6</priority>\n";

                    foreach ($languages as $altLang) {
                        $href = route('team.show', ['locale' => $altLang->code, 'team' => $team->slug]);
                        $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$altLang->code}\" href=\"{$href}\" />\n";
                    }

                    $xml .= "  </url>\n";
                }
            }

            $xml .= '</urlset>';

            return $xml;
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Dynamic robots.txt.
     */
    public function robots(): Response
    {
        $sitemapUrl = url('/sitemap.xml');

        $lines = [
            'User-agent: *',
            'Allow: /',
            '',
            '# Block admin panel',
            'Disallow: /admin/',
            'Disallow: /admin',
            '',
            '# Block API endpoints',
            'Disallow: /api/',
            'Disallow: /stream-proxy/',
            '',
            '# Block query parameters for crawl budget',
            'Disallow: /*?sport=',
            '',
            '# Sitemap',
            'Sitemap: '.$sitemapUrl,
        ];

        $content = implode("\n", $lines)."\n";

        return response($content, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Open a urlset XML block.
     */
    protected function openUrlset(bool $withXhtml = false): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        if ($withXhtml) {
            $xml .= ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        }
        $xml .= ">\n";

        return $xml;
    }
}
