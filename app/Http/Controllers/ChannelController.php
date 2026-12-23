<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\News;
use App\Models\SportMatch;
use App\Services\LanguageService;
use App\Services\SeoService;

class ChannelController extends Controller
{
    public function __construct(
        protected SeoService $seoService,
        protected LanguageService $languageService,
    ) {}

    public function show(string $locale, Channel $channel)
    {
        $channel->load([
            'activeStreams' => fn ($q) => $q->where('health_status', 1)
                ->orderByDesc('is_primary')
                ->orderBy('priority'),
            'sport:id,name,slug,icon',
        ]);

        abort_if(! $channel->is_active, 404);

        // Fall back to all active streams if none are healthy
        if ($channel->activeStreams->isEmpty()) {
            $channel->load([
                'activeStreams' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('priority'),
            ]);
        }

        abort_if($channel->activeStreams->isEmpty(), 404);

        $streams = $channel->activeStreams->map(fn ($s) => [
            'id' => $s->id,
            'label' => $s->label,
            'url' => route('stream.proxy.manifest', ['stream' => $s->id]),
            'quality' => $s->quality,
        ])->values()->toArray();

        // Related channels (same sport)
        $relatedChannels = Channel::active()
            ->where('id', '!=', $channel->id)
            ->when($channel->sports_category_id, fn ($q) => $q->where('sports_category_id', $channel->sports_category_id)
            )
            ->with('sport:id,name,slug,icon')
            ->orderByDesc('priority')
            ->limit(6)
            ->get();

        // Related news
        $langId = $this->languageService->getIdByCode($locale);
        $relatedNews = News::published()
            ->when($channel->sports_category_id, fn ($q) => $q->where('sports_category_id', $channel->sports_category_id)
            )
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
            ])
            ->latest('published_at')
            ->limit(4)
            ->get();

        // Live/upcoming matches on this channel
        $liveMatches = SportMatch::active()
            ->where(function ($q) use ($channel) {
                $q->where('channel_id', $channel->id)
                    ->orWhereHas('channels', fn ($sq) => $sq->where('channels.id', $channel->id));
            })
            ->with(['sport:id,name,icon', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug'])
            ->orderBy('kickoff_at')
            ->limit(3)
            ->get();

        $seo = $this->seoService->meta(
            __('Watch :channel Live Stream Free', ['channel' => $channel->name]),
            __('Stream :channel live online for free on SPORTTV.PRO. HD quality sports streaming.', ['channel' => $channel->name]),
            $channel->logo_url,
        );
        $hreflangs = $this->seoService->hreflangsForRoute('channel.show', ['channel' => $channel->slug]);

        return view('pages.channel.show', compact(
            'channel', 'streams', 'relatedChannels', 'relatedNews', 'liveMatches', 'seo', 'hreflangs'
        ));
    }
}
