<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Services\LanguageService;
use App\Services\SeoService;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function __construct(
        protected LanguageService $languageService,
        protected SeoService $seoService,
    ) {}

    public function __invoke(string $locale)
    {
        $langId = $this->languageService->getIdByCode($locale);

        // Live Now — active channels with streams (cache 2 min)
        $liveNow = Cache::remember("home.live.{$locale}", 120, fn () =>
            Channel::active()
                ->with([
                    'activeStreams:id,channel_id,label,url,is_primary,priority',
                    'sport:id,name,slug,icon',
                ])
                ->withCount('activeStreams')
                ->orderByDesc('priority')
                ->limit(12)
                ->get(['id', 'slug', 'name', 'logo_path', 'priority', 'sports_category_id', 'country_name', 'broadcast_language'])
        );

        // Featured / Live Matches (cache 1 min — live data changes fast)
        $featuredMatches = Cache::remember('home.matches', 60, fn () =>
            SportMatch::query()
                ->whereIn('status', ['live', 'scheduled'])
                ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug'])
                ->orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")
                ->orderBy('kickoff_at')
                ->limit(4)
                ->get()
        );

        // Latest News with current locale translations (cache 5 min)
        $latestNews = Cache::remember("home.news.{$locale}", 300, fn () =>
            News::published()
                ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
                ->with([
                    'translations' => fn ($q) => $q->where('language_id', $langId),
                    'category:id,name,slug',
                    'sport:id,name,slug,icon',
                ])
                ->latest('published_at')
                ->limit(6)
                ->get()
        );

        // Featured News (cache 5 min)
        $featuredNews = Cache::remember("home.featured.{$locale}", 300, fn () =>
            News::published()
                ->featured()
                ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
                ->with([
                    'translations' => fn ($q) => $q->where('language_id', $langId),
                ])
                ->latest('published_at')
                ->first()
        );

        // Sports Categories (cache 1 hour) — only show categories that have published news
        $sportsCategories = Cache::remember('home.categories', 3600, fn () =>
            SportsCategory::active()
                ->hasNews()
                ->withCount(['channels' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('sort_order')
                ->get()
        );

        // SEO
        $seo = $this->seoService->meta(
            __('Live Sports TV & News'),
            __('Watch live sports channels and read the latest sports news on SPORTTV.PRO'),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('home');

        return view('pages.home', compact(
            'liveNow',
            'featuredMatches',
            'latestNews',
            'featuredNews',
            'sportsCategories',
            'seo',
            'hreflangs',
        ));
    }
}
