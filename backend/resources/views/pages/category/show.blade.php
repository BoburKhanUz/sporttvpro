@extends('layouts.app')

@section('content')

{{-- Page Header --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-xl bg-red-600/10 border border-red-500/20 flex items-center justify-center">
                        <i class="fa-solid {{ $category->icon ?? 'fa-medal' }} text-red-400"></i>
                    </div>
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white">
                        {{ $category->name }}
                    </h1>
                </div>
                <p class="text-slate-500 text-sm">{{ __('Live TV, matches and news for :sport', ['sport' => $category->name]) }}</p>
            </div>
            <div class="flex items-center gap-4 text-sm text-slate-500">
                @if($totalChannels)
                <span class="flex items-center gap-1.5">
                    <i class="fa-solid fa-tv text-[10px] text-red-500/60"></i>
                    <span class="text-white font-bold">{{ $totalChannels }}</span> {{ __('channels') }}
                </span>
                @endif
                @if($totalMatches)
                <span class="flex items-center gap-1.5">
                    <i class="fa-solid fa-futbol text-[10px] text-red-500/60"></i>
                    <span class="text-white font-bold">{{ $totalMatches }}</span> {{ __('matches') }}
                </span>
                @endif
                @if($totalNews)
                <span class="flex items-center gap-1.5">
                    <i class="fa-solid fa-newspaper text-[10px] text-red-500/60"></i>
                    <span class="text-white font-bold">{{ $totalNews }}</span> {{ __('articles') }}
                </span>
                @endif
            </div>
        </div>
    </div>
</div>


{{-- ═══════════════════════════════════════════════════════
     LIVE TV SECTION
     ═══════════════════════════════════════════════════════ --}}
@if($channels->count())
<section class="py-8 md:py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-3">
                <span class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-red-500"></span>
                </span>
                <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Live TV') }}</h2>
                <span class="text-xs text-slate-600 font-medium">({{ $channels->count() }}{{ $totalChannels > $channels->count() ? '+' : '' }})</span>
            </div>
            @if($totalChannels > $channels->count())
            <a href="{{ route('live.index', ['locale' => app()->getLocale(), 'sport' => $category->slug]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group">
                {{ __('All channels') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
            @endif
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            @foreach($channels as $channel)
                @include('components.channel-card', ['channel' => $channel])
            @endforeach
        </div>
    </div>
</section>
@endif


{{-- ═══════════════════════════════════════════════════════
     MATCHES SECTION
     ═══════════════════════════════════════════════════════ --}}
@if($liveMatches->count() || $upcomingMatches->count())
<section class="py-8 md:py-10 {{ $channels->count() ? 'border-t border-white/[0.04]' : '' }}">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-3">
                <i class="fa-solid fa-futbol text-slate-500"></i>
                <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Matches') }}</h2>
                <span class="text-xs text-slate-600 font-medium">({{ $liveMatches->count() + $upcomingMatches->count() }})</span>
            </div>
            @if($totalMatches > ($liveMatches->count() + $upcomingMatches->count()))
            <a href="{{ route('matches.index', ['locale' => app()->getLocale(), 'sport' => $category->slug]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group">
                {{ __('View all matches') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
            @endif
        </div>

        {{-- Live Matches --}}
        @if($liveMatches->count())
        <div class="mb-6">
            <div class="flex items-center gap-2 mb-4">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                </span>
                <span class="text-xs font-bold text-red-400 uppercase tracking-wider">{{ __('Live Now') }}</span>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($liveMatches as $match)
                <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
                   class="group relative rounded-2xl bg-white/[0.02] border border-red-500/15 hover:border-red-500/30 p-5 transition-all duration-300">
                    <div class="absolute top-4 right-4">
                        <span class="badge-live text-[10px]">
                            <span class="w-1.5 h-1.5 bg-white rounded-full animate-pulse"></span> LIVE
                        </span>
                    </div>

                    @if($match->displayLeague())
                    <div class="text-[11px] text-slate-600 mb-4">{{ $match->displayLeague() }}</div>
                    @endif

                    <div class="flex items-center justify-between gap-3">
                        <div class="flex-1 text-center">
                            <div class="w-11 h-11 mx-auto bg-white/[0.04] rounded-xl flex items-center justify-center mb-2 border border-white/[0.06]">
                                <i class="fa-solid fa-shield text-slate-600 text-sm"></i>
                            </div>
                            <p class="text-sm font-bold truncate">{{ $match->displayHomeTeam() }}</p>
                        </div>
                        <div class="flex flex-col items-center gap-0.5 flex-shrink-0 px-2">
                            @if($match->score_display)
                            <span class="text-xl font-black text-red-400 tracking-wide">{{ $match->score_display }}</span>
                            @else
                            <span class="text-xs font-bold text-slate-500 bg-white/[0.04] px-3 py-1.5 rounded-lg">VS</span>
                            @endif
                        </div>
                        <div class="flex-1 text-center">
                            <div class="w-11 h-11 mx-auto bg-white/[0.04] rounded-xl flex items-center justify-center mb-2 border border-white/[0.06]">
                                <i class="fa-solid fa-shield text-slate-600 text-sm"></i>
                            </div>
                            <p class="text-sm font-bold truncate">{{ $match->displayAwayTeam() }}</p>
                        </div>
                    </div>

                    @if($match->primaryChannel)
                    <div class="mt-4 pt-3 border-t border-white/[0.04] flex items-center justify-between">
                        <span class="text-[11px] text-slate-500"><i class="fa-solid fa-tv mr-1 text-[10px]"></i> {{ $match->primaryChannel->name }}</span>
                        <span class="text-[11px] text-red-400 font-semibold group-hover:text-red-300 transition-colors flex items-center gap-1">{{ __('Watch') }} <i class="fa-solid fa-play text-[8px]"></i></span>
                    </div>
                    @endif
                </a>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Upcoming Matches --}}
        @if($upcomingMatches->count())
        <div>
            <div class="flex items-center gap-2 mb-4">
                <i class="fa-regular fa-calendar text-slate-500 text-xs"></i>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">{{ __('Upcoming') }}</span>
            </div>
            <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] overflow-hidden">
                <div class="divide-y divide-white/[0.04]">
                    @foreach($upcomingMatches as $match)
                    <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
                       class="flex items-center gap-4 px-5 py-4 hover:bg-white/[0.02] transition-colors group">
                        <div class="text-center w-14 flex-shrink-0">
                            <span class="text-sm font-bold text-white bg-white/[0.04] px-2.5 py-1 rounded-lg"><x-local-time :at="$match->kickoff_at" variant="time" /></span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold truncate">{{ $match->displayHomeTeam() }} <span class="text-slate-600 mx-1">{{ __('vs') }}</span> {{ $match->displayAwayTeam() }}</p>
                            @if($match->displayLeague())
                            <span class="text-[11px] text-slate-600">{{ $match->displayLeague() }}</span>
                            @endif
                        </div>
                        @if($match->primaryChannel)
                        <span class="text-[11px] text-slate-500 hidden sm:inline-block"><i class="fa-solid fa-tv mr-1 text-[10px]"></i> {{ $match->primaryChannel->name }}</span>
                        @endif
                        <i class="fa-solid fa-chevron-right text-[10px] text-slate-700 group-hover:text-slate-400 transition-colors"></i>
                    </a>
                    @endforeach
                </div>
            </div>
        </div>
        @endif
    </div>
</section>
@endif


{{-- ═══════════════════════════════════════════════════════
     NEWS SECTION
     ═══════════════════════════════════════════════════════ --}}
@if($news->count())
<section class="py-8 md:py-10 {{ ($liveMatches->count() || $upcomingMatches->count()) ? 'border-t border-white/[0.04]' : '' }}">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-3">
                <i class="fa-solid fa-newspaper text-slate-500"></i>
                <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Latest News') }}</h2>
                <span class="text-xs text-slate-600 font-medium">({{ $totalNews }})</span>
            </div>
            @if($totalNews > $news->count())
            <a href="{{ route('news.index', ['locale' => app()->getLocale(), 'sport' => $category->slug]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group">
                {{ __('All news') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
            @endif
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($news as $item)
                @php $tr = $item->translations->first(); @endphp
                @include('components.news-card', ['news' => $item, 'tr' => $tr])
            @endforeach
        </div>
    </div>
</section>
@endif


{{-- Empty State — No content at all --}}
@if(!$channels->count() && !$liveMatches->count() && !$upcomingMatches->count() && !$news->count())
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
    <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] p-16 text-center">
        <div class="w-16 h-16 rounded-2xl bg-slate-800/50 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid {{ $category->icon ?? 'fa-medal' }} text-2xl text-slate-600"></i>
        </div>
        <h3 class="text-lg font-bold text-slate-400 mb-1">{{ __('No :sport content yet', ['sport' => $category->name]) }}</h3>
        <p class="text-slate-500 text-sm max-w-sm mx-auto">{{ __('Check back soon for live channels, matches and news.') }}</p>
        <a href="{{ route('home', ['locale' => app()->getLocale()]) }}"
           class="inline-flex items-center gap-2 mt-5 px-4 py-2 text-sm font-medium text-red-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] rounded-lg transition-colors">
            <i class="fa-solid fa-arrow-left text-xs"></i> {{ __('Home') }}
        </a>
    </div>
</section>
@endif

@endsection
