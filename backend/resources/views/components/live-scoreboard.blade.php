{{-- `:hide` — yonida katta kartada turgan o'yin: jonli bo'lmasa ro'yxatda takrorlanmaydi. --}}
@props(['initial' => null, 'hide' => null])

{{--
    Jonli skorbord — avtomatik yangilanadigan hisoblar lentasi.

    ──────────────────── BIRINCHI CHIZISH SERVERDA ────────────────────
    `:initial` — controller bergan payload. Shu sababli:
      • sahifa ochilishi bilan hisob KO'RINADI (bo'sh quti emas);
      • qidiruv tizimlari va JS'siz brauzerlar ham mazmunni ko'radi;
      • birinchi so'rov keraksiz — Alpine faqat KEYINGI yangilashlarni oladi.

    ──────────────────── POLLING, SSE EMAS ────────────────────
    ROADMAP 6.4 da "Alpine polling → keyinchalik SSE" deb yozilgan. Hozir
    ataylab polling: SSE har bir tomoshabin uchun OCHIQ ulanish talab
    qiladi, php-fpm da esa har ulanish bitta worker'ni band qiladi —
    500 tomoshabin = 500 worker, ya'ni sayt o'ladi. SSE Redis pub/sub va
    alohida ASGI/Swoole jarayonini talab qiladi; polling esa oddiy keshdan
    o'qiydi va CDN ham keshlay oladi.

    ──────────────────── SAHIFA KO'RINMASA SO'RAMAYDI ────────────────────
    `document.hidden` tekshiriladi: boshqa tabga o'tilgan bo'lsa so'rov
    yuborilmaydi. Buni qo'shmasak, ochiq qolgan o'nlab tablar kechasi bilan
    bekorga so'rov yuborib turardi.
--}}

@php
    $live = $initial['live'] ?? [];
    $hasLive = $live !== [];
    // live-scoreboard.js dagi `rows` bilan bir xil qoida
    $serverRows = [...$live, ...array_filter($initial['upcoming'] ?? [], fn (array $m) => $m['id'] !== $hide)];
@endphp

<section
    x-data="liveScoreboard(@js($initial), @js($hide))"
    x-init="start()"
    class="h-full bg-slate-900/40 rounded-2xl border border-slate-700/30 overflow-hidden"
    data-widget="live-scoreboard"
>
    <header class="px-5 py-4 border-b border-slate-700/30 flex items-center gap-2">
        <span x-show="live.length > 0" @if(! $hasLive) x-cloak @endif class="relative flex h-2 w-2" aria-hidden="true">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-500 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
        </span>

        <h2 class="text-sm font-semibold text-white uppercase tracking-wider">
            <span x-show="live.length > 0" @if(! $hasLive) x-cloak @endif>{{ __('Live Scores') }}</span>
            <span x-show="live.length === 0" @if($hasLive) x-cloak @endif>{{ __('Upcoming') }}</span>
        </h2>

        <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}" class="ms-auto text-xs text-slate-400 hover:text-red-400 transition-colors">{{ __('View All') }}</a>

        {{-- Yangilanish belgisi — faqat so'rov ketayotganda. --}}
        <i x-show="loading" x-cloak
           class="fa-solid fa-rotate fa-spin text-slate-600 text-xs"
           aria-hidden="true"></i>
    </header>

    {{-- Hech narsa yo'q bo'lsa blokni butunlay yashiramiz: bo'sh
         "Jonli o'yinlar" sarlavhasi sahifada o'rin egallab turmasin. --}}
    <template x-if="rows.length === 0">
        <p class="px-5 py-6 text-sm text-slate-500 text-center">
            {{ __('No live matches right now.') }}
        </p>
    </template>

    <ul class="divide-y divide-slate-700/20 max-h-[26rem] overflow-y-auto">
        <template x-for="m in (fresh ? rows : [])" :key="m.id">
            <li>
                <a :href="matchUrl(m.slug)"
                   class="flex items-center gap-3 px-5 py-3 hover:bg-slate-800/40 transition-colors">

                    {{-- Daqiqa yoki boshlanish vaqti --}}
                    <span class="shrink-0 w-14 text-center">
                        <template x-if="m.is_live">
                            <span class="text-[11px] font-bold text-red-400 tabular-nums"
                                  dir="ltr" x-text="m.minute ? m.minute + &quot;'&quot; : {{ Js::from(__('LIVE')) }}"></span>
                        </template>
                        <template x-if="!m.is_live">
                            {{-- Vaqt tashrifchining O'Z mintaqasida: `localTime()`
                                 ham `Intl` ishlatadi, local-time.js bilan bir xil. --}}
                            <span class="text-[11px] text-slate-500 tabular-nums"
                                  x-text="localTime(m.kickoff_at)"></span>
                        </template>
                    </span>

                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 min-w-0">
                                <img x-show="m.home_logo" :src="m.home_logo" class="w-4 h-4 object-contain shrink-0" width="16" height="16" alt="">
                                <span dir="auto" class="text-sm text-slate-200 truncate" x-text="m.home"></span>
                            </span>
                            <span class="text-sm font-bold text-white tabular-nums shrink-0"
                                  x-show="m.is_live"
                                  x-text="m.home_score ?? '–'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 min-w-0">
                                <img x-show="m.away_logo" :src="m.away_logo" class="w-4 h-4 object-contain shrink-0" width="16" height="16" alt="">
                                <span dir="auto" class="text-sm text-slate-200 truncate" x-text="m.away"></span>
                            </span>
                            <span class="text-sm font-bold text-white tabular-nums shrink-0"
                                  x-show="m.is_live"
                                  x-text="m.away_score ?? '–'"></span>
                        </div>
                        <p class="text-[10px] text-slate-500 truncate" x-text="m.league"></p>
                    </div>
                </a>
            </li>
        </template>
        {{-- Birinchi chizish: qidiruv boti va JS'siz brauzer uchun yagona matn. Birinchi
             yangilanish kelguncha turadi, keyin o'rnini Alpine qatorlari egallaydi; ularsiz
             ro'yxat kech paydo bo'lib, pastdagi hamma narsani surib yuborardi. --}}
        @foreach($serverRows as $m)
        <li x-effect="fresh && $el.remove()">
            <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $m['slug']]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-800/40 transition-colors">
                <span class="shrink-0 w-14 text-center">
                    @if($m['is_live'])
                    <span dir="ltr" class="text-[11px] font-bold text-red-400 tabular-nums">{{ $m['minute'] ? $m['minute']."'" : __('LIVE') }}</span>
                    @elseif($m['kickoff_at'])
                    <x-local-time :at="\Illuminate\Support\Carbon::parse($m['kickoff_at'])" class="text-[11px] text-slate-500 tabular-nums" />
                    @endif
                </span>
                <div class="min-w-0 flex-1 space-y-1">
                    @foreach(['home', 'away'] as $side)
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex items-center gap-2 min-w-0">
                            @if($m[$side.'_logo'])
                            <img src="{{ $m[$side.'_logo'] }}" class="w-4 h-4 object-contain shrink-0" width="16" height="16" alt="">
                            @endif
                            <span dir="auto" class="text-sm text-slate-200 truncate">{{ $m[$side] }}</span>
                        </span>
                        @if($m['is_live'])
                        <span class="text-sm font-bold text-white tabular-nums shrink-0">{{ $m[$side.'_score'] ?? '–' }}</span>
                        @endif
                    </div>
                    @endforeach
                    <p class="text-[10px] text-slate-500 truncate">{{ $m['league'] }}</p>
                </div>
            </a>
        </li>
        @endforeach
        {{ $slot }}
    </ul>
</section>
