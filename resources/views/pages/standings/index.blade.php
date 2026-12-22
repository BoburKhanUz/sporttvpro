{{-- DIQQAT: loyihada <x-app> komponenti YO'Q — layout @extends('layouts.app') orqali
     ishlatiladi va $seo / $hreflangs layout'ga to'g'ridan-to'g'ri view ma'lumoti
     sifatida yetib boradi (layouts/app.blade.php ularni o'zi o'qiydi). --}}
@extends('layouts.app')

@section('content')

@php
    $locale = app()->getLocale();
@endphp

{{-- Page Header --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-red-600/10 border border-red-500/20 flex items-center justify-center">
                <i class="fa-solid fa-ranking-star text-red-400"></i>
            </div>
            <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white">
                {{ __('All Standings') }}
            </h1>
        </div>
        <p class="text-slate-500 text-sm">{{ __('League tables, points and form') }}</p>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-sm text-slate-500 mb-6">
        <a href="{{ route('home', ['locale' => $locale]) }}" class="hover:text-red-400 transition-colors">
            <i class="fa-solid fa-house"></i>
            <span class="sr-only">{{ __('Home') }}</span>
        </a>
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-700" aria-hidden="true"></i>
        <span class="text-slate-400">{{ __('Standings') }}</span>
    </nav>

    @forelse($leaguesBySport as $sportName => $leagues)
    <section class="mb-8 last:mb-0">
        <div class="flex items-center gap-3 mb-4">
            <i class="fa-solid fa-medal text-slate-500 text-sm" aria-hidden="true"></i>
            <h2 class="text-lg md:text-xl font-bold text-white">{{ $sportName }}</h2>
            <span class="text-xs text-slate-600 font-medium">({{ $leagues->count() }})</span>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($leagues as $league)
            @php
                $code = strtoupper((string) $league->country_code);
                // ISO 3166-1 alpha-2 -> bayroq emoji (faqat 2 ta lotin harfi bo'lsa)
                $flag = null;
                if (strlen($code) === 2 && ctype_alpha($code)) {
                    $flag = mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
                }
            @endphp
            <a href="{{ route('standings.show', ['locale' => $locale, 'league' => $league->slug]) }}"
               class="group flex items-center gap-4 rounded-2xl bg-white/[0.02] border border-white/[0.04] hover:border-red-500/30 hover:bg-white/[0.03] p-4 transition-all">

                {{-- Liga logosi --}}
                <div class="w-11 h-11 rounded-xl bg-white/[0.04] border border-white/[0.06] flex items-center justify-center overflow-hidden flex-shrink-0">
                    @if($league->logo_url)
                    <img src="{{ $league->logo_url }}"
                         alt="{{ $league->name }}"
                         loading="lazy"
                         class="w-full h-full object-contain p-1">
                    @else
                    <i class="fa-solid fa-trophy text-slate-600 text-sm" aria-hidden="true"></i>
                    @endif
                </div>

                <div class="flex-1 min-w-0">
                    <h3 class="text-[15px] font-semibold text-white group-hover:text-red-400 transition-colors truncate">
                        {{ $league->name }}
                    </h3>
                    <div class="flex items-center gap-2 mt-1 text-xs text-slate-500">
                        @if($flag)
                        <span aria-hidden="true">{{ $flag }}</span>
                        @endif
                        @if($code)
                        <span class="uppercase tracking-wider">{{ $code }}</span>
                        @endif
                        @if($league->current_season)
                        <span class="text-slate-700" aria-hidden="true">·</span>
                        <span class="tabular-nums">{{ $league->current_season }}</span>
                        @endif
                    </div>
                </div>

                <i class="fa-solid fa-chevron-right text-[10px] text-slate-700 group-hover:text-slate-400 transition-colors flex-shrink-0" aria-hidden="true"></i>
            </a>
            @endforeach
        </div>
    </section>
    @empty
    {{-- Bo'sh holat --}}
    <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-slate-800/50 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid fa-ranking-star text-2xl text-slate-600" aria-hidden="true"></i>
        </div>
        <h3 class="text-base font-bold text-slate-400 mb-1">{{ __('No leagues available yet') }}</h3>
        <p class="text-slate-500 text-sm">{{ __('Standings will appear here once the data is synced.') }}</p>
        <a href="{{ route('home', ['locale' => $locale]) }}"
           class="inline-flex items-center gap-2 mt-5 px-4 py-2 text-sm font-medium text-red-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] rounded-lg transition-colors">
            <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i> {{ __('Home') }}
        </a>
    </div>
    @endforelse

    {{-- Reklama --}}
    <x-ad slot="in_article" class="flex justify-center mt-8" />

</div>

@endsection
