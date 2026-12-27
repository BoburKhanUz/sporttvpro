@props(['detail'])

{{--
    Ikki jamoaning oxirgi o'yinlari (forma).

    Ma'lumot ESPN `lastFiveGames` blokidan keladi — har bir element bitta
    jamoa va uning `events[]` ro'yxati:
      gameResult   'W' | 'D' | 'L'
      score        "2-1"
      opponent     { displayName, ... }
      opponentLogo URL
      gameDate     ISO sana

    DIQQAT: bu H2H EMAS. Bu har bir jamoaning IXTIYORIY raqibga qarshi
    oxirgi o'yinlari; H2H esa faqat shu ikki jamoa o'rtasidagi uchrashuvlar
    (x-match-h2h komponenti).
--}}

@php
    $teams = collect($detail->lastFiveGames)
        ->filter(fn ($t) => is_array($t) && ! empty($t['events']))
        ->values();

    // Harf tilga qarab: W/D/L -> G/D/M, В/Н/П ...
    $resultLetter = fn (?string $r) => in_array($r = strtoupper((string) $r), ['W', 'D', 'L'], true) ? __($r) : '?';

    // ESPN hisobni G'OLIBDAN boshlab yozadi: 0-3 yutqazgan jamoada ham "3-0"
    // chiqadi. Mag'lubiyatda ag'daramiz — hisob shu jamoa nomidan o'qilsin.
    $ownScore = function (array $event): ?string {
        $score = data_get($event, 'score');

        return strtoupper((string) data_get($event, 'gameResult')) === 'L'
            && preg_match('/^(\d+)-(\d+)$/', (string) $score, $m) && (int) $m[1] > (int) $m[2]
                ? "{$m[2]}-{$m[1]}"
                : $score;
    };

    // W/D/L -> rang. Noma'lum natija kulrang qoladi.
    $resultClass = fn (?string $r) => match (strtoupper((string) $r)) {
        'W' => 'bg-emerald-500/20 text-emerald-400 border-emerald-500/30',
        'D' => 'bg-amber-500/20 text-amber-400 border-amber-500/30',
        'L' => 'bg-red-500/20 text-red-400 border-red-500/30',
        default => 'bg-slate-700/40 text-slate-400 border-slate-600/30',
    };
@endphp

@if($teams->isNotEmpty())
<section class="match-form p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
    <h2 class="text-lg font-bold mb-4">{{ __('Recent Form') }}</h2>

    <div class="grid gap-5 sm:grid-cols-2">
        @foreach($teams as $team)
            @php
                $teamName = data_get($team, 'team.displayName') ?: __('Team');
                $teamLogo = data_get($team, 'team.logos.0.href') ?: data_get($team, 'team.logo');
                $events = collect($team['events'])->sortByDesc('gameDate')->take(5)->values();
            @endphp

            <div>
                <div class="flex items-center gap-2 mb-3">
                    @if($teamLogo)
                        <img src="{{ $teamLogo }}" alt="{{ $teamName }}"
                             class="w-6 h-6 object-contain" loading="lazy" width="24" height="24">
                    @endif
                    <span class="font-semibold text-sm truncate">{{ $teamName }}</span>

                    {{-- Eng yangisi birinchi: ESPN eskisidan boshlab beradi --}}
                    <span class="ml-auto flex items-center gap-1 shrink-0">
                        @foreach($events as $event)
                            <span class="w-5 h-5 inline-flex items-center justify-center rounded border text-[10px] font-bold {{ $resultClass(data_get($event, 'gameResult')) }}"
                                  title="{{ data_get($event, 'opponent.displayName') }} — {{ $ownScore($event) }}">
                                {{ $resultLetter(data_get($event, 'gameResult')) }}
                            </span>
                        @endforeach
                    </span>
                </div>

                <ul class="space-y-1.5">
                    @foreach($events as $event)
                        @php
                            $opponent = data_get($event, 'opponent.displayName');
                            $date = data_get($event, 'gameDate');
                        @endphp
                        <li class="flex items-center gap-2 text-xs text-slate-400">
                            <span class="w-4 h-4 inline-flex items-center justify-center rounded border text-[9px] font-bold shrink-0 {{ $resultClass(data_get($event, 'gameResult')) }}">
                                {{ $resultLetter(data_get($event, 'gameResult')) }}
                            </span>
                            <span class="truncate">{{ $opponent ?: '—' }}</span>
                            <span class="ml-auto tabular-nums text-slate-300 shrink-0">{{ $ownScore($event) ?: '—' }}</span>
                            @if($date)
                                <span class="tabular-nums text-slate-500 shrink-0 hidden sm:inline">
                                    {{ \Illuminate\Support\Carbon::parse($date)->format('d.m') }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>
@endif
