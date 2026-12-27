@extends('layouts.app')

@push('head')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@type": "SportsTeam",
    "name": {!! Js::encode($team->name) !!},
    @if($team->logo_url)
    "logo": {!! Js::encode($team->logo_url) !!},
    @endif
    @if($team->sport)
    "sport": {!! Js::encode($team->sport->name) !!},
    @endif
    "url": "{{ url()->current() }}"
}
</script>
@endpush

@section('content')
<div class="max-w-6xl mx-auto px-4 py-6 space-y-6">

    {{-- Breadcrumb --}}
    <nav class="text-xs text-slate-500 flex items-center gap-2" aria-label="breadcrumb">
        <a href="{{ route('home', ['locale' => app()->getLocale()]) }}" class="hover:text-slate-300">{{ __('Home') }}</a>
        <span>/</span>
        {{-- O'chirilgan sport ro'yxati 404 beradi — unga havola qo'ymaymiz --}}
        @if($team->sport?->is_active)
            <a href="{{ route('matches.index', ['locale' => app()->getLocale(), 'sport' => $team->sport->slug]) }}"
               class="hover:text-slate-300">{{ __($team->sport->name) }}</a>
            <span>/</span>
        @endif
        <span class="text-slate-300">{{ $team->name }}</span>
    </nav>

    {{-- Sarlavha --}}
    <header class="flex items-center gap-4 p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
        @if($team->logo_url)
            <img src="{{ $team->logo_url }}" alt="{{ $team->name }}"
                 class="w-16 h-16 object-contain shrink-0" width="64" height="64">
        @else
            <div class="w-16 h-16 rounded-full bg-slate-800 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-shield-halved text-2xl text-slate-600"></i>
            </div>
        @endif

        <div class="min-w-0">
            <h1 class="text-2xl font-bold truncate">{{ $team->name }}</h1>
            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                @if($team->sport)
                    <span><i class="fa-solid fa-futbol mr-1"></i>{{ __($team->sport->name) }}</span>
                @endif
                @if($team->country_code)
                    <span class="uppercase">{{ $team->country_code }}</span>
                @endif
                @if($team->venue)
                    <span><i class="fa-solid fa-location-dot mr-1"></i>{{ $team->venue }}</span>
                @endif
                @if($team->founded)
                    <span>{{ __('Founded') }}: {{ $team->founded }}</span>
                @endif
            </div>
        </div>
    </header>

    <x-ad slot="header_below" class="flex justify-center" />

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">

            {{-- Kelgusi o'yinlar --}}
            <section class="p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <h2 class="text-lg font-bold mb-4">{{ __('Upcoming Matches') }}</h2>

                @forelse($upcoming as $match)
                    <x-team-match-row :match="$match" :team="$team" />
                @empty
                    <p class="text-sm text-slate-500">{{ __('No upcoming matches scheduled.') }}</p>
                @endforelse
            </section>

            {{-- Oxirgi natijalar --}}
            <section class="p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <h2 class="text-lg font-bold mb-4">{{ __('Recent Results') }}</h2>

                @forelse($recent as $match)
                    <x-team-match-row :match="$match" :team="$team" :result="true" />
                @empty
                    <p class="text-sm text-slate-500">{{ __('No results yet.') }}</p>
                @endforelse
            </section>
        </div>

        {{-- Yon panel --}}
        <aside class="space-y-6">
            <x-ad slot="sidebar_ad" class="flex justify-center" />

            {{-- Jadvaldagi o'rni --}}
            @if($standing)
            <section class="p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <div class="flex items-baseline justify-between gap-3 mb-4">
                    <h2 class="font-semibold">{{ __('League Position') }}</h2>
                    @if($standingsLeague)
                        <a href="{{ route('standings.show', ['locale' => app()->getLocale(), 'league' => $standingsLeague->slug]) }}"
                           class="text-xs font-medium text-red-400 hover:text-red-300 whitespace-nowrap">
                            {{ __('Full table') }} <i class="fa-solid fa-arrow-right text-[10px]"></i>
                        </a>
                    @endif
                </div>

                <div class="flex items-center gap-3 mb-4">
                    <span class="w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center text-xl font-bold tabular-nums">
                        {{ $standing->position }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold truncate">{{ $standing->league?->name }}</p>
                        <p class="text-xs text-slate-400 tabular-nums">
                            @if($standing->league?->usesWinPercent())
                                {{ __('Win percentage') }}: {{ $standing->win_percent }}
                            @else
                                {{ $standing->points }} {{ __('Points') }}
                            @endif
                            · {{ $standing->played }} {{ __('Played') }}
                        </p>
                    </div>
                </div>

                <dl class="grid grid-cols-3 gap-2 text-center">
                    @foreach($standing->league?->hasOvertimeLosses() ? [
                        ['Won', $standing->won],
                        ['Lost', $standing->lost],
                        ['Overtime losses', $standing->ot_lost],
                    ] : [
                        ['Won', $standing->won],
                        ['Drawn', $standing->drawn],
                        ['Lost', $standing->lost],
                    ] as [$label, $value])
                        <div class="py-2 rounded-lg bg-slate-800/60">
                            <dt class="text-[10px] uppercase text-slate-500">{{ __($label) }}</dt>
                            <dd class="text-sm font-bold tabular-nums">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>

                <p class="mt-3 text-xs text-slate-400 tabular-nums">
                    {{ __('Goals') }}: {{ $standing->goals_for }}–{{ $standing->goals_against }}
                    <span class="ml-1 {{ $standing->goal_diff > 0 ? 'text-emerald-400' : ($standing->goal_diff < 0 ? 'text-red-400' : '') }}">
                        ({{ $standing->goal_diff > 0 ? '+' : '' }}{{ $standing->goal_diff }})
                    </span>
                </p>

                {{-- Forma — `standings:compute` to'ldiradi (ESPN bermaydi) --}}
                @if($standing->form)
                    <div class="mt-3 flex items-center gap-1.5">
                        <span class="text-xs text-slate-500 mr-1">{{ __('Form') }}:</span>
                        @foreach($standing->form_array as $result)
                            <span @class([
                                'w-5 h-5 inline-flex items-center justify-center rounded border text-[10px] font-bold',
                                'bg-emerald-500/20 text-emerald-400 border-emerald-500/30' => $result === 'W',
                                'bg-amber-500/20 text-amber-400 border-amber-500/30' => $result === 'D',
                                'bg-red-500/20 text-red-400 border-red-500/30' => $result === 'L',
                                'bg-slate-700/40 text-slate-400 border-slate-600/30' => ! in_array($result, ['W', 'D', 'L'], true),
                            ])>{{ $result }}</span>
                        @endforeach
                    </div>
                @endif
            </section>
            @endif
        </aside>
    </div>
</div>
@endsection
