@props(['initial' => null])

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

<section
    x-data="liveScoreboard(@js($initial))"
    x-init="start()"
    class="bg-slate-900/40 rounded-2xl border border-slate-700/30 overflow-hidden"
    data-widget="live-scoreboard"
>
    <header class="px-5 py-4 border-b border-slate-700/30 flex items-center gap-2">
        <span class="relative flex h-2 w-2" aria-hidden="true">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-500 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
        </span>

        <h2 class="text-sm font-semibold text-white uppercase tracking-wider">
            {{ __('Live Scores') }}
        </h2>

        {{-- Yangilanish belgisi — faqat so'rov ketayotganda. --}}
        <i x-show="loading" x-cloak
           class="fa-solid fa-rotate fa-spin text-slate-600 text-xs ml-auto"
           aria-hidden="true"></i>
    </header>

    {{-- Hech narsa yo'q bo'lsa blokni butunlay yashiramiz: bo'sh
         "Jonli o'yinlar" sarlavhasi sahifada o'rin egallab turmasin. --}}
    <template x-if="rows.length === 0">
        <p class="px-5 py-6 text-sm text-slate-500 text-center">
            {{ __('No live matches right now.') }}
        </p>
    </template>

    <ul class="divide-y divide-slate-700/20">
        <template x-for="m in rows" :key="m.id">
            <li>
                <a :href="matchUrl(m.slug)"
                   class="flex items-center gap-3 px-5 py-3 hover:bg-slate-800/40 transition-colors">

                    {{-- Daqiqa yoki boshlanish vaqti --}}
                    <span class="shrink-0 w-14 text-center">
                        <template x-if="m.is_live">
                            <span class="text-[11px] font-bold text-red-400 tabular-nums"
                                  x-text="m.minute ? m.minute + &quot;'&quot; : 'LIVE'"></span>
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
                            <span class="text-sm text-slate-200 truncate" x-text="m.home"></span>
                            <span class="text-sm font-bold tabular-nums shrink-0"
                                  :class="m.is_live ? 'text-white' : 'text-slate-600'"
                                  x-text="m.home_score ?? '–'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm text-slate-200 truncate" x-text="m.away"></span>
                            <span class="text-sm font-bold tabular-nums shrink-0"
                                  :class="m.is_live ? 'text-white' : 'text-slate-600'"
                                  x-text="m.away_score ?? '–'"></span>
                        </div>
                        <p class="text-[10px] text-slate-600 truncate" x-text="m.league"></p>
                    </div>
                </a>
            </li>
        </template>
    </ul>
</section>
