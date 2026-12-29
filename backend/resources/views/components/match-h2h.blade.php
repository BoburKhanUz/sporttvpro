@props(['detail', 'match' => null])

{{--
    O'zaro uchrashuvlar (head-to-head).

    Ma'lumot ESPN `seasonseries` blokidan — jonli tekshirilgan tuzilishi:
      summary       "AVL leads series 3-0-2"
      seriesScore   "3-2-0"
      shortSummary  "Last 5 Matchups"
      events[]      har birida `date` va `competitors[]`:
                      { homeAway, score, winner, team: { displayName, logos } }

    Eslatma: `summary` ingliz tilida keladi — uni tarjima qilib bo'lmaydi,
    shuning uchun o'zimiz hisoblagan G'/D/M ko'rsatkichini ko'rsatamiz va
    ESPN matnini faqat zaxira sifatida ishlatamiz.
--}}

@php
    $series = collect($detail->h2h)->first(fn ($s) => is_array($s) && ! empty($s['events']));
    $events = collect(data_get($series, 'events', []))
        ->filter(fn ($e) => is_array($e) && ! empty($e['competitors']))
        ->values();

    // Uy egasining nuqtai nazaridan hisob: nechta g'alaba / durang / mag'lubiyat.
    // ESPN'ning `summary` matni qaysi jamoa oldinda ekanini aytadi, lekin
    // tarjima qilinmaydi — shuning uchun o'zimiz sanaymiz.
    $homeName = $match?->displayHomeTeam();
    $won = $drawn = $lost = 0;

    foreach ($events as $event) {
        $competitors = collect($event['competitors']);
        $ours = $competitors->first(fn ($c) => $homeName && data_get($c, 'team.displayName') === $homeName);
        $theirs = $competitors->first(fn ($c) => $c !== $ours);

        if (! $ours || ! $theirs) {
            continue;
        }

        $a = (int) data_get($ours, 'score', 0);
        $b = (int) data_get($theirs, 'score', 0);

        $a > $b ? $won++ : ($a < $b ? $lost++ : $drawn++);
    }

    $counted = $won + $drawn + $lost;
@endphp

@if($events->isNotEmpty())
<section class="match-h2h p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
    <div class="flex items-baseline justify-between gap-3 mb-4">
        <h2 class="text-lg font-bold">{{ __('Head to Head') }}</h2>
        <span class="text-xs text-slate-500">
            {{ trans_choice('{1} :count meeting|[2,*] :count meetings', $events->count(), ['count' => $events->count()]) }}
        </span>
    </div>

    @if($counted > 0 && $homeName)
        {{-- O'zimiz hisoblagan ko'rsatkich — tilga bog'liq emas --}}
        <div class="flex items-center gap-2 mb-4 text-sm">
            <span dir="auto" class="text-slate-400 truncate">{{ $homeName }}:</span>
            <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-400 text-xs font-bold tabular-nums">
                {{ $won }} {{ __('W') }}
            </span>
            <span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-400 text-xs font-bold tabular-nums">
                {{ $drawn }} {{ __('D') }}
            </span>
            <span class="px-2 py-0.5 rounded bg-red-500/20 text-red-400 text-xs font-bold tabular-nums">
                {{ $lost }} {{ __('L') }}
            </span>
        </div>
    @elseif($summary = data_get($series, 'summary'))
        {{-- Zaxira: jamoani aniqlab bo'lmadi (FK bo'sh) — ESPN matni --}}
        <p class="text-sm text-slate-400 mb-4">{{ $summary }}</p>
    @endif

    <ul class="space-y-2">
        @foreach($events as $event)
            @php
                $competitors = collect($event['competitors']);
                $home = $competitors->first(fn ($c) => data_get($c, 'homeAway') === 'home') ?? $competitors->first();
                $away = $competitors->first(fn ($c) => $c !== $home);
                $date = data_get($event, 'date');
            @endphp

            <li dir="ltr" class="flex items-center gap-2 text-sm py-1.5 border-b border-slate-800/60 last:border-0">
                @if($date)
                    <span class="text-xs text-slate-500 tabular-nums shrink-0 w-16">
                        {{ \Illuminate\Support\Carbon::parse($date)->format('d.m.y') }}
                    </span>
                @endif

                <span class="flex-1 truncate text-right {{ data_get($home, 'winner') ? 'font-semibold text-slate-100' : 'text-slate-400' }}">
                    {{ data_get($home, 'team.displayName') ?: '—' }}
                </span>

                <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-200 text-xs font-bold tabular-nums shrink-0">
                    {{ data_get($home, 'score', '–') }}–{{ data_get($away, 'score', '–') }}
                </span>

                <span class="flex-1 truncate {{ data_get($away, 'winner') ? 'font-semibold text-slate-100' : 'text-slate-400' }}">
                    {{ data_get($away, 'team.displayName') ?: '—' }}
                </span>
            </li>
        @endforeach
    </ul>
</section>
@endif
