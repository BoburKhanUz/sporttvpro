{{-- Turnir jadvali komponenti --}}
{{-- Ishlatilishi: <x-standings-table :groups="$groups" :league="$league" :compact="false" /> --}}
@props([
    'groups',
    'league' => null,
    'compact' => false,
    // Guruh nomi darajasi: jadval sahifasida h1 dan keyin h2, bo'lim ichida h3
    'heading' => 'h3',
])

@php
    // $groups: Collection<string $groupName, Collection<Standing>>
    // collect() bilan o'raymiz — massiv kelsa ham isNotEmpty() ishlashi uchun (kalitlar saqlanadi).
    $groupList = collect($groups ?? []);

    // __() topilmagan kalitning O'ZINI qaytaradi. Ustun sarlavhalari qisqartma
    // bo'lgani uchun tarjima yo'q bo'lsa "Played (abbr)" deb chiqib ketardi —
    // shuning uchun har biriga zaxira (fallback) qiymat beramiz.
    $abbr = function (string $key, string $fallback): string {
        $value = __($key);

        return (is_string($value) && $value !== $key) ? $value : $fallback;
    };

    // Zona legendasi faqat haqiqatan zona bor bo'lsa ko'rsatiladi.
    $hasZones = false;
    foreach ($groupList as $zoneProbeRows) {
        foreach ($zoneProbeRows as $zoneProbeRow) {
            if ($zoneProbeRow->zone !== null) {
                $hasZones = true;
                break 2;
            }
        }
    }

    // Yopishqoq (sticky) ustunlar uchun QATTIQ fon ranglari.
    // Shaffof bg-white/[0.02] bu yerda ishlamaydi — scroll paytida matn ustma-ust tushadi.
    // Qiymatlar #060918 asos ustiga oq qatlamning hisoblangan natijasi.
    $stickyBg = 'bg-[#0b0e1d] group-hover:bg-[#0d101f]';
    $stickyHeadBg = 'bg-[#0e1120]';

    // Sticky ofsetlar inline style bilan beriladi — '#' ustuni kengligi va jamoa
    // ustunining ofseti PIKSELGACHA mos kelishi shart, aks holda scroll
    // paytida ustunlar orasida bo'shliq yoki ustma-ustlik paydo bo'ladi. `left` emas, inset-inline-start: arabchada jamoa ustuni
    // o'ngda turadi va `left` uni qolgan hamma ustun ustiga surib qo'yardi.
    // border-box tufayli border-s-2 kenglik ICHIDA hisoblanadi.
    $posWidth = '2.25rem';

    $winPercent = (bool) $league?->usesWinPercent();
    $overtime = (bool) $league?->hasOvertimeLosses();

    // ESPN `form` bermaydi: birorta qatorda yo'q bo'lsa sarlavha ostida bo'sh ustun qolardi.
    $hasForm = $groupList->contains(fn ($rows) => collect($rows)->contains(fn ($row) => count($row->form_array) > 0));

    // Telefonda nom qisqaradi, aks holda raqamlar butunlay ekrandan tashqarida qolardi.
    // Mini jadval tor joyda turadi: nom qolgan kenglikka siqiladi, aks holda ochko ustuni kesilardi.
    $nameWidth = $compact ? '' : 'max-w-[7rem] sm:max-w-none';
@endphp

