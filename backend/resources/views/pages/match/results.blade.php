@extends('layouts.app')

@section('content')

@php
    $locale = app()->getLocale();
    $dayUrl = fn (string $date) => route('matches.results', array_filter(['locale' => $locale, 'sport' => $activeSport?->slug, 'date' => $date]));
    $arrow = 'w-10 h-10 flex-shrink-0 inline-flex items-center justify-center rounded-lg border border-white/[0.06]';
@endphp

<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white">
            {{ $activeSport ? __(':sport Results', ['sport' => $activeSport->name]) : __('Match Results') }}
        </h1>
    </div>
</div>

@include('pages.match._tabs', ['routeName' => 'matches.results'])

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8 space-y-6">

    {{-- Kun tanlash --}}
    <div class="flex items-center justify-center gap-3">
        @foreach([['prev', $previousDay, 'fa-chevron-left', __('Previous day')], ['next', $nextDay, 'fa-chevron-right', __('Next day')]] as [$rel, $target, $icon, $label])
            @if($rel === 'next')
            <form method="GET" action="{{ route('matches.results', array_filter(['locale' => $locale, 'sport' => $activeSport?->slug])) }}" class="text-center">
                <p class="text-xs sm:text-sm font-bold text-white mb-1">{{ $day->translatedFormat('l') }}, {{ $day->isoFormat('LL') }}</p>
                <input type="date" name="date" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}"
                       aria-label="{{ __('Date') }}" onchange="this.value && this.form.submit()"
                       class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-sm text-slate-300 [color-scheme:dark]">
            </form>
            @endif

            @if($target)
            <a href="{{ $dayUrl($target) }}" rel="{{ $rel }}" aria-label="{{ $label }}" title="{{ $label }}"
               class="{{ $arrow }} text-slate-300 hover:text-white hover:bg-white/[0.06] transition-colors"><i class="fa-solid {{ $icon }} text-xs rtl:rotate-180"></i></a>
            @else
            <span class="{{ $arrow }} text-slate-700" aria-hidden="true"><i class="fa-solid {{ $icon }} text-xs rtl:rotate-180"></i></span>
            @endif
        @endforeach
    </div>

    @forelse($matchesByLeague as $leagueName => $leagueMatches)
    @php $leagueLogo = $leagueMatches->first()->league?->logo_url; @endphp
    <section class="rounded-xl bg-white/[0.02] border border-white/[0.04] overflow-hidden">
        <h2 class="flex items-center gap-2 px-4 py-2.5 bg-white/[0.02] border-b border-white/[0.04] text-xs font-bold text-slate-300">
            @if($leagueLogo)
            <x-logo :src="$leagueLogo" size="20" class="w-5 h-5 object-contain" />
            @endif
            {{ $leagueName ?: __('Other') }}
        </h2>
        <div class="divide-y divide-white/[0.03]">
            @foreach($leagueMatches as $match)
            @php
                $homeWon = $match->home_score > $match->away_score;
                $awayWon = $match->away_score > $match->home_score;
            @endphp
            <a href="{{ route('matches.show', ['locale' => $locale, 'match' => $match->slug]) }}"
               dir="ltr" {{-- arabchada ham mezbon hisobning o'z tomonida tursin --}}
               class="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.03] transition-colors">
                <span class="hidden sm:block w-24 flex-shrink-0 text-xs text-slate-500 tabular-nums"><x-local-time :at="$match->kickoff_at" variant="datetime-short" /></span>
                {{-- Telefonda jamoalar ustma-ust, har birining hisobi o'z qatorida --}}
                <span class="flex-1 min-w-0 flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-3">
                <span class="sm:flex-1 flex flex-row-reverse sm:flex-row items-center gap-2 justify-end min-w-0">
                    <span class="sm:hidden text-sm font-bold tabular-nums {{ $homeWon ? 'text-white' : 'text-slate-400' }}">{{ $match->home_score ?? '—' }}</span>
                    <span class="flex-1 sm:flex-none text-sm truncate {{ $homeWon ? 'font-bold text-white' : 'text-slate-400' }}">{{ $match->displayHomeTeam() }}</span>
                    @if($match->home_team_logo_url)
                    <x-logo :src="$match->home_team_logo_url" size="20" class="w-5 h-5 object-contain flex-shrink-0" />
                    @endif
                </span>
                {{-- Hisob kelmagan tugagan o'yin ham bor (`matches:finish`) --}}
                <span class="hidden sm:block flex-shrink-0 min-w-14 text-center px-2 py-0.5 rounded bg-slate-800 text-sm font-bold text-white tabular-nums">{{ $match->score_display ?: '—' }}</span>
                <span class="sm:flex-1 flex items-center gap-2 min-w-0">
                    @if($match->away_team_logo_url)
                    <x-logo :src="$match->away_team_logo_url" size="20" class="w-5 h-5 object-contain flex-shrink-0" />
                    @endif
                    <span class="flex-1 sm:flex-none text-sm truncate {{ $awayWon ? 'font-bold text-white' : 'text-slate-400' }}">{{ $match->displayAwayTeam() }}</span>
                    <span class="sm:hidden text-sm font-bold tabular-nums {{ $awayWon ? 'text-white' : 'text-slate-400' }}">{{ $match->away_score ?? '—' }}</span>
                </span>
                </span>
            </a>
            @endforeach
        </div>
    </section>
    @empty
    <p class="rounded-xl bg-white/[0.02] border border-white/[0.04] p-12 text-center text-sm text-slate-500">{{ __('No finished matches on this day.') }}</p>
    @endforelse
</div>

@endsection
