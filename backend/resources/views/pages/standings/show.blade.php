{{-- DIQQAT: loyihada <x-app> komponenti YO'Q — layout @extends('layouts.app') orqali
     ishlatiladi, $seo / $hreflangs layout'ga view ma'lumoti sifatida yetib boradi. --}}
@extends('layouts.app')

@php
    $locale = app()->getLocale();
    $seasonList = collect($seasons ?? [])->filter()->values();

    // JSON-LD uchun barcha guruhlarni tekis ro'yxatga yig'amiz.
    $ldLeague = \App\Services\SeoService::league($league);
    $ldItems = [];
    $ldIndex = 1;
    foreach (($groups ?? collect()) as $ldRows) {
        foreach ($ldRows as $ldRow) {
            $ldTeam = $ldRow->relationLoaded('team') ? $ldRow->team : null;
            if (! $ldTeam) {
                continue;
            }
            $ldItems[] = [
                '@type' => 'ListItem',
                'position' => $ldIndex++,
                'item' => \App\Services\SeoService::team($ldTeam) + ['memberOf' => ['@id' => $ldLeague['@id']]],
            ];
        }
    }
@endphp

{{-- JSON-LD: ItemList (jamoalar tartibi).
     JSON_HEX_TAG/HEX_AMP shart — jamoa nomida "</script>" uchrasa ham skript
     tegidan chiqib keta olmaydi (JSON o'zi haqiqiy bo'lib qolaveradi). --}}
@if(! empty($ldItems))
@push('head')
<script type="application/ld+json">{!! Js::encode(['@@context' => 'https://schema.org'] + $ldLeague) !!}</script>
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => __(':league Standings', ['league' => $league->name]),
    'url' => url()->current(),
    'numberOfItems' => count($ldItems),
    'itemListOrder' => 'https://schema.org/ItemListOrderAscending',
    'itemListElement' => $ldItems,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}
</script>
@endpush
@endif

@section('content')

{{-- Page Header --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-11 h-11 rounded-xl bg-white/[0.04] border border-white/[0.06] flex items-center justify-center overflow-hidden flex-shrink-0">
                        @if($league->logo_url)
                        <x-logo :src="$league->logo_url" size="44" eager class="w-full h-full object-contain p-1" />
                        @else
                        <i class="fa-solid fa-trophy text-slate-600" aria-hidden="true"></i>
                        @endif
                    </div>
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white min-w-0 break-words">
                        {{ __(':league Standings', ['league' => $league->name]) }}
                    </h1>
                </div>
                <p class="text-slate-500 text-sm">
                    {{ __('League Standings') }}
                    @if($season)
                    <span class="text-slate-700" aria-hidden="true">·</span>
                    <span class="text-slate-400 tabular-nums">{{ $season }}</span>
                    @endif
                </p>
            </div>

            {{-- Mavsum tanlagich --}}
            @if($seasonList->count() > 1)
            <form method="GET" x-data
                  action="{{ route('standings.show', ['locale' => $locale, 'league' => $league->slug]) }}"
                  class="flex items-center gap-2 flex-shrink-0">
                <label for="season" class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                    {{ __('Season') }}
                </label>
                <select name="season" id="season"
                        x-on:change="$el.form.requestSubmit()"
                        class="bg-white/[0.04] border border-white/[0.06] text-sm text-white rounded-lg px-3 py-2 focus:outline-none focus:border-red-500/40 transition-colors">
                    @foreach($seasonList as $seasonOption)
                    <option value="{{ $seasonOption }}" @selected($seasonOption === $season)>{{ $seasonOption }}</option>
                    @endforeach
                </select>
                <button type="submit"
                        class="px-3 py-2 rounded-lg text-sm font-medium text-slate-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] transition-colors">
                    <i class="fa-solid fa-arrow-right rtl:rotate-180 text-xs" aria-hidden="true"></i>
                    <span class="sr-only">{{ __('Season') }}</span>
                </button>
            </form>
            @endif
        </div>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

    {{-- Breadcrumb --}}
    <x-breadcrumbs :items="[[__('Standings'), route('standings.index', ['locale' => app()->getLocale()])], [$league->name, null]]" class="mb-6" />

    @if(($groups ?? collect())->isNotEmpty())
        <x-standings-table :groups="$groups" :league="$league" heading="h2" />
    @else
    {{-- Bo'sh holat — bu XATO EMAS, sync hali ishlamagan bo'lishi mumkin --}}
    <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-slate-800/50 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid fa-table-list text-2xl text-slate-600" aria-hidden="true"></i>
        </div>
        <h2 class="text-base font-bold text-slate-400 mb-1">{{ __('No standings data yet') }}</h2>
        <p class="text-slate-500 text-sm">{{ __('Standings will appear here once the data is synced.') }}</p>
        <a href="{{ route('standings.index', ['locale' => $locale]) }}"
           class="inline-flex items-center gap-2 mt-5 px-4 py-2 text-sm font-medium text-red-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] rounded-lg transition-colors">
            <i class="fa-solid fa-arrow-left rtl:rotate-180 text-xs" aria-hidden="true"></i> {{ __('All Standings') }}
        </a>
    </div>
    @endif

    {{-- Reklama --}}
    <x-ad slot="in_article" class="flex justify-center mt-8" />

</div>

@endsection