@if($groupList->isNotEmpty())
<div class="space-y-6">
    @foreach($groupList as $groupName => $rows)
    <div>
        {{-- Guruh sarlavhasi — kalit '' bo'lsa ko'rsatilmaydi --}}
        @if(filled($groupName))
        <div class="flex items-center gap-2 mb-3">
            <i class="fa-solid fa-layer-group text-[10px] text-red-500/60"></i>
            <{{ $heading }} class="text-xs font-bold text-slate-400 uppercase tracking-wider">{{ $groupName }}</{{ $heading }}>
        </div>
        @endif

        <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] overflow-hidden">
            {{-- MOBIL: gorizontal scroll + jamoa ustuni yopishqoq --}}
            {{-- relative: ichidagi sr-only (absolute) yozuvlar busiz sahifaga nisbatan
                 joylashib, telefonda butun sahifani kengaytirardi --}}
            <div class="relative overflow-x-auto" tabindex="0" role="region" aria-label="{{ trim(($league?->name ?? __('Standings')).' '.$groupName) }}">
                <table class="w-full text-sm {{ $compact ? '' : 'sm:min-w-[620px]' }}">
                    <thead>
                        <tr class="{{ $stickyHeadBg }} border-b border-white/[0.06]">
                            <th scope="col"
                                style="width: {{ $posWidth }}; inset-inline-start: 0;"
                                class="sticky z-20 {{ $stickyHeadBg }} px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500 border-s-2 border-s-transparent">
                                <span aria-hidden="true">#</span>
                                <span class="sr-only">{{ __('Position') }}</span>
                            </th>
                            <th scope="col"
                                style="inset-inline-start: {{ $posWidth }};"
                                class="sticky z-20 {{ $stickyHeadBg }} px-3 py-2.5 text-start text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                {{ __('Team') }}
                            </th>
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Played') }}">
                                <span aria-hidden="true">{{ $abbr('Played (abbr)', 'P') }}</span>
                                <span class="sr-only">{{ __('Played') }}</span>
                            </th>

                            @unless($compact)
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Won') }}">
                                <span aria-hidden="true">{{ $abbr('Won (abbr)', 'W') }}</span>
                                <span class="sr-only">{{ __('Won') }}</span>
                            </th>
                            @unless($overtime)
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Drawn') }}">
                                <span aria-hidden="true">{{ $abbr('Drawn (abbr)', 'D') }}</span>
                                <span class="sr-only">{{ __('Drawn') }}</span>
                            </th>
                            @endunless
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Lost') }}">
                                <span aria-hidden="true">{{ $abbr('Lost (abbr)', 'L') }}</span>
                                <span class="sr-only">{{ __('Lost') }}</span>
                            </th>
                            @if($overtime)
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Overtime losses') }}">
                                <span aria-hidden="true">{{ $abbr('Overtime losses (abbr)', 'OTL') }}</span>
                                <span class="sr-only">{{ __('Overtime losses') }}</span>
                            </th>
                            @endif
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500 hidden sm:table-cell" title="{{ __('Goals') }}">
                                <span aria-hidden="true">{{ $abbr('Goals (abbr)', 'G') }}</span>
                                <span class="sr-only">{{ __('Goals') }}</span>
                            </th>
                            <th scope="col" class="px-1.5 sm:px-2 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500" title="{{ __('Goal Difference') }}">
                                <span aria-hidden="true">{{ $abbr('Goal Difference (abbr)', 'GD') }}</span>
                                <span class="sr-only">{{ __('Goal Difference') }}</span>
                            </th>
                            @endunless

                            <th scope="col" class="px-3 py-2.5 text-center text-[10px] font-bold uppercase tracking-wider text-slate-300" title="{{ $winPercent ? __('Win percentage') : __('Points') }}">
                                <span aria-hidden="true">{{ $winPercent ? '%' : $abbr('Points (abbr)', 'Pts') }}</span>
                                <span class="sr-only">{{ $winPercent ? __('Win percentage') : __('Points') }}</span>
                            </th>

                            @if(! $compact && $hasForm)
                            <th scope="col" class="px-3 py-2.5 text-start text-[10px] font-bold uppercase tracking-wider text-slate-500 hidden md:table-cell">
                                {{ __('Form') }}
                            </th>
                            @endif
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-white/[0.03]">
                        @foreach($rows as $standing)
                        @php
                            // Himoya: relation yuklanmagan bo'lsa preventLazyLoading otib yubormasin.
                            $team = $standing->relationLoaded('team') ? $standing->team : null;
                            $teamName = $team?->display_name ?: ($team?->name ?: __('Team'));
                            $teamLogo = $team?->logo_url;

                            $zone = $standing->zone;
                            $zoneBorder = match ($zone) {
                                'promotion' => 'border-s-emerald-500/70',
                                'relegation' => 'border-s-red-500/70',
                                default => 'border-s-transparent',
                            };

                            $gd = (int) $standing->goal_diff;
                            $gdLabel = ($gd > 0 ? '+' : '').$gd;
                            $gdColor = $gd > 0 ? 'text-emerald-400/90' : ($gd < 0 ? 'text-red-400/90' : 'text-slate-500');

                            $formArray = $standing->form_array;
                        @endphp
                        <tr class="group hover:bg-white/[0.03] transition-colors">
                            {{-- # (position) — zona rangi shu yerda --}}
                            <td style="width: {{ $posWidth }}; inset-inline-start: 0;"
                                class="sticky z-10 {{ $stickyBg }} {{ $zoneBorder }} border-s-2 px-2 py-2.5 text-center transition-colors">
                                <span class="text-xs font-bold text-slate-400 tabular-nums">{{ $standing->position }}</span>
                            </td>

                            {{-- Jamoa (logo + nom) --}}
                            <td style="inset-inline-start: {{ $posWidth }};" class="sticky z-10 {{ $stickyBg }} px-3 py-2.5 transition-colors {{ $compact ? 'w-full max-w-0' : '' }}">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    @if($teamLogo)
                                    <x-logo :src="$teamLogo" size="20" class="w-5 h-5 object-contain flex-shrink-0" />
                                    @else
                                    <div class="w-5 h-5 rounded bg-white/[0.04] flex items-center justify-center flex-shrink-0" aria-hidden="true">
                                        <i class="fa-solid fa-shield text-slate-700 text-[8px]"></i>
                                    </div>
                                    @endif
                                    @if($team?->slug)
                                    <a href="{{ route('team.show', ['locale' => app()->getLocale(), 'team' => $team->slug]) }}" class="min-w-0 text-white hover:text-red-400 transition-colors">
                                        <span dir="auto" class="block text-sm font-medium truncate {{ $nameWidth }}">{{ $teamName }}</span>
                                    </a>
                                    @else
                                    <span dir="auto" class="text-sm font-medium text-white truncate {{ $nameWidth }}">{{ $teamName }}</span>
                                    @endif
                                </div>
                            </td>

                            {{-- Played --}}
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-400 tabular-nums">{{ $standing->played }}</td>

                            @unless($compact)
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-400 tabular-nums">{{ $standing->won }}</td>
                            @unless($overtime)
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-400 tabular-nums">{{ $standing->drawn }}</td>
                            @endunless
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-400 tabular-nums">{{ $standing->lost }}</td>
                            @if($overtime)
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-400 tabular-nums">{{ $standing->ot_lost }}</td>
                            @endif
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs text-slate-500 tabular-nums whitespace-nowrap hidden sm:table-cell">
                                {{ $standing->goals_for }}<span class="text-slate-700">:</span>{{ $standing->goals_against }}
                            </td>
                            <td class="px-1.5 sm:px-2 py-2.5 text-center text-xs font-medium tabular-nums {{ $gdColor }}"><bdi dir="ltr">{{ $gdLabel }}</bdi></td>
                            @endunless

                            {{-- Ochko yoki g'alaba foizi --}}
                            <td class="px-3 py-2.5 text-center">
                                <span class="text-sm font-black text-white tabular-nums">{{ $winPercent ? $standing->win_percent : $standing->points }}</span>
                            </td>

                            @if(! $compact && $hasForm)
                            <td class="px-3 py-2.5 hidden md:table-cell">
                                @if(count($formArray))
                                <div class="flex items-center gap-1">
                                    @foreach($formArray as $result)
                                    @php
                                        $formColor = match ($result) {
                                            'W' => 'bg-emerald-500',
                                            'D' => 'bg-slate-500',
                                            default => 'bg-red-500',
                                        };
                                        $formLabel = match ($result) {
                                            'W' => __('Won'),
                                            'D' => __('Drawn'),
                                            default => __('Lost'),
                                        };
                                    @endphp
                                    <span class="w-2 h-2 rounded-full {{ $formColor }} flex-shrink-0" title="{{ $formLabel }}">
                                        <span class="sr-only">{{ $formLabel }}</span>
                                    </span>
                                    @endforeach
                                </div>
                                @endif
                            </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endforeach

    {{-- Zona legendasi --}}
    @if($hasZones && ! $compact)
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 px-1 text-[11px] text-slate-500">
        <span class="inline-flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-sm bg-emerald-500/70" aria-hidden="true"></span>
            {{ __('Promotion') }}
        </span>
        <span class="inline-flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-sm bg-red-500/70" aria-hidden="true"></span>
            {{ __('Relegation') }}
        </span>
    </div>
    @endif
</div>
@endif
