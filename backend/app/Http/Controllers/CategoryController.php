<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Services\LanguageService;
use App\Services\SeoService;

class CategoryController extends Controller
{
    public function __construct(
        protected LanguageService $languageService,
        protected SeoService $seoService,
    ) {}

    public function show(string $locale, SportsCategory $category)
    {
        abort_if(! $category->is_active, 404);

        // Live TV channels for this sport
        $channels = Channel::active()
            ->where('sports_category_id', $category->id)
            ->with([
                'activeStreams:id,channel_id,label,url,is_primary,priority',
                'sport:id,name,slug,icon',
            ])
            ->withCount('activeStreams')
            ->orderByDesc('priority')
            ->limit(8)
            ->get();

        // Live matches for this sport
        $liveMatches = SportMatch::live()
            ->where('sports_category_id', $category->id)
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderBy('kickoff_at')
            ->get();

        // Upcoming matches for this sport
        $upcomingMatches = SportMatch::upcoming()
            ->where('sports_category_id', $category->id)
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderBy('kickoff_at')
            ->limit(10)
            ->get();

        // News for this sport
        $langId = $this->languageService->getIdByCode($locale);
        $news = News::published()
            ->where('sports_category_id', $category->id)
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at')
            ->limit(6)
            ->get();

        // Counts for section visibility
        $totalChannels = Channel::active()->where('sports_category_id', $category->id)->count();
        $totalMatches = SportMatch::active()->where('sports_category_id', $category->id)->count();
        $totalNews = News::published()->where('sports_category_id', $category->id)->count();

        $seo = $this->seoService->meta(
            __(':category — Live TV, Matches & News', ['category' => $category->name]),
            __('Watch live :category TV channels, follow match scores, and read the latest :category news on SPORTTV.PRO', ['category' => $category->name]),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('category.show', ['category' => $category->slug]);

        return view('pages.category.show', compact(
            'category',
            'channels',
            'liveMatches',
            'upcomingMatches',
            'news',
            'totalChannels',
            'totalMatches',
            'totalNews',
            'seo',
            'hreflangs',
        ));
    }
}
