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
        $query = Channel::active()
            ->with([
                'activeStreams:id,channel_id,label,url,is_primary,priority',
                'sport:id,name,slug,icon',
            ])
            ->withCount('activeStreams');

        // Filter by sport category
        $activeSport = null;
        if ($sport) {
            // Yo'q yoki o'chirilgan sport butun ro'yxatni 200 bilan qaytarmasin:
            // qidiruv tizimi uchun bu cheksiz dublikat sahifa (CategoryController kabi 404).
            $activeSport = SportsCategory::active()->where('slug', $sport)->firstOrFail();
            $query->where('sports_category_id', $activeSport->id);
        }

        $channels = $query->orderByDesc('priority')->paginate(24)->withQueryString();

        $sportsCategories = SportsCategory::active()
            ->whereHas('channels', fn ($q) => $q->where('is_active', true))
            ->withCount(['channels' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            $activeSport ? __('Live :sport TV', ['sport' => $activeSport->name]) : __('Live TV'),
            $activeSport
                ? __('Watch live :sport channels on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Watch live sports TV channels on SPORTTV.PRO'),
        );
        $hreflangs = $this->seoService->hreflangsForRoute(
            'live.index',
            $activeSport ? ['sport' => $activeSport->slug] : [],
        );

        return view('pages.live.index', compact('channels', 'sportsCategories', 'activeSport', 'seo', 'hreflangs'));
    }
}
