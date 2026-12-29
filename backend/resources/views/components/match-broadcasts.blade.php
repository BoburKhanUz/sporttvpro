@props(['detail', 'match' => null])

{{--
    "Qayerda ko'rish" — ESPN `broadcasts[]` + loyihaning O'Z kanallari.

    IKKI MANBA, IKKI XIL MA'NO — ataylab ajratilgan:

      • SAYTDAGI OQIMLAR — bizda haqiqatan bor va DARHOL ochiladi. Shuning
        uchun birinchi va havola bilan.
      • RASMIY TRANSLYATSIYA (ESPN) — faqat MA'LUMOT: bu kanallar bizniki
        emas, ularga havola yo'q va ko'pincha boshqa mamlakatda. Ularni
        bosiladigan qilib ko'rsatish foydalanuvchini chalg'itardi.

    `broadcastList()` modelda nomni birlashtiradi: ESPN bir kanalni til va
    region bo'yicha bir necha marta qaytaradi, xom holda ro'yxat
    takrorlarga to'lardi.
--}}

@php
    $broadcasts = $detail->broadcastList();

    // `channels` relation'i MatchController da eager-load qilingan
    // (preventLazyLoading yoqilgan — bu yerda so'rov yubormaymiz).
    // Pleyer bilan bir xil tanlov: sog'lom oqim bor joyda o'lik kanalga
    // havola bermaymiz.
    $channels = $match?->relationLoaded('channels') ? $match->channels : collect();
    $playableIds = \App\Models\Channel::playableStreamsAcross(
        $match?->relationLoaded('primaryChannel') ? $channels->concat([$match->primaryChannel]) : $channels
    )->pluck('channel_id');
    $channels = $channels->whereIn('id', $playableIds);
@endphp

@if($broadcasts !== [] || $channels->isNotEmpty())
<section class="bg-slate-900/40 rounded-2xl border border-slate-700/30 overflow-hidden"
         data-widget="match-broadcasts">
    <header class="px-5 py-4 border-b border-slate-700/30 flex items-center gap-2">
        <i class="fa-solid fa-tv text-red-400 text-sm" aria-hidden="true"></i>
        <h2 class="text-sm font-semibold text-white uppercase tracking-wider">
            {{-- Tepada "Qayerda ko'rish" bloki bor: faqat xorijiy ro'yxat bo'lsa nomi takrorlanmasin --}}
            {{ $channels->isNotEmpty() ? __('Where to Watch') : __('Official Broadcasters') }}
        </h2>
    </header>

    <div class="p-5 space-y-5">
        @if($channels->isNotEmpty())
            <div>
                <p class="text-xs text-slate-500 uppercase tracking-wider mb-2">
                    {{ __('Watch on SPORTTV.PRO') }}
                </p>

                <div class="flex flex-wrap gap-2">
                    @foreach($channels as $channel)
                        <a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $channel->slug]) }}"
                           class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-800/60
                                  border border-slate-700/40 hover:border-red-500/40 hover:bg-slate-800
                                  transition-colors text-sm text-slate-200">
                            <i class="fa-solid fa-play text-[10px] text-red-400" aria-hidden="true"></i>
                            {{ $channel->name }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($broadcasts !== [])
            <div>
                @if($channels->isNotEmpty())
                <p class="text-xs text-slate-500 uppercase tracking-wider mb-2">
                    {{ __('Official Broadcasters') }}
                </p>
                @endif

                <ul class="flex flex-wrap gap-2">
                    @foreach($broadcasts as $broadcast)
                        {{-- Havola ATAYLAB yo'q: bu kanallar bizniki emas. --}}
                        <li class="inline-flex items-center gap-2 px-3 py-2 rounded-xl
                                   bg-slate-800/30 border border-slate-700/30 text-sm text-slate-300">
                            <span>{{ $broadcast['name'] }}</span>

                            @if($broadcast['countries'] !== [])
                                <span class="text-[10px] text-slate-500 uppercase tracking-wider">
                                    {{ implode(', ', $broadcast['countries']) }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <p class="text-[11px] text-slate-500 mt-2">
                    {{ __('Availability depends on your region.') }}
                </p>
            </div>
        @endif
    </div>
</section>
@endif
