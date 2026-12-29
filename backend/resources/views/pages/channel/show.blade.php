@extends('layouts.app')

@section('content')

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
    {{-- Breadcrumb --}}
    <x-breadcrumbs :items="[[__('Live TV'), route('live.index', ['locale' => app()->getLocale()])], [$channel->name, null]]" class="mb-4" />

    {{-- Channel header --}}
    <div class="flex items-center gap-4 mb-6">
        @if($channel->logo_path)
        <img src="{{ $channel->logo_url }}" alt="" width="64" height="64" class="w-16 h-16 p-1.5 rounded-xl object-contain bg-slate-900 border border-slate-800" loading="eager">
        @endif
        <div>
            <h1 class="text-2xl md:text-3xl font-extrabold flex items-center gap-3">
                <span dir="auto">{{ $channel->name }}</span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-red-600/20 text-red-400 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-red-500 rounded-full animate-pulse"></span>
                    {{ __('LIVE') }}
                </span>
            </h1>
            <div class="flex items-center gap-3 mt-1.5">
                @if($channel->sport)
                <span class="text-slate-400 text-sm"><i class="fa-solid {{ $channel->sport->icon ?? 'fa-medal' }} me-1 text-red-400"></i> {{ $channel->sport->name }}</span>
                @endif
                @if($channel->country_name)
                <span class="text-slate-500 text-sm"><i class="fa-solid fa-globe me-1"></i> {{ __($channel->country_name) }}</span>
                @endif
                @if($channel->broadcast_language)
                <span class="text-slate-500 text-sm"><i class="fa-solid fa-language me-1"></i> {{ __($channel->broadcast_language) }}</span>
                @endif
            </div>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Main Column --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Video Player --}}
            @include('components.player', ['streams' => $streams, 'poster' => $channel->logo_url, 'channelId' => $channel->id])

            {{-- Ad: Below Player --}}
            <x-ad slot="player_below" class="flex justify-center" />

            {{-- Channel Description --}}
            @if($channel->description)
            <div class="p-6 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <h2 class="font-semibold mb-2 flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-red-400"></i> {{ __('About :name', ['name' => $channel->name]) }}
                </h2>
                <p class="text-slate-400 leading-relaxed">{{ $channel->description }}</p>
            </div>
            @endif

            {{-- Live Matches on this Channel --}}
            @if($liveMatches->count())
            <div class="p-6 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <h2 class="font-semibold mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-futbol text-amber-400"></i> {{ __('Live on :name', ['name' => $channel->name]) }}
                </h2>
                <div class="space-y-3">
                    @foreach($liveMatches as $match)
                    <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
                       class="flex items-center justify-between p-3 bg-slate-800/50 rounded-xl hover:bg-slate-800 transition-colors">
                        <div class="flex items-center gap-3">
                            @php $badge = $match->status_badge; @endphp
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                            <span class="text-sm font-medium">{{ $match->displayHomeTeam() }} vs {{ $match->displayAwayTeam() }}</span>
                        </div>
                        <span class="text-xs text-slate-500"><x-local-time :at="$match->kickoff_at" variant="time" /></span>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Related News --}}
            @if($relatedNews->count())
            <div>
                <h2 class="font-semibold text-lg mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-newspaper text-red-400"></i> {{ __('Related News') }}
                </h2>
                <div class="grid sm:grid-cols-2 gap-4">
                    @foreach($relatedNews as $newsItem)
                        @php $tr = $newsItem->translations->first(); @endphp
                        @if($tr)
                        <a href="{{ route('news.show', ['locale' => app()->getLocale(), 'news' => $newsItem->id, 'slug' => $tr->slug]) }}"
                           class="group flex gap-3 p-3 bg-slate-900/60 border border-slate-800 rounded-xl hover:border-slate-700 transition-all">
                            @if($newsItem->image_path)
                            <div class="w-20 h-16 rounded-lg overflow-hidden flex-shrink-0">
                                <img src="{{ $newsItem->image_url }}" alt="{{ $tr->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy">
                            </div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-semibold leading-snug line-clamp-2 group-hover:text-red-400 transition-colors">{{ $tr->title }}</h3>
                                @if($newsItem->published_at)
                                <p class="text-xs text-slate-500 mt-1">{{ $newsItem->published_at->diffForHumans() }}</p>
                                @endif
                            </div>
                        </a>
                        @endif
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <aside class="space-y-6">
            {{-- Ad: Sidebar Top --}}
            <x-ad slot="sidebar_ad" class="flex justify-center" />

            {{-- Channel Info Card --}}
            <div class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5">
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-400 mb-4">
                    <i class="fa-solid fa-tv me-1.5"></i> {{ __('Channel Info') }}
                </h2>
                <div class="space-y-3 text-sm">
                    @if($channel->sport)
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Sport') }}</span>
                        <span class="font-medium text-slate-200">{{ $channel->sport->name }}</span>
                    </div>
                    @endif
                    @if($channel->country_name)
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Country') }}</span>
                        <span class="font-medium text-slate-200">{{ __($channel->country_name) }}</span>
                    </div>
                    @endif
                    @if($channel->broadcast_language)
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Language') }}</span>
                        <span class="font-medium text-slate-200">{{ __($channel->broadcast_language) }}</span>
                    </div>
                    @endif
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Quality') }}</span>
                        <span class="font-medium text-slate-200">HD</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Streams') }}</span>
                        <span class="font-medium text-slate-200">{{ count($streams) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">{{ __('Status') }}</span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-emerald-400">
                            <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                            {{ __('Online') }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Related Channels --}}
            @if($relatedChannels->count())
            <div class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5">
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-400 mb-4">
                    <i class="fa-solid fa-tower-broadcast me-1.5"></i> {{ __('Related Channels') }}
                </h2>
                <div class="space-y-2">
                    @foreach($relatedChannels as $related)
                    <a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $related->slug]) }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-slate-800 transition-colors">
                        @if($related->logo_url)
                        <img src="{{ $related->logo_url }}" alt="" width="32" height="32" class="w-8 h-8 p-0.5 rounded-lg object-contain bg-slate-800" loading="lazy">
                        @else
                        <div class="w-8 h-8 rounded-lg bg-slate-800 flex items-center justify-center">
                            <i class="fa-solid fa-tv text-slate-600 text-xs"></i>
                        </div>
                        @endif
                        <div class="flex-1 min-w-0">
                            <p dir="auto" class="text-sm font-medium truncate hover:text-red-400 transition-colors">{{ $related->name }}</p>
                            @if($related->sport)
                            <p class="text-xs text-slate-500">{{ $related->sport->name }}</p>
                            @endif
                        </div>
                        <span class="w-2 h-2 bg-red-500 rounded-full animate-pulse flex-shrink-0"></span>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Back to Live TV --}}
            <a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}"
               class="flex items-center justify-center gap-2 w-full px-4 py-2.5 bg-red-600/10 border border-red-500/20 text-red-400 text-sm font-medium rounded-xl hover:bg-red-600 hover:text-white hover:border-red-600 transition-all">
                <i class="fa-solid fa-arrow-left rtl:rotate-180 text-xs"></i> {{ __('All channels') }}
            </a>
        </aside>
    </div>
</div>

@endsection
