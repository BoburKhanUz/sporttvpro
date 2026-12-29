@props(['detail'])

{{--
    O'yin voqealari lentasi — gol, kartochka, almashtirish.

    Ma'lumot ESPN `keyEvents[]` dan keladi, lekin bu shablon uning XOM
    tuzilmasini BILMAYDI: normallashtirish `MatchDetail::timeline()` da.
    Sabab — xom tuzilma chuqur va shovqinli (`type.text`,
    `clock.displayValue`, `participants[].athlete.displayName`), uni bu
    yerda ochib yozsak shablon ESPN formatiga bog'lanib qolardi va manba
    o'zgarganda tuzatish view'dan qidirilardi.

    BLOK QACHON CHIQADI: faqat haqiqiy voqea bo'lganda. Kelgusi o'yinlarda
    `keyEvents` BO'SH keladi (o'ynalmagan), ya'ni odatdagi holat — bo'sh
    lenta. Shuning uchun `@if($detail->hasEvents())` shart.
--}}

@php
    $timeline = $detail->timeline();
@endphp

@if($timeline !== [])
<section class="bg-slate-900/40 rounded-2xl border border-slate-700/30 overflow-hidden"
         data-widget="match-events">
    <header class="px-5 py-4 border-b border-slate-700/30 flex items-center gap-2">
        <i class="fa-solid fa-list-timeline text-red-400 text-sm" aria-hidden="true"></i>
        <h2 class="text-sm font-semibold text-white uppercase tracking-wider">
            {{ __('Match Events') }}
        </h2>
    </header>

    <ol class="divide-y divide-slate-700/20">
        @foreach($timeline as $event)
            @php
                // Rang ichki TURGA bog'langan, ESPN matniga emas — manba
                // boshqa so'z ishlatsa ham ko'rinish buzilmaydi.
                $tone = match($event['type']) {
                    'goal', 'own-goal'   => 'text-emerald-400',
                    'red-card'           => 'text-red-500',
                    'yellow-card'        => 'text-amber-400',
                    'penalty-miss'       => 'text-red-400',
                    'substitution'       => 'text-sky-400',
                    default              => 'text-slate-500',
                };

                // ESPN matni faqat inglizcha va ba'zan yarmida uzilgan ("Substituti").
                $label = match(true) {
                    $event['type'] === 'goal' => __('Goal'),
                    $event['type'] === 'own-goal' => __('Own goal'),
                    $event['type'] === 'red-card' => __('Red card'),
                    $event['type'] === 'yellow-card' => __('Yellow card'),
                    $event['type'] === 'penalty-miss' => __('Penalty missed'),
                    $event['type'] === 'substitution' => __('Substitution'),
                    $event['type'] === 'kickoff' => __('Kickoff'),
                    $event['type'] === 'halftime' => __('Half-time'),
                    str_contains(mb_strtolower($event['title']), '2nd half') => __('Second half'),
                    default => $event['title'],
                };
            @endphp

            <li class="flex items-start gap-3 px-5 py-3 {{ $event['highlight'] ? 'bg-slate-800/30' : '' }}">
                {{-- Daqiqa. Bo'sh bo'lishi mumkin (kikoff, tanaffus). --}}
                <span class="shrink-0 w-12 text-xs font-mono tabular-nums text-slate-400 pt-0.5">
                    {{ $event['minute'] ?: '—' }}
                </span>

                <i class="fa-solid {{ $event['icon'] }} {{ $tone }} text-xs shrink-0 mt-1"
                   aria-hidden="true"></i>

                <div class="min-w-0 flex-1">
                    <p class="text-sm {{ $event['highlight'] ? 'text-white font-medium' : 'text-slate-300' }}">
                        {{ $label }}
                    </p>

                    @if($event['team'] || $event['players'] !== [])
                        <p class="text-xs text-slate-500 mt-0.5">
                            @if($event['players'] !== [])
                                {{ implode(', ', $event['players']) }}
                            @endif
                            @if($event['team'] && $event['players'] !== [])
                                <span class="text-slate-500"> · </span>
                            @endif
                            @if($event['team'])
                                {{ $event['team'] }}
                            @endif
                        </p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
@endif
