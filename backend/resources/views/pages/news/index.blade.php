@extends('layouts.app')

@section('content')

{{-- Page Header --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-white">
                    @if($activeTag ?? false)
                        #{{ $activeTag->name }} — {{ __('News') }}
                    @elseif($activeSport ?? false)
                        {{ __(':sport — News', ['sport' => $activeSport->name]) }}
                    @else
                        {{ __('Sports News') }}
                    @endif
                </h1>
                <p class="text-slate-500 mt-1.5 text-sm">{{ __('Latest news, analysis and match reports') }}</p>
            </div>
            <div class="text-sm text-slate-500">
                <span class="text-white font-bold">{{ $news->total() }}</span> {{ __('articles') }}
            </div>
        </div>
    </div>
</div>

{{-- Sport Filter Tabs --}}
@if(isset($sportsCategories) && $sportsCategories->count())
<div class="border-b border-white/[0.04] bg-[#080b16]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-1 overflow-x-auto scrollbar-hidden py-3">
            <a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}"
               class="flex-shrink-0 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ !($activeSport ?? false) ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                {{ __('All') }}
            </a>
            @foreach($sportsCategories as $sport)
            <a href="{{ route('news.bySport', ['locale' => app()->getLocale(), 'sport' => $sport->slug]) }}"
               class="flex-shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ ($activeSport ?? false) && $activeSport->id === $sport->id ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-[10px]"></i>
                {{ $sport->name }}
                @if($sport->news_count)
                <span class="text-[10px] opacity-60">{{ $sport->news_count }}</span>
                @endif
            </a>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Content --}}
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10">
    @if($news->count())
    <h2 class="sr-only">{{ __('Latest News') }}</h2>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        @foreach($news as $newsItem)
            @php $tr = $newsItem->translations->first(); @endphp
            @if($tr)
                @include('components.news-card', ['news' => $newsItem, 'tr' => $tr])
            @endif
        @endforeach
    </div>

    {{-- Pagination --}}
    @if($news->hasPages())
    <div class="mt-10">
        {{ $news->links() }}
    </div>
    @endif

    @else
    <div class="rounded-2xl bg-white/[0.02] border border-white/[0.04] p-16 text-center">
        <div class="w-16 h-16 rounded-2xl bg-slate-800/50 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid fa-newspaper text-2xl text-slate-600"></i>
        </div>
        <h2 class="text-lg font-bold text-slate-400 mb-1">
            @if($activeSport ?? false)
                {{ __('No :sport News', ['sport' => $activeSport->name]) }}
            @else
                {{ __('No News Yet') }}
            @endif
        </h2>
        <p class="text-slate-500 text-sm max-w-sm mx-auto">
            @if($activeSport ?? false)
                {{ __('No :sport news at the moment.', ['sport' => $activeSport->name]) }}
            @else
                {{ __('Check back later for the latest sports news.') }}
            @endif
        </p>
        @if($activeSport ?? false)
        <a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}"
           class="inline-flex items-center gap-2 mt-5 px-4 py-2 text-sm font-medium text-red-400 hover:text-white bg-white/[0.04] hover:bg-white/[0.06] rounded-lg transition-colors">
            <i class="fa-solid fa-arrow-left rtl:rotate-180 text-xs"></i> {{ __('View all news') }}
        </a>
        @endif
    </div>
    @endif
</section>

@endsection
