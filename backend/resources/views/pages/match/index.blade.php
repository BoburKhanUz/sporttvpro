@extends('layouts.app')

@section('content')

{{-- Page Header --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white">
                    @if($activeSport ?? false)
                        {{ $activeSport->name }}
                    @else
                        {{ __('Matches') }}
                    @endif
                </h1>
                <p class="text-slate-500 mt-1 text-sm">{{ __('Live scores and upcoming fixtures') }}</p>
            </div>
            @if($liveMatches->count())
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-red-600/10 border border-red-500/20">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                </span>
                <span class="text-red-400 text-xs font-bold">{{ $liveMatches->count() }} {{ __('Live') }}</span>
            </div>
            @endif
        </div>
    </div>
</div>

{{-- Sport Filter Tabs --}}
@if(isset($sportsCategories) && $sportsCategories->count())
<div class="border-b border-white/[0.04] bg-[#080b16]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-1 overflow-x-auto scrollbar-hidden py-3">
            <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
               class="flex-shrink-0 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ !($activeSport ?? false) ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                {{ __('All') }}
            </a>
            @foreach($sportsCategories as $sport)
            <a href="{{ route('matches.index', ['locale' => app()->getLocale(), 'sport' => $sport->slug]) }}"
               class="flex-shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ ($activeSport ?? false) && $activeSport->id === $sport->id ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-[10px]"></i>
                {{ $sport->name }}
            </a>
            @endforeach
        </div>
    </div>
</div>
@endif

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

    {{-- Live Now --}}
    @if($liveMatches->count())
    <div class="mb-6">
        <div class="flex items-center gap-2 mb-3">
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
            </span>
            <h2 class="text-xs font-bold text-red-400 uppercase tracking-wider">{{ __('Live Now') }}</h2>
            <span class="text-xs text-slate-600">({{ $liveMatches->count() }})</span>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($liveMatches as $match)
            @include('pages.match._card', ['match' => $match, 'isLive' => true])
            @endforeach
        </div>
    </div>
    @endif

    {{-- FIFA World Cup 2026 Banner --}}
    @if(!($activeSport ?? false))
    <div class="relative overflow-hidden rounded-xl border border-amber-500/20 bg-gradient-to-r from-[#1a1200] via-[#1e1500] to-[#0f0d1a] mb-6">
        <div class="absolute inset-0 opacity-20"
             style="background: radial-gradient(ellipse at 10% 50%, rgba(251,191,36,0.3) 0%, transparent 50%)"></div>
        <div class="relative px-5 py-4 flex items-center gap-4">
            <div class="flex-shrink-0 w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
                <i class="fa-solid fa-earth-americas text-lg text-amber-400"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 mb-0.5">
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-500/20 text-amber-400 uppercase tracking-wider">2026</span>
                    <span class="text-xs text-slate-500">11 iyun – 19 iyul</span>
                </div>
                <h3 class="font-bold text-white text-sm">FIFA World Cup 2026</h3>
                <p class="text-slate-500 text-xs mt-0.5">USA · Canada · Mexico · 48 jamoalar · 104 o'yin</p>
            </div>
            <div class="hidden sm:flex items-center gap-4 text-xs text-slate-500 flex-shrink-0 pr-1">
                <div class="text-center">
                    <p class="text-white font-bold text-base">48</p>
                    <p>Jamoa</p>
                </div>
                <div class="w-px h-6 bg-white/[0.06]"></div>
                <div class="text-center">
                    <p class="text-white font-bold text-base">104</p>
                    <p>O'yin</p>
                </div>
                <div class="w-px h-6 bg-white/[0.06]"></div>
                <div class="text-center">
                    <p class="text-amber-400 font-bold text-base">3</p>
                    <p>Mamlakat</p>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Upcoming — tekis ro'yxat, sana bo'yicha ajratilgan --}}
    @if($upcomingByDate->count())
    <div class="rounded-xl bg-white/[0.02] border border-white/[0.04] overflow-hidden">
        @foreach($upcomingByDate as $dateKey => $dayMatches)
        @php
            $date = \Illuminate\Support\Carbon::parse($dateKey);
            $isToday    = $date->isToday();
            $isTomorrow = $date->isTomorrow();
            if ($isToday)        $dateLabel = __('Today');
            elseif ($isTomorrow) $dateLabel = __('Tomorrow');
            else                 $dateLabel = $date->translatedFormat('l');
        @endphp

        {{-- Date header --}}
        <div class="flex items-center gap-3 px-4 py-2 bg-white/[0.02] border-b border-white/[0.04] {{ !$loop->first ? 'border-t border-t-white/[0.04]' : '' }}">
            <span class="text-[11px] font-bold uppercase tracking-wider {{ $isToday ? 'text-red-400' : 'text-slate-500' }}">{{ $dateLabel }}</span>
            <span class="text-[11px] text-slate-600">{{ $date->translatedFormat('d M') }}</span>
        </div>

        {{-- Match rows --}}
        <div class="divide-y divide-white/[0.03]">
            @foreach($dayMatches as $match)
            <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
               class="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.03] transition-colors group">

                {{-- Time --}}
                <div class="w-10 flex-shrink-0">
                    <span class="text-sm font-bold text-slate-300 tabular-nums"><x-local-time :at="$match->kickoff_at" variant="time" /></span>
                </div>

                {{-- Home --}}
                <div class="flex-1 flex items-center gap-2 justify-end min-w-0">
                    <span class="text-sm font-medium text-white truncate text-right">{{ $match->displayHomeTeam() }}</span>
                    @if($match->home_team_logo_url)
                    <img src="{{ $match->home_team_logo_url }}" class="w-5 h-5 object-contain flex-shrink-0" alt="">
                    @else
                    <div class="w-5 h-5 rounded bg-white/[0.04] flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-shield text-slate-700 text-[8px]"></i>
                    </div>
                    @endif
                </div>

                {{-- Score / VS --}}
                <div class="flex-shrink-0 w-10 text-center">
                    @if($match->score_display)
                    <span class="text-sm font-black text-red-400 font-mono tabular-nums">{{ $match->score_display }}</span>
                    @else
                    <span class="text-xs font-bold text-slate-600">VS</span>
                    @endif
                </div>

                {{-- Away --}}
                <div class="flex-1 flex items-center gap-2 min-w-0">
                    @if($match->away_team_logo_url)
                    <img src="{{ $match->away_team_logo_url }}" class="w-5 h-5 object-contain flex-shrink-0" alt="">
                    @else
                    <div class="w-5 h-5 rounded bg-white/[0.04] flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-shield text-slate-700 text-[8px]"></i>
                    </div>
                    @endif
                    <span class="text-sm font-medium text-white truncate">{{ $match->displayAwayTeam() }}</span>
                </div>

                {{-- League + Channel + Arrow --}}
                <div class="flex-shrink-0 hidden md:flex items-center gap-2">
                    @if($match->displayLeague())
                    <span class="text-[10px] text-slate-600 bg-white/[0.03] border border-white/[0.04] px-2 py-0.5 rounded truncate max-w-[110px]">
                        {{ $match->displayLeague() }}
                    </span>
                    @endif
                    @if($match->primaryChannel)
                    <span class="text-[10px] text-slate-600 truncate max-w-[80px]">
                        <i class="fa-solid fa-tv text-[9px] mr-1"></i>{{ $match->primaryChannel->name }}
                    </span>
                    @endif
                </div>

                <i class="fa-solid fa-chevron-right text-[9px] text-slate-700 group-hover:text-slate-400 transition-colors flex-shrink-0"></i>

            </a>
            @endforeach
        </div>

        @endforeach
    </div>
    @endif

    {{-- Empty --}}
    @if(!$liveMatches->count() && !$upcomingByDate->count())
    <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-slate-800/50 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid fa-futbol text-2xl text-slate-600"></i>
        </div>
        <h3 class="text-base font-bold text-slate-400 mb-1">
            @if($activeSport ?? false)
                {{ __('No :sport Matches', ['sport' => $activeSport->name]) }}
            @else
                {{ __('No Matches Scheduled') }}
            @endif
        </h3>
        <p class="text-slate-500 text-sm">{{ __('Check back soon for live sports events.') }}</p>
        @if($activeSport ?? false)
        <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
           class="inline-flex items-center gap-2 mt-5 px-4 py-2 text-sm font-medium text-red-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] rounded-lg transition-colors">
            <i class="fa-solid fa-arrow-left text-xs"></i> {{ __('View all matches') }}
        </a>
        @endif
    </div>
    @endif

</div>

@endsection
