@props(['detail'])

{{--
    Sostavlar.

    ESPN `rosters[]` — har bir element bitta jamoa:
      homeAway  'home' | 'away'
      team      { displayName, logos }
      roster[]  { athlete: { displayName }, position: { abbreviation },
                  starter: bool, jersey: string, subbedIn/subbedOut }

    MUHIM: bu blok KO'PINCHA BO'SH bo'ladi. ESPN sostavni kikoffga ~1 soat
    qolganda beradi (jonli tekshirilgan 2026-12-22: 4 kun oldingi o'yinda
    `rosters` da 2 ta element bor, lekin `roster` kaliti UMUMAN yo'q).
    Shuning uchun bu yerda ham, `MatchDetailData::hasLineups()` da ham
    HAQIQIY o'yinchi borligi tekshiriladi — aks holda bo'sh karta chiqardi.
--}}

@php
    $teams = collect($detail->lineups)
        ->filter(function ($t) {
            if (! is_array($t)) {
                return false;
            }

            $players = $t['roster'] ?? $t['athletes'] ?? [];

            return is_array($players) && $players !== [];
        })
        ->values();
@endphp

@if($teams->isNotEmpty())
<section class="match-lineups p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
    <h2 class="text-lg font-bold mb-4">{{ __('Lineups') }}</h2>

    <div class="grid gap-5 sm:grid-cols-2">
        @foreach($teams as $team)
            @php
                $teamName = data_get($team, 'team.displayName') ?: __('Team');
                $teamLogo = data_get($team, 'team.logos.0.href') ?: data_get($team, 'team.logo');
                $players = collect($team['roster'] ?? $team['athletes'] ?? []);
                $starters = $players->filter(fn ($p) => data_get($p, 'starter') === true)->values();
                $bench = $players->filter(fn ($p) => data_get($p, 'starter') !== true)->values();
                // `starter` bayrog'i yo'q sportlarda hammasini bitta ro'yxat qilamiz
                if ($starters->isEmpty()) {
                    $starters = $players;
                    $bench = collect();
                }
            @endphp

            <div>
                <div class="flex items-center gap-2 mb-3">
                    @if($teamLogo)
                        <img src="{{ $teamLogo }}" alt="{{ $teamName }}"
                             class="w-6 h-6 object-contain" loading="lazy" width="24" height="24">
                    @endif
                    <span class="font-semibold text-sm truncate">{{ $teamName }}</span>
                </div>

                <ul class="space-y-1">
                    @foreach($starters as $player)
                        <li class="flex items-center gap-2 text-xs">
                            <span class="w-6 text-center tabular-nums text-slate-500 shrink-0">
                                {{ data_get($player, 'jersey') ?: '–' }}
                            </span>
                            <span class="truncate text-slate-200">
                                {{ data_get($player, 'athlete.displayName') ?: data_get($player, 'displayName') ?: '—' }}
                            </span>
                            @if($position = data_get($player, 'position.abbreviation'))
                                <span class="ml-auto shrink-0 px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 text-[10px]">
                                    {{ $position }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if($bench->isNotEmpty())
                    <details class="mt-3">
                        <summary class="text-xs text-slate-500 cursor-pointer hover:text-slate-300">
                            {{ __('Substitutes') }} ({{ $bench->count() }})
                        </summary>
                        <ul class="mt-2 space-y-1">
                            @foreach($bench as $player)
                                <li class="flex items-center gap-2 text-xs text-slate-400">
                                    <span class="w-6 text-center tabular-nums text-slate-600 shrink-0">
                                        {{ data_get($player, 'jersey') ?: '–' }}
                                    </span>
                                    <span class="truncate">
                                        {{ data_get($player, 'athlete.displayName') ?: data_get($player, 'displayName') ?: '—' }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
</section>
@endif
