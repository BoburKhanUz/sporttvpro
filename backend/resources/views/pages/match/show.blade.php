@extends('layouts.app')

@push('head')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@type": "SportsEvent",
    "name": {!! Js::encode($match->displayHomeTeam() . ' vs ' . $match->displayAwayTeam()) !!},
    "description": {!! Js::encode($seo['metaDescription'] ?? '') !!},
    "startDate": "{{ $match->kickoff_at->toIso8601String() }}",
    "eventStatus": "{{ $match->status === 'postponed' ? 'https://schema.org/EventPostponed' : 'https://schema.org/EventScheduled' }}",
    "eventAttendanceMode": "https://schema.org/OnlineEventAttendanceMode",
    "location": {
        "@@type": "VirtualLocation",
        "url": "{{ url()->current() }}"
    },
    "competitor": [
        {
            "@@type": "SportsTeam",
            "name": {!! Js::encode($match->displayHomeTeam()) !!}
        },
        {
            "@@type": "SportsTeam",
            "name": {!! Js::encode($match->displayAwayTeam()) !!}
        }
    ]
    @if($match->displayLeague())
    ,"superEvent": {
        "@@type": "SportsEvent",
        "name": {!! Js::encode($match->displayLeague()) !!}
    }
    @endif
    ,"organizer": {
        "@@type": "Organization",
        "name": "SPORTTV.PRO",
        "url": "{{ config('app.url') }}"
    }
}
</script>

@if($miniStandings)
<style>
    /* O'ynayotgan ikki jamoa qatorini ajratib ko'rsatish.
       !important SHART: mini jadvalning yopishqoq (sticky) ustunlarida
       qattiq fon klassi bor, aks holda <tr> foni ular ostida ko'rinmaydi.
       data-playing atributini Alpine o'rnatadi (pastdagi x-init). */
    .mini-standings tbody tr[data-playing] > td {
        background-color: #2b1220 !important;
    }
    .mini-standings tbody tr[data-playing] > td:nth-child(2) span {
        color: #fca5a5;
    }
</style>
@endif
@endpush

