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

{{-- ═══════════════════════════════════════════════════════
     TOP BAR — Live indicator + quick category pills
     ═══════════════════════════════════════════════════════ --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-4 h-12 overflow-x-auto scrollbar-hidden">
            {{-- Live indicator --}}
            <div class="flex items-center gap-2 flex-shrink-0 pr-4 border-r border-white/[0.06]">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                </span>
                <span class="text-xs font-semibold text-red-400 uppercase tracking-wider">{{ $liveNow->count() }} {{ __('Live') }}</span>
            </div>

            {{-- Sport category pills --}}
            @foreach($sportsCategories->take(8) as $sport)
            <a href="{{ route('category.show', ['locale' => app()->getLocale(), 'category' => $sport->slug]) }}"
               class="flex-shrink-0 inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium text-slate-400 hover:text-white hover:bg-white/[0.06] transition-colors border border-transparent hover:border-white/[0.06]">
                <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-[10px] text-slate-500"></i>
                {{ $sport->name }}
            </a>
            @endforeach
        </div>
    </div>
</div>


{{-- ═══════════════════════════════════════════════════════
     FEATURED MATCH / HERO EVENT (if live match exists)
     ═══════════════════════════════════════════════════════ --}}
@if($featuredMatches->count())
@php $heroMatch = $featuredMatches->first(); @endphp
<section class="relative overflow-hidden bg-gradient-to-b from-[#0a0d1a] to-[#060918]">
    <div class="absolute inset-0 grid-pattern opacity-40"></div>
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-12">
        <div class="grid lg:grid-cols-5 gap-6">
            {{-- Main featured match --}}
            <div class="lg:col-span-3">
                <div class="rounded-2xl overflow-hidden relative group"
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
                        <div class="flex items-center justify-center gap-6 md:gap-12 py-4 md:py-8">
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

                        {{-- Watch button --}}
                        @if($heroMatch->primaryChannel)
                        <div class="flex items-center justify-center mt-4">
                            <a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $heroMatch->primaryChannel->slug]) }}"
                               class="inline-flex items-center gap-2 px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-all shadow-lg shadow-red-600/20 hover:shadow-red-600/30">
                                <i class="fa-solid fa-play text-xs"></i> {{ __('Watch on :name', ['name' => $heroMatch->primaryChannel->name]) }}
                            </a>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Other matches sidebar --}}
            <div class="lg:col-span-2 space-y-3">
                <div class="flex items-center justify-between mb-1">
                    <h3 class="text-sm font-semibold text-slate-400 uppercase tracking-wider">{{ __('Upcoming') }}</h3>
                    <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
                       class="text-xs text-slate-500 hover:text-red-400 transition-colors">{{ __('View All') }}</a>
                </div>

                @foreach($featuredMatches->skip(1) as $match)
                <div class="rounded-xl bg-white/[0.02] border border-white/[0.04] hover:border-white/[0.08] p-4 transition-colors group">
                    <div class="flex items-center gap-3">
                        {{-- Status --}}
                        <div class="flex-shrink-0 w-12 text-center">
                            @if($match->status === 'live')
                            <span class="text-[10px] font-bold text-red-400 uppercase">{{ __('LIVE') }}</span>
                            @else
                            <span class="text-[11px] font-semibold text-slate-500">@if($match->kickoff_at)<x-local-time :at="$match->kickoff_at" variant="time" />@else{{ __('TBD') }}@endif</span>
                            @endif
                        </div>

                        {{-- Teams --}}
                        <div class="flex-1 min-w-0 space-y-1.5">
                            <div class="flex items-center gap-2">
                                @if($match->home_team_logo_url)
                                <img src="{{ $match->home_team_logo_url }}" class="w-5 h-5 object-contain flex-shrink-0" alt="">
                                @else
                                <div class="w-5 h-5 rounded bg-white/[0.04] flex items-center justify-center flex-shrink-0">
                                    <i class="fa-solid fa-shield-halved text-[8px] text-slate-500"></i>
                                </div>
                                @endif
                                <span class="text-sm text-white truncate">{{ $match->displayHomeTeam() }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                @if($match->away_team_logo_url)
                                <img src="{{ $match->away_team_logo_url }}" class="w-5 h-5 object-contain flex-shrink-0" alt="">
                                @else
                                <div class="w-5 h-5 rounded bg-white/[0.04] flex items-center justify-center flex-shrink-0">
                                    <i class="fa-solid fa-shield-halved text-[8px] text-slate-500"></i>
                                </div>
                                @endif
                                <span class="text-sm text-white truncate">{{ $match->displayAwayTeam() }}</span>
                            </div>
                        </div>

                        {{-- Sport --}}
                        @if($match->sport)
                        <span class="text-[10px] text-slate-600 flex-shrink-0">{{ $match->sport->name }}</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
@endif


{{-- ═══════════════════════════════════════════════════════
     LIVE NOW — Channel grid
     ═══════════════════════════════════════════════════════ --}}
@if($liveNow->count())
<section class="py-8 md:py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-3">
                <span class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-red-500"></span>
                </span>
                <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Live Channels') }}</h2>
                <span class="text-xs text-slate-600 font-medium">({{ $liveNow->count() }})</span>
            </div>
            <a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group">
                {{ __('All channels') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            @foreach($liveNow as $channel)
                @include('components.channel-card', ['channel' => $channel])
            @endforeach
        </div>
    </div>
</section>
@endif


{{-- ═══════════════════════════════════════════════════════
     JONLI SKORBORD — o'zini yangilaydi (Alpine polling)

     Birinchi chizish SERVERDA: `$liveScoreboard` controller'dan keladi va
     o'zi 30 soniya kesh'langan. Shu sababli sahifa ochilishi bilan hisob
     KO'RINADI (bo'sh quti emas), JS'siz brauzer va qidiruv tizimlari ham
     mazmunni oladi, hamda birinchi AJAX so'rovi keraksiz bo'ladi.

     Jonli va yaqin o'yin bo'lmasa blok UMUMAN chiqmaydi.
     ═══════════════════════════════════════════════════════ --}}
@if($liveScoreboard['live'] !== [] || $liveScoreboard['upcoming'] !== [])
<section class="py-8 md:py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <x-live-scoreboard :initial="$liveScoreboard" />
    </div>
</section>
@endif

{{-- ═══════════════════════════════════════════════════════
     STANDINGS — Top 5 mini-jadval (eng muhim liga)
     $homeStandings bo'sh bo'lsa blok UMUMAN chiqmaydi
     ═══════════════════════════════════════════════════════ --}}
@if($homeStandings && $homeStandings->isNotEmpty())
<section class="py-8 md:py-12" data-widget="home-standings">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-3">
                <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Standings') }}</h2>
                @if($homeStandingsLeague)
                <a href="{{ route('standings.show', ['locale' => app()->getLocale(), 'league' => $homeStandingsLeague->slug]) }}"
                   class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors truncate">{{ $homeStandingsLeague->name }}</a>
                @endif
            </div>
            <a href="{{ route('standings.index', ['locale' => app()->getLocale()]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group flex-shrink-0">
                {{ __('View All') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
        </div>

        {{-- Mini-jadval keng ekranda butun kenglikni egallamasin --}}
        <div class="max-w-2xl">
            <x-standings-table :groups="$homeStandings" :league="$homeStandingsLeague" :compact="true" />
        </div>
    </div>
</section>
@endif


{{-- Ad: Home Mid Banner --}}
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
    <x-ad slot="home_mid" class="flex justify-center" />
</div>


{{-- ═══════════════════════════════════════════════════════
     SPORTS CATEGORIES
     ═══════════════════════════════════════════════════════ --}}
@if($sportsCategories->count())
<section class="py-8 md:py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-lg md:text-xl font-bold text-white mb-5">{{ __('Sports') }}</h2>
        <div class="grid grid-cols-4 sm:grid-cols-5 md:grid-cols-6 lg:grid-cols-8 gap-2 sm:gap-3">
            @foreach($sportsCategories as $sport)
            <a href="{{ route('category.show', ['locale' => app()->getLocale(), 'category' => $sport->slug]) }}"
               class="group">
                <div class="rounded-xl p-3 sm:p-4 text-center bg-white/[0.02] border border-white/[0.04] group-hover:border-red-500/20 group-hover:bg-white/[0.04] transition-all duration-200">
                    <div class="w-10 h-10 rounded-lg bg-red-500/8 flex items-center justify-center mx-auto mb-2 group-hover:bg-red-500/15 transition-colors">
                        <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-base text-red-400"></i>
                    </div>
                    <span class="text-[11px] font-medium text-slate-400 block truncate">{{ $sport->name }}</span>
                </div>
            </a>
            @endforeach
        </div>
    </div>
</section>
@endif


{{-- ═══════════════════════════════════════════════════════
     NEWS SECTION
     ═══════════════════════════════════════════════════════ --}}
@if($latestNews->count())
<section class="py-8 md:py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <h2 class="text-lg md:text-xl font-bold text-white">{{ __('Latest News') }}</h2>
            <a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}"
               class="text-xs font-medium text-slate-500 hover:text-red-400 transition-colors flex items-center gap-1.5 group">
                {{ __('All news') }} <i class="fa-solid fa-chevron-right text-[9px] group-hover:translate-x-0.5 transition-transform"></i>
            </a>
        </div>

        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
            {{-- First item — larger --}}
            @php $firstNews = $featuredNews ?: $latestNews->first(); $firstTr = $firstNews?->translations->first(); @endphp
            @if($firstTr)
            <a href="{{ route('news.show', ['locale' => app()->getLocale(), 'news' => $firstNews->id, 'slug' => $firstTr->slug]) }}"
               class="md:col-span-2 lg:col-span-1 lg:row-span-2 group relative rounded-2xl overflow-hidden card-hover h-full flex flex-col">
                <div class="absolute inset-0 bg-gradient-to-br from-slate-800/50 to-slate-900/80 border border-white/[0.06] rounded-2xl group-hover:border-red-500/20 transition-colors duration-300"></div>
                <div class="relative flex flex-col flex-1">
                    @if($firstNews->image_path)
                    <div class="aspect-video lg:aspect-auto lg:flex-1 overflow-hidden">
                        <img src="{{ $firstNews->image_url }}" alt="{{ $firstTr->title }}"
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700" loading="eager">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
                    </div>
                    @else
                    <div class="aspect-video lg:aspect-auto lg:flex-1 overflow-hidden bg-gradient-to-br from-slate-800 to-slate-900 flex items-center justify-center">
                        <i class="fa-solid fa-newspaper text-4xl text-slate-700"></i>
                    </div>
                    @endif
                    <div class="p-5 flex-shrink-0">
                        @if($firstNews->is_featured)
                        <span class="badge-featured text-[10px] mb-3">
                            <i class="fa-solid fa-star text-[8px]"></i> {{ __('Featured') }}
                        </span>
                        @endif
                        <h3 class="font-bold text-base md:text-lg leading-snug mb-2 group-hover:text-red-400 transition-colors line-clamp-2">{{ $firstTr->title }}</h3>
                        @if($firstTr->excerpt)
                        <p class="text-sm text-slate-500 line-clamp-2 leading-relaxed">{{ $firstTr->excerpt }}</p>
                        @endif
                        @if($firstNews->published_at)
                        <time class="text-[11px] text-slate-600 mt-3 flex items-center gap-1">
                            <i class="fa-regular fa-clock text-[9px]"></i> {{ $firstNews->published_at->diffForHumans() }}
                        </time>
                        @endif
                    </div>
                </div>
            </a>
            @endif

            {{-- Remaining news --}}
            @foreach($latestNews->reject(fn($n) => $firstNews && $n->id === $firstNews->id)->take(4) as $newsItem)
                @php $tr = $newsItem->translations->first(); @endphp
                @if($tr)
                    @include('components.news-card', ['news' => $newsItem, 'tr' => $tr])
                @endif
            @endforeach
        </div>
    </div>
</section>
@endif

@endsection
