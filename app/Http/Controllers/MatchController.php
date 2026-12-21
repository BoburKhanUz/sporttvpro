<?php

namespace App\Http\Controllers;

use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Services\SeoService;
use Illuminate\Http\Request;

class MatchController extends Controller
{
    public function __construct(
        protected SeoService $seoService,
    ) {}

    public function index(string $locale, ?string $sport = null)
    {
        $activeSport = null;
        if ($sport) {
            $activeSport = SportsCategory::where('slug', $sport)->first();
        }

        $liveQuery = SportMatch::live()
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'channels:id,name,slug'])
            ->orderBy('kickoff_at');

        $upcomingQuery = SportMatch::upcoming()
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug'])
            ->orderBy('kickoff_at')
            ->limit(20);

        if ($activeSport) {
            $liveQuery->where('sports_category_id', $activeSport->id);
            $upcomingQuery->where('sports_category_id', $activeSport->id);
        }

        $liveMatches     = $liveQuery->get();
        $upcomingMatches = $upcomingQuery->get();

        // Sana bo'yicha tekis guruhlash (Flashscore uslubi)
        $upcomingByDate = $upcomingMatches
            ->groupBy(fn ($m) => $m->kickoff_at->format('Y-m-d'));

        // Backward compat
        $upcomingByLeague = $upcomingMatches
            ->groupBy('league')
            ->map(fn ($matches) => [
                'logo'    => $matches->first()->league_logo,
                'matches' => $matches,
            ]);

        $sportsCategories = SportsCategory::active()
            ->whereHas('matches', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->withCount(['matches' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            $activeSport ? __('Live :sport Matches', ['sport' => $activeSport->name]) : __('Live Matches'),
            $activeSport
                ? __('Watch live :sport matches on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Watch live sports matches streaming now on SPORTTV.PRO'),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('matches.index');

        return view('pages.match.index', compact('liveMatches', 'upcomingMatches', 'upcomingByLeague', 'upcomingByDate', 'sportsCategories', 'activeSport', 'seo', 'hreflangs'));
    }

    public function show(string $locale, SportMatch $match)
    {
        $match->load([
            'sport:id,name,slug,icon',
            'primaryChannel.activeStreams',
            'channels' => fn ($q) => $q->active()->with('activeStreams'),
        ]);

        abort_if(in_array($match->status, ['cancelled']), 404);

        // Build stream list from primary channel or broadcast channels
        $streams = collect();
        $watchChannel = null;

        if ($match->primaryChannel && $match->primaryChannel->activeStreams->isNotEmpty()) {
            $watchChannel = $match->primaryChannel;
            $streams = $match->primaryChannel->activeStreams->map(fn ($s) => [
                'id' => $s->id,
                'label' => $s->label,
                'url' => route('stream.proxy.manifest', ['stream' => $s->id]),
                'quality' => $s->quality,
            ])->values();
        }

        // Also collect broadcast channel streams
        foreach ($match->channels as $ch) {
            if ($ch->activeStreams->isNotEmpty() && $ch->id !== $match->channel_id) {
                foreach ($ch->activeStreams as $s) {
                    $streams->push([
                        'id' => $s->id,
                        'label' => $ch->name . ' — ' . $s->label,
                        'url' => route('stream.proxy.manifest', ['stream' => $s->id]),
                        'quality' => $s->quality,
                    ]);
                }
                if (! $watchChannel) {
                    $watchChannel = $ch;
                }
            }
        }

        // Related matches (same sport, same day)
        $relatedMatches = SportMatch::active()
            ->where('id', '!=', $match->id)
            ->where(function ($q) use ($match) {
                $q->where('sports_category_id', $match->sports_category_id)
                    ->orWhereDate('kickoff_at', $match->kickoff_at->toDateString());
            })
            ->with(['sport:id,name,icon'])
            ->orderBy('kickoff_at')
            ->limit(6)
            ->get();

        $title = $match->meta_title ?? __(':home vs :away Live Stream', ['home' => $match->home_team, 'away' => $match->away_team]);
        $description = $match->meta_description ?? __('Watch :home vs :away live stream on SPORTTV.PRO', ['home' => $match->home_team, 'away' => $match->away_team]);

        $seo = $this->seoService->meta($title, $description);
        $hreflangs = $this->seoService->hreflangsForRoute('matches.show', ['match' => $match->slug]);

        return view('pages.match.show', compact(
            'match', 'streams', 'watchChannel', 'relatedMatches', 'seo', 'hreflangs'
        ));
    }
}