@section('content')

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-sm text-slate-500 mb-4">
        <a href="{{ route('home', ['locale' => app()->getLocale()]) }}" class="hover:text-red-400 transition-colors"><i class="fa-solid fa-house"></i></a>
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-600"></i>
        <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}" class="hover:text-red-400 transition-colors">{{ __('Matches') }}</a>
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-600"></i>
        <span class="text-slate-300 truncate">{{ $match->displayHomeTeam() }} vs {{ $match->displayAwayTeam() }}</span>
    </nav>

    {{-- Match Header --}}
    {{-- Jamoa nomlari ikki ustunda, shuning uchun sahifaning yagona sarlavhasi alohida --}}
    <h1 class="sr-only">{{ $match->displayHomeTeam() }} vs {{ $match->displayAwayTeam() }}</h1>
    <div class="bg-gradient-to-r from-slate-900 via-slate-900/80 to-slate-900 border border-slate-800 rounded-2xl p-6 mb-6">
        <div class="flex items-center gap-3 mb-4">
            @if($match->sport)
            <span class="text-sm text-red-400 font-medium"><i class="fa-solid {{ $match->sport->icon ?? 'fa-medal' }} mr-1"></i> {{ $match->sport->name }}</span>
            @endif
            @if($match->displayLeague())
            <span class="text-sm text-slate-500">• {{ $match->displayLeague() }}</span>
            @endif
            @if($match->venue)
            <span class="text-sm text-slate-600 hidden sm:inline">• <i class="fa-solid fa-location-dot mr-0.5"></i> {{ $match->venue }}</span>
            @endif

            @php $badge = $match->status_badge; @endphp
            <span class="ml-auto px-3 py-1 text-xs font-bold uppercase rounded-full {{ $badge['class'] }}">
                @if($match->status === 'live')
                <span class="w-1.5 h-1.5 bg-white rounded-full animate-pulse inline-block mr-1"></span>
                @endif
                {{ $badge['label'] }}
            </span>
        </div>

        {{-- Teams Row --}}
        {{-- dir="ltr": arabchada mezbon o'ngga o'tib, hisob esa o'tmay, natija teskari o'qilardi --}}
        <div dir="ltr" class="flex items-center justify-center gap-6 sm:gap-10">
            <div class="flex-1 text-center">
                @if($match->home_team_logo_url)
                <img src="{{ $match->home_team_logo_url }}" alt="{{ $match->displayHomeTeam() }}" class="w-16 h-16 sm:w-20 sm:h-20 mx-auto object-contain mb-3" loading="eager">
                @else
                <div class="w-16 h-16 sm:w-20 sm:h-20 mx-auto bg-slate-800 rounded-xl flex items-center justify-center mb-3">
                    <i class="fa-solid fa-shield text-2xl text-slate-600"></i>
                </div>
                @endif
                {{-- Jamoasi hali noma'lum (TBD) o'yinda havola qo'yadigan sahifa yo'q. --}}
                @if($match->homeTeam)
                <h2 class="text-lg sm:text-xl font-bold">
                    <a href="{{ route('team.show', ['locale' => app()->getLocale(), 'team' => $match->homeTeam->slug]) }}"
                       class="hover:text-red-400 transition-colors">{{ $match->homeTeam->name }}</a>
                </h2>
                @else
                <h2 class="text-lg sm:text-xl font-bold">{{ $match->displayHomeTeam() }}</h2>
                @endif
                <p class="text-xs text-slate-500 mt-0.5">{{ __('match.home') }}</p>
            </div>

            <div class="flex flex-col items-center gap-1 flex-shrink-0">
                @if($match->score_display)
                <span class="text-3xl sm:text-4xl font-black text-red-400">{{ $match->score_display }}</span>
                @else
                <span class="text-xl font-extrabold text-slate-500">VS</span>
                @endif
                <span class="text-xs text-slate-500">
                    <x-local-time :at="$match->kickoff_at" variant="date" />
                </span>
                <span class="text-xs text-slate-600">
                    <x-local-time :at="$match->kickoff_at" variant="time" />
                </span>
            </div>

            <div class="flex-1 text-center">
                @if($match->away_team_logo_url)
                <img src="{{ $match->away_team_logo_url }}" alt="{{ $match->displayAwayTeam() }}" class="w-16 h-16 sm:w-20 sm:h-20 mx-auto object-contain mb-3" loading="eager">
                @else
                <div class="w-16 h-16 sm:w-20 sm:h-20 mx-auto bg-slate-800 rounded-xl flex items-center justify-center mb-3">
                    <i class="fa-solid fa-shield text-2xl text-slate-600"></i>
                </div>
                @endif
                @if($match->awayTeam)
                <h2 class="text-lg sm:text-xl font-bold">
                    <a href="{{ route('team.show', ['locale' => app()->getLocale(), 'team' => $match->awayTeam->slug]) }}"
                       class="hover:text-red-400 transition-colors">{{ $match->awayTeam->name }}</a>
                </h2>
                @else
                <h2 class="text-lg sm:text-xl font-bold">{{ $match->displayAwayTeam() }}</h2>
                @endif
                <p class="text-xs text-slate-500 mt-0.5">{{ __('match.away') }}</p>
            </div>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Main Column --}}
        <div class="lg:col-span-2 min-w-0 space-y-6">
            {{-- Player --}}
            @if($streams->isNotEmpty())
            @include('components.player', ['streams' => $streams->toArray(), 'poster' => null, 'channelId' => $watchChannel?->id])

            {{-- Ad: Below Player --}}
            <x-ad slot="player_below" class="flex justify-center" />

            {{-- Broadcast Info --}}
            @if($watchChannel)
            <div class="flex items-center gap-3 px-4 py-3 bg-slate-900/60 border border-slate-800 rounded-xl text-sm">
                <i class="fa-solid fa-tower-broadcast text-red-400"></i>
                <span class="text-slate-400">{{ __('Broadcasting on') }}</span>
                <a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $watchChannel->slug]) }}"
                   class="text-white font-medium hover:text-red-400 transition-colors">{{ $watchChannel->name }}</a>
            </div>
            @endif
            @elseif($youtubeLive)
            <section data-widget="youtube-live">
                <iframe src="https://www.youtube.com/embed/live_stream?channel={{ $youtubeLive }}"
                        title="{{ $match->displayHomeTeam() }} vs {{ $match->displayAwayTeam() }}"
                        class="w-full aspect-video rounded-2xl border border-slate-800 bg-black"
                        allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
                <p class="mt-2 text-sm text-slate-400">{{ __('Official league broadcast on YouTube. It may be showing a different match.') }}</p>
            </section>
            @include('pages.match._where-to-watch')
            @else
            <div class="px-4 py-8 bg-slate-900 border border-slate-800 rounded-2xl flex flex-col items-center justify-center text-center">
                <i class="fa-solid fa-tv text-4xl text-slate-700 mb-3"></i>
                @if($match->status === 'scheduled' && $match->kickoff_at->isPast())
                {{-- Manba holatni kechikib yangilaydi: "Boshlanish vaqti … 1 soat avval" chiqardi --}}
                <p class="text-slate-400 font-medium">{{ __('The match should have started. Waiting for an update.') }}</p>
                @elseif($match->status === 'scheduled')
                <p class="text-slate-400 font-medium">{{ __('Match starts at') }} <x-local-time :at="$match->kickoff_at" variant="time" class="font-semibold text-white" /></p>
                <p class="text-slate-500 text-sm mt-1">{{ $match->kickoff_at->diffForHumans() }}</p>
                @elseif($match->status === 'finished')
                <p class="text-slate-400 font-medium">{{ __('Match has ended') }}</p>
                @else
                <p class="text-slate-400 font-medium">{{ __('No stream available') }}</p>
                @endif
            </div>
            @include('pages.match._where-to-watch')
            @endif

            {{-- Match Description --}}
            @if($match->description)
            <div class="p-6 bg-slate-900/60 border border-slate-800 rounded-2xl">
                <h3 class="font-semibold mb-2 flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-red-400"></i> {{ __('Match Info') }}
                </h3>
                <p class="text-slate-400 leading-relaxed">{{ $match->description }}</p>
            </div>
            @endif

            {{-- Mini turnir jadvali — faqat liga bog'langan VA jadvalda qator bor bo'lsa.
                 $miniStandings null bo'lishi normal holat (league_id bo'sh o'yinlar). --}}
            @if($miniStandings)
            <section class="mini-standings p-5 bg-slate-900/60 border border-slate-800 rounded-2xl"
                     x-data="{ playing: {{ Js::from($miniStandingsTeams) }} }"
                     x-init="$nextTick(() => $el.querySelectorAll('tbody tr').forEach((row) => {
                         const name = row.querySelector('td:nth-child(2) span')?.textContent.trim();
                         if (name && playing.includes(name)) { row.dataset.playing = '1'; }
                     }))">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h3 class="font-semibold flex items-center gap-2">
                        <i class="fa-solid fa-list-ol text-red-400"></i> {{ __('League Standings') }}
                    </h3>
                    <a href="{{ route('standings.show', ['locale' => app()->getLocale(), 'league' => $standingsLeague->slug]) }}"
                       class="text-xs font-medium text-red-400 hover:text-red-300 transition-colors whitespace-nowrap">
                        {{ __('Full table') }} <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                </div>

                <x-standings-table :groups="$miniStandings" :league="$standingsLeague" :compact="true" />

                @if(count($miniStandingsTeams))
                <p class="mt-3 text-[11px] text-slate-500">
                    {{ __('Highlighted rows show the teams in this match.') }}
                </p>
                @endif
            </section>
            @endif

            {{-- Tafsilot bloklari — `matches:sync-details` cron to'ldiradi.
                 $detail null bo'lishi NORMAL: cron hali yurmagan, yoki o'yin
                 ESPN qoplamagan ligada. Har bir komponent o'z blokini
                 bo'sh bo'lsa umuman chizmaydi. --}}
            @if($detail)
                @if($detail->hasForm())
                    <x-match-form :detail="$detail" />
                @endif

                @if($detail->hasH2h())
                    <x-match-h2h :detail="$detail" :match="$match" />
                @endif

                {{-- Sostav ko'pincha bo'sh: ESPN uni kikoffga ~1 soat
                     qolganda beradi. hasLineups() haqiqiy o'yinchi borligini
                     tekshiradi, shunchaki massiv bo'shligini emas. --}}
                @if($detail->hasLineups())
                    <x-match-lineups :detail="$detail" />
                @endif

                {{-- Voqealar lentasi. Kelgusi o'yinda ESPN `keyEvents` ni
                     BO'SH qaytaradi (o'ynalmagan), ya'ni blok chiqmasligi
                     normal holat. Komponentning o'zi ham bo'sh lentada
                     hech narsa chizmaydi. --}}
                <x-match-events :detail="$detail" />

                {{-- "Qayerda ko'rish": saytdagi oqimlar + ESPN ning rasmiy
                     translyatsiya ro'yxati. --}}
                <x-match-broadcasts :detail="$detail" :match="$match" />
            @endif
        </div>

        {{-- Sidebar --}}
        <aside class="min-w-0 space-y-6">
            {{-- Ad: Sidebar --}}
            <x-ad slot="sidebar_ad" class="flex justify-center" />

            {{-- Match Details Card --}}
            <div class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5">
                <h3 class="font-bold text-sm uppercase tracking-wide text-slate-400 mb-4">
                    <i class="fa-solid fa-info-circle mr-1.5"></i> {{ __('Match Details') }}
                </h3>
                <dl class="space-y-3 text-sm">
                    @if($match->sport)
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Sport') }}</dt>
                        <dd class="text-white">{{ $match->sport->name }}</dd>
                    </div>
                    @endif
                    @if($match->displayLeague())
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('League') }}</dt>
                        <dd class="text-white">{{ $match->displayLeague() }}</dd>
                    </div>
                    @endif
                    @if($match->venue)
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Venue') }}</dt>
                        <dd class="text-white">{{ $match->venue }}</dd>
                    </div>
                    @endif
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Date') }}</dt>
                        <dd class="text-white"><x-local-time :at="$match->kickoff_at" variant="date" /></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Kickoff') }}</dt>
                        <dd class="text-white"><x-local-time :at="$match->kickoff_at" variant="time" /></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Status') }}</dt>
                        <dd><span class="px-2 py-0.5 text-xs font-semibold rounded {{ $badge['class'] }}">{{ $badge['label'] }}</span></dd>
                    </div>
                    @if($match->score_display)
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ __('Score') }}</dt>
                        <dd class="text-white font-bold text-red-400">{{ $match->score_display }}</dd>
                    </div>
                    @endif
                </dl>
            </div>

            {{-- Related Matches --}}
            @if($relatedMatches->count())
            <div class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5">
                <h3 class="font-bold text-sm uppercase tracking-wide text-slate-400 mb-4">
                    <i class="fa-solid fa-futbol mr-1.5"></i> {{ __('Related Matches') }}
                </h3>
                <div class="space-y-2">
                    @foreach($relatedMatches as $related)
                    <a href="{{ route('matches.show', ['locale' => app()->getLocale(), 'match' => $related->slug]) }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-slate-800 transition-colors">
                        @php $relBadge = $related->status_badge; @endphp
                        <span class="px-1.5 py-0.5 text-[9px] font-bold uppercase rounded {{ $relBadge['class'] }} flex-shrink-0">{{ $relBadge['label'] }}</span>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-medium truncate">{{ $related->displayHomeTeam() }} vs {{ $related->displayAwayTeam() }}</p>
                            <p class="text-[10px] text-slate-500"><x-local-time :at="$related->kickoff_at" variant="datetime-short" /></p>
                        </div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Back to Matches --}}
            <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
               class="flex items-center justify-center gap-2 w-full px-4 py-2.5 bg-red-600/10 border border-red-500/20 text-red-400 text-sm font-medium rounded-xl hover:bg-red-600 hover:text-white hover:border-red-600 transition-all">
                <i class="fa-solid fa-arrow-left text-xs"></i> {{ __('All Matches') }}
            </a>
        </aside>
    </div>
</div>

@endsection
