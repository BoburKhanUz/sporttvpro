<li>
    <a href="{{ route('matches.show', ['locale' => $locale, 'match' => $match->slug]) }}"
       class="flex items-center gap-3 px-5 py-2.5 hover:bg-slate-800/40 transition-colors">
        <span class="shrink-0 w-14 text-center text-[11px] text-slate-400 tabular-nums"><x-local-time :at="$match->kickoff_at" variant="datetime-short" /></span>
        <span class="min-w-0 flex-1 space-y-1">
            @foreach([[$match->home_team_logo_url, $match->displayHomeTeam()], [$match->away_team_logo_url, $match->displayAwayTeam()]] as [$teamLogo, $teamName])
            <span class="flex items-center gap-2 text-sm text-slate-200">
                @if($teamLogo)
                <img src="{{ $teamLogo }}" class="w-4 h-4 object-contain shrink-0" alt="" loading="lazy">
                @else
                <i class="fa-solid fa-shield-halved w-4 text-center text-[10px] text-slate-600 shrink-0"></i>
                @endif
                <span class="truncate">{{ $teamName }}</span>
            </span>
            @endforeach
        </span>
        <span class="shrink-0 max-w-24 truncate text-[10px] text-slate-500">{{ $match->displayLeague() }}</span>
    </a>
</li>
