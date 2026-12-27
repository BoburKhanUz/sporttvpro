@extends('layouts.app')

@push('head')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@graph": [
        {
            "@@type": "WebSite",
            "@@id": "{{ url('/') }}/#website",
            "url": "{{ url('/') }}",
            "name": "SPORTTV.PRO",
            "description": "Live Sports Streaming & Sports News"
        },
        {
            "@@type": "Organization",
            "@@id": "{{ url('/') }}/#organization",
            "name": "SPORTTV.PRO",
            "url": "{{ url('/') }}",
            "logo": {
                "@@type": "ImageObject",
                "url": "{{ asset('images/og-default.jpg') }}"
            }
        }
    ]
}
</script>
@endpush

@section('content')

@php
    $locale = app()->getLocale();
    $heroMatch = $featuredMatches->first();
    $otherMatches = $featuredMatches->skip(1);

    // O'yinlar ro'yxati BITTA: jonli o'yin bor yoki yaqin soatlarda yetarlicha
    // o'yin bo'lsa — o'zi yangilanadigan skorbord, aks holda oddiy ro'yxat.
    // Ilgari ikkalasi ham chiqib, bir xil o'yinlar ikki marta turardi.
    $showScoreboard = $liveScoreboard['live'] !== [] || count($liveScoreboard['upcoming']) > 3;

    // Skorbordda bitta-ikkita o'yin bo'lsa yarmi bo'sh turmasin: keyingi o'yinlar bilan to'ldiramiz
    $boardIds = collect($liveScoreboard['live'])->concat($liveScoreboard['upcoming'])->pluck('id');
    $laterMatches = $otherMatches->whereNotIn('id', $boardIds)->take(max(0, 5 - $boardIds->count()));

    $hasStandings = $homeStandings && $homeStandings->isNotEmpty();
@endphp

