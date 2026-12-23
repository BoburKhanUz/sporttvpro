@props(['match', 'team', 'result' => false])

{{--
    Jamoa sahifasidagi bitta o'yin qatori.

    `$team` nuqtai nazaridan ko'rsatiladi: raqib nomi va o'yin uyda/mehmonda
    ekani. `$result = true` bo'lganda hisob va natija (G'/D/M) chiqadi.

    DIQQAT: preventLazyLoading yoqilgan — homeTeam/awayTeam/league relation'lari
    TeamController::hydrateMatches() da eager-load qilinadi.
--}}

@php
    $isHome = (int) $match->home_team_id === (int) $team->id;

    $opponent = $isHome
        ? ($match->relationLoaded('awayTeam') ? $match->awayTeam : null)
        : ($match->relationLoaded('homeTeam') ? $match->homeTeam : null);

    // FK bo'sh bo'lsa (backfill yurmagan) eski matn ustuniga tushamiz
    $opponentName = $opponent?->name ?: ($isHome ? $match->displayAwayTeam() : $match->displayHomeTeam());
    $opponentSlug = $opponent?->slug;

    $ourScore = $isHome ? $match->home_score : $match->away_score;
    $theirScore = $isHome ? $match->away_score : $match->home_score;
    $hasScore = $ourScore !== null && $theirScore !== null;

    $outcome = $hasScore
        ? ($ourScore > $theirScore ? 'W' : ($ourScore < $theirScore ? 'L' : 'D'))
        : null;
@endphp

<div class="flex items-center gap-3 py-2.5 border-b border-slate-800/60 last:border-0">
    <span class="text-xs text-slate-500 tabular-nums shrink-0 w-14">
        <x-local-time :at="$match->kickoff_at" variant="date-numeric" />
    </span>

    <span class="text-[10px] uppercase text-slate-600 shrink-0 w-8" title="{{ $isHome ? __('match.home') : __('match.away') }}">
        {{ $isHome ? __('H') : __('A') }}
    </span>

    <div class="flex items-center gap-2 min-w-0 flex-1">
        @if($opponent?->logo_url)
            <img src="{{ $opponent->logo_url }}" alt="{{ $opponentName }}"
                 class="w-5 h-5 object-contain shrink-0" loading="lazy" width="20" height="20">
        @endif

        @if($opponentSlug)
            <a href="{{ route('team.show', ['locale' => app()->getLocale(), 'team' => $opponentSlug]) }}"
               class="truncate text-sm hover:text-red-400 transition-colors">{{ $opponentName }}</a>
        @else
            <span class="truncate text-sm">{{ $opponentName ?: '—' }}</span>
        @endif
    </div>

    @if($result && $hasScore)
        <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-200 text-xs font-bold tabular-nums shrink-0">
            {{ $ourScore }}–{{ $theirScore }}
        </span>
        <span @class([
            'w-5 h-5 inline-flex items-center justify-center rounded border text-[10px] font-bold shrink-0',
            'bg-emerald-500/20 text-emerald-400 border-emerald-500/30' => $outcome === 'W',
            'bg-amber-500/20 text-amber-400 border-amber-500/30' => $outcome === 'D',
            'bg-red-500/20 text-red-400 border-red-500/30' => $outcome === 'L',
        ])>{{ $outcome }}</span>
    @else
        <span class="text-xs text-slate-500 tabular-nums shrink-0">
            <x-local-time :at="$match->kickoff_at" variant="time" />
        </span>
        @if($match->status === 'live')
            <span class="px-1.5 py-0.5 rounded bg-red-600/20 text-red-400 text-[10px] font-bold shrink-0">
                {{ __('LIVE') }}
            </span>
        @endif
    @endif

    <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
       class="text-slate-600 hover:text-red-400 transition-colors shrink-0"
       aria-label="{{ __('Match details') }}">
        <i class="fa-solid fa-chevron-right text-xs"></i>
    </a>
</div>
