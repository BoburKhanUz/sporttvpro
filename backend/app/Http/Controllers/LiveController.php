<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\SportsCategory;
use App\Services\SeoService;

class LiveController extends Controller
{
    public function __construct(
        protected SeoService $seoService,
    ) {}

    public function index(string $locale, ?string $sport = null)
    {
        $query = Channel::watchable()->with('sport:id,name,slug,icon');

        // Filter by sport category
        $activeSport = null;
        if ($sport) {
            // Yo'q yoki o'chirilgan sport butun ro'yxatni 200 bilan qaytarmasin:
            // qidiruv tizimi uchun bu cheksiz dublikat sahifa (CategoryController kabi 404).
            $activeSport = SportsCategory::active()->where('slug', $sport)->firstOrFail();
            $query->where('sports_category_id', $activeSport->id);
        }

        $channels = $query->paginate(24)->withQueryString();

        // Oxirgi sahifadan keyingisi bo'sh ro'yxatni 200 bilan qaytarardi — cheksiz sahifalar
        abort_if($channels->currentPage() > $channels->lastPage(), 404);
        $query = $channels->onFirstPage() ? [] : ['page' => $channels->currentPage()];

        $sportsCategories = SportsCategory::active()
            ->whereHas('channels', fn ($q) => $q->active()->whereHas('activeStreams'))
            ->withCount(['channels' => fn ($q) => $q->active()->whereHas('activeStreams')])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            $activeSport ? __('Live :sport TV', ['sport' => $activeSport->name]) : __('Live TV'),
            $activeSport
                ? __('Watch live :sport channels on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Watch live sports TV channels on SPORTTV.PRO'),
            query: $query,
            noindex: $channels->isEmpty(),
        );
        $hreflangs = $this->seoService->hreflangsForRoute(
            'live.index',
            ($activeSport ? ['sport' => $activeSport->slug] : []) + $query,
        );

        return view('pages.live.index', compact('channels', 'sportsCategories', 'activeSport', 'seo', 'hreflangs'));
    }
}