<h1 class="sr-only">{{ __('Live Sports TV & News') }}</h1>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8 space-y-10 md:space-y-12">

    {{-- Asosiy o'yin + o'yinlar ro'yxati --}}
    @if($heroMatch)
    <section class="grid lg:grid-cols-5 gap-5">
        <div class="min-w-0 {{ $showScoreboard || $otherMatches->isNotEmpty() ? 'lg:col-span-3' : 'lg:col-span-5' }}">
            <div class="rounded-2xl overflow-hidden relative group h-full flex flex-col justify-center"
                 style="background: linear-gradient(135deg, rgba(15,23,42,0.9) 0%, rgba(30,20,50,0.9) 100%);">
                <div class="absolute inset-0 border border-white/[0.06] rounded-2xl"></div>
                {{-- Subtle glow --}}
                @if($heroMatch->status === 'live')
                <div class="absolute -top-20 -right-20 w-60 h-60 bg-red-500/10 rounded-full blur-3xl"></div>
                @endif

                <div class="relative p-6 md:p-8">
                    {{-- Top row: status + competition --}}
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center gap-3">
                            @if($heroMatch->status === 'live')
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-red-600 text-white text-[11px] font-bold rounded-lg uppercase tracking-wider">
                                <span class="w-1.5 h-1.5 bg-white rounded-full live-pulse"></span> {{ __('LIVE') }}
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-slate-700/80 text-slate-300 text-[11px] font-semibold rounded-lg">
                                <i class="fa-regular fa-clock text-[10px]"></i>
                                @if($heroMatch->kickoff_at)<x-local-time :at="$heroMatch->kickoff_at" variant="datetime-short" />@else{{ __('TBD') }}@endif
                            </span>
                            @endif
                            @if($heroMatch->displayLeague())
                            <span class="text-xs text-slate-500 font-medium">{{ $heroMatch->displayLeague() }}</span>
                            @endif
                        </div>
                        @if($heroMatch->sport)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-white/[0.04] text-slate-400 text-[11px] font-medium rounded-lg border border-white/[0.04]">
                            <i class="fa-solid {{ $heroMatch->sport->icon ?? 'fa-medal' }} text-[10px]"></i>
                            {{ $heroMatch->sport->name }}
                        </span>
                        @endif
                    </div>

                    {{-- Teams face-off --}}
                    <div dir="ltr" class="flex items-center justify-center gap-6 md:gap-12 py-4">
                        <div class="text-center flex-1">
                            <div class="w-16 h-16 md:w-20 md:h-20 rounded-2xl bg-white/[0.04] border border-white/[0.06] flex items-center justify-center mx-auto mb-3 overflow-hidden">
                                @if($heroMatch->home_team_logo_url)
                                <img src="{{ $heroMatch->home_team_logo_url }}" alt="{{ $heroMatch->displayHomeTeam() }}" class="w-12 h-12 md:w-14 md:h-14 object-contain">
                                @else
                                <i class="fa-solid fa-shield-halved text-2xl md:text-3xl text-blue-400/80"></i>
                                @endif
                            </div>
                            <h3 class="font-bold text-white text-sm md:text-base">{{ $heroMatch->displayHomeTeam() }}</h3>
                            <span class="text-[10px] text-slate-600 uppercase tracking-wider">{{ __('match.home') }}</span>
                        </div>

                        <div class="flex-shrink-0 text-center">
                            @php
                                $scoreParts = $heroMatch->score_display ? explode('-', str_replace([':', ' - '], '-', $heroMatch->score_display)) : [];
                                $homeScore = isset($scoreParts[0]) ? trim($scoreParts[0]) : null;
                                $awayScore = isset($scoreParts[1]) ? trim($scoreParts[1]) : null;
                            @endphp
                            @if($heroMatch->status === 'live' && $heroMatch->score_display)
                            <div class="text-3xl md:text-4xl font-black text-white tracking-wider">
                                {{ $homeScore ?? 0 }} <span class="text-slate-600 mx-1">:</span> {{ $awayScore ?? 0 }}
                            </div>
                            @else
                            <div class="text-2xl md:text-3xl font-extrabold text-slate-600">VS</div>
                            @endif
                            @if($heroMatch->kickoff_at && $heroMatch->status !== 'live')
                            <div class="text-[10px] text-slate-600 mt-1"><x-local-time :at="$heroMatch->kickoff_at" variant="time" /></div>
                            @endif
                        </div>

                        <div class="text-center flex-1">
                            <div class="w-16 h-16 md:w-20 md:h-20 rounded-2xl bg-white/[0.04] border border-white/[0.06] flex items-center justify-center mx-auto mb-3 overflow-hidden">
                                @if($heroMatch->away_team_logo_url)
                                <img src="{{ $heroMatch->away_team_logo_url }}" alt="{{ $heroMatch->displayAwayTeam() }}" class="w-12 h-12 md:w-14 md:h-14 object-contain">
                                @else
                                <i class="fa-solid fa-shield-halved text-2xl md:text-3xl text-emerald-400/80"></i>
                                @endif
                            </div>
                            <h3 class="font-bold text-white text-sm md:text-base">{{ $heroMatch->displayAwayTeam() }}</h3>
                            <span class="text-[10px] text-slate-600 uppercase tracking-wider">{{ __('match.away') }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-3 mt-4">
                        @if($heroMatch->primaryChannel)
                        <a href="{{ route('channel.show', ['locale' => $locale, 'channel' => $heroMatch->primaryChannel->slug]) }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                            <i class="fa-solid fa-play text-xs"></i> {{ __('Watch on :name', ['name' => $heroMatch->primaryChannel->name]) }}
                        </a>
                        @endif
                        <a href="{{ route('matches.show', ['locale' => $locale, 'match' => $heroMatch->slug]) }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 bg-white/[0.06] hover:bg-white/[0.12] text-white text-sm font-semibold rounded-xl transition-colors">
                            {{ __('Match details') }} <i class="fa-solid fa-chevron-right text-[10px] rtl:rotate-180"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        @if($showScoreboard)
        <div class="min-w-0 lg:col-span-2">
            <x-live-scoreboard :initial="$liveScoreboard" :hide="$heroMatch->id">
                @foreach($laterMatches as $match)
                @include('pages.home._match-row', ['match' => $match])
                @endforeach
            </x-live-scoreboard>
        </div>
        @elseif($otherMatches->isNotEmpty())
        <div class="min-w-0 lg:col-span-2">
            <div class="h-full bg-slate-900/40 rounded-2xl border border-slate-700/30 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-700/30 flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold text-white uppercase tracking-wider">{{ __('Upcoming') }}</h2>
                    <a href="{{ route('matches.index', ['locale' => $locale]) }}" class="text-xs text-slate-400 hover:text-red-400 transition-colors">{{ __('View All') }}</a>
                </div>
                <ul class="divide-y divide-slate-700/20">
                    @foreach($otherMatches as $match)
                    @include('pages.home._match-row', ['match' => $match])
                    @endforeach
                </ul>
            </div>
        </div>
        @endif
    </section>
    @endif

    {{-- Sport turlari --}}
    @if($sportsCategories->count())
    <nav aria-label="{{ __('Sports') }}" data-widget="home-sports">
        <x-section-heading :title="__('Sports')" />
        <div class="grid grid-cols-4 sm:grid-cols-5 lg:grid-cols-10 gap-2">
            @foreach($sportsCategories as $sport)
            <a href="{{ route('category.show', ['locale' => $locale, 'category' => $sport->slug]) }}"
               class="group min-w-0 flex flex-col items-center gap-2 px-1.5 py-3 rounded-xl bg-slate-900/40 border border-slate-700/30 hover:border-red-500/30 hover:bg-slate-800/40 transition-colors">
                <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-lg text-red-400" aria-hidden="true"></i>
                <span class="w-full text-center text-[10px] sm:text-[11px] leading-tight break-words hyphens-auto font-medium text-slate-300 group-hover:text-white line-clamp-2">{{ $sport->name }}</span>
            </a>
            @endforeach
        </div>
    </nav>
    @endif

    {{-- Jonli kanallar --}}
    @if($liveNow->count())
    <section>
        <x-section-heading :title="__('Live Channels')" :href="route('live.index', ['locale' => $locale])" :link="__('All channels')" />
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            @foreach($liveNow as $channel)
                @include('components.channel-card', ['channel' => $channel])
            @endforeach
        </div>
    </section>
    @endif

    {{-- Bo'sh reklama joyi oraliq qoldirmasin --}}
    <div class="empty:hidden"><x-ad slot="home_mid" class="flex justify-center" /></div>

    {{-- Yangiliklar + turnir jadvali. Biri bo'lmasa ikkinchisi butun kenglikni oladi. --}}
    @if($latestNews->count() || $hasStandings)
    <div class="grid lg:grid-cols-3 gap-x-5 gap-y-10 items-start">
        @if($latestNews->count())
        @php $firstNews = $featuredNews ?: $latestNews->first(); $firstTr = $firstNews?->translations->first(); @endphp
        <section class="min-w-0 {{ $hasStandings ? 'lg:col-span-2' : 'lg:col-span-3' }}">
            <x-section-heading :title="__('Latest News')" :href="route('news.index', ['locale' => $locale])" :link="__('All news')" />
            <div class="grid sm:grid-cols-2 gap-5">
                @if($firstTr)
                <a href="{{ route('news.show', ['locale' => $locale, 'news' => $firstNews->id, 'slug' => $firstTr->slug]) }}"
                   class="sm:col-span-2 group grid sm:grid-cols-2 rounded-2xl overflow-hidden border border-white/[0.06] bg-slate-900/50 hover:border-red-500/20 transition-colors">
                    <x-news-image :news="$firstNews" :alt="$firstTr->title" :eager="true" icon-class="text-7xl" class="aspect-video sm:min-h-56 sm:h-full sm:w-full" />
                    <div class="p-5 flex flex-col justify-center items-start">
                        @if($firstNews->is_featured)
                        <span class="badge-featured text-[10px] mb-3"><i class="fa-solid fa-star text-[8px]"></i> {{ __('Featured') }}</span>
                        @endif
                        <h3 class="font-bold text-lg leading-snug mb-2 group-hover:text-red-400 transition-colors line-clamp-3">{{ $firstTr->title }}</h3>
                        @if($firstTr->excerpt)
                        <p class="text-sm text-slate-400 line-clamp-3 leading-relaxed">{{ $firstTr->excerpt }}</p>
                        @endif
                        @if($firstNews->published_at)
                        <time datetime="{{ $firstNews->published_at->toISOString() }}" class="text-[11px] text-slate-500 mt-3 flex items-center gap-1">
                            <i class="fa-regular fa-clock text-[9px]"></i> {{ $firstNews->published_at->diffForHumans() }}
                        </time>
                        @endif
                    </div>
                </a>
                @endif
                @foreach($latestNews->reject(fn ($n) => $firstNews && $n->id === $firstNews->id)->take(4) as $newsItem)
                    @include('components.news-card', ['news' => $newsItem, 'tr' => $newsItem->translations->first()])
                @endforeach
            </div>
        </section>
        @endif

        @if($hasStandings)
        <section class="min-w-0 {{ $latestNews->count() ? '' : 'lg:col-span-3' }}" data-widget="home-standings">
            <x-section-heading :title="__('Standings')" :href="route('standings.index', ['locale' => $locale])" />
            @if($homeStandingsLeague)
            <a href="{{ route('standings.show', ['locale' => $locale, 'league' => $homeStandingsLeague->slug]) }}"
               class="block mb-3 text-sm font-medium text-slate-400 hover:text-red-400 transition-colors">{{ $homeStandingsLeague->name }}</a>
            @endif
            <x-standings-table :groups="$homeStandings" :league="$homeStandingsLeague" :compact="true" />
        </section>
        @endif
    </div>
    @endif
</div>

@endsection
