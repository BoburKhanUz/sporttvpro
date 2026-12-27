<a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $match->slug]) }}"
   class="group block rounded-2xl bg-white/[0.02] border border-white/[0.04] hover:border-white/[0.08] hover:bg-white/[0.04] transition-all overflow-hidden">

    {{-- Card header --}}
    <div class="flex items-center justify-between px-4 pt-3 pb-2">
        <div class="flex items-center gap-2 min-w-0">
            @php $leagueLogo = $match->league_logo ?: ($match->relationLoaded('league') ? $match->league?->logo_url : null); @endphp
            @if($leagueLogo)
            <img src="{{ $leagueLogo }}" alt="{{ $match->displayLeague() }}" class="w-4 h-4 object-contain flex-shrink-0">
            @endif
            <span class="text-[11px] text-slate-500 truncate">{{ $match->displayLeague() ?? ($match->sport->name ?? '') }}</span>
        </div>
        @if($isLive ?? false)
        <span class="flex-shrink-0 flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] font-bold bg-red-600/20 text-red-400 uppercase tracking-wider">
            <span class="relative flex h-1.5 w-1.5">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-red-500"></span>
            </span>
            {{ __('Live') }}
        </span>
        @else
        <span class="flex-shrink-0 text-[11px] text-slate-600"><x-local-time :at="$match->kickoff_at" variant="time" /></span>
        @endif
    </div>

    {{-- Teams and score --}}
    <div dir="ltr" class="px-4 pb-4">
        <div class="flex items-center gap-3">

            {{-- Home team --}}
            <div class="flex-1 flex flex-col items-center gap-2 min-w-0">
                @if($match->home_team_logo_url)
                <img src="{{ $match->home_team_logo_url }}" alt="{{ $match->displayHomeTeam() }}" class="w-10 h-10 object-contain">
                @else
                <div class="w-10 h-10 rounded-xl bg-white/[0.04] flex items-center justify-center">
                    <i class="fa-solid fa-shield text-slate-600 text-sm"></i>
                </div>
                @endif
                <span class="text-xs font-semibold text-white text-center leading-tight truncate w-full text-center">{{ $match->displayHomeTeam() }}</span>
            </div>

            {{-- Score / VS --}}
            <div class="flex-shrink-0 text-center w-14">
                @if($match->score_display)
                <span class="text-xl font-black text-white font-mono">{{ $match->score_display }}</span>
                @else
                <div class="space-y-0.5">
                    <p class="text-xs text-slate-600 font-bold">VS</p>
                    <p class="text-[10px] text-slate-700"><x-local-time :at="$match->kickoff_at" variant="date-short" /></p>
                </div>
                @endif
            </div>

            {{-- Away team --}}
            <div class="flex-1 flex flex-col items-center gap-2 min-w-0">
                @if($match->away_team_logo_url)
                <img src="{{ $match->away_team_logo_url }}" alt="{{ $match->displayAwayTeam() }}" class="w-10 h-10 object-contain">
                @else
                <div class="w-10 h-10 rounded-xl bg-white/[0.04] flex items-center justify-center">
                    <i class="fa-solid fa-shield text-slate-600 text-sm"></i>
                </div>
                @endif
                <span class="text-xs font-semibold text-white text-center leading-tight truncate w-full text-center">{{ $match->displayAwayTeam() }}</span>
            </div>

        </div>
    </div>

    {{-- Footer: channel --}}
    @if($match->primaryChannel)
    <div class="border-t border-white/[0.04] px-4 py-2 flex items-center justify-between">
        <span class="text-[11px] text-slate-600 flex items-center gap-1.5">
            <i class="fa-solid fa-tv text-[10px]"></i>
            {{ $match->primaryChannel->name }}
        </span>
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-700 group-hover:text-slate-400 transition-colors"></i>
    </div>
    @else
    <div class="border-t border-white/[0.04] px-4 py-2 flex justify-end">
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-700 group-hover:text-slate-400 transition-colors"></i>
    </div>
    @endif

</a>
