@if($watchGuide->isNotEmpty())
<section data-widget="where-to-watch" class="p-5 bg-slate-900/60 border border-slate-800 rounded-2xl">
    <h2 class="text-lg font-bold text-white">{{ __('Where to watch') }}</h2>
    <p class="mt-1 mb-4 text-sm text-slate-400">{{ __('Broadcasters in Uzbekistan. Check the schedule on their website.') }}</p>
    <div class="grid sm:grid-cols-2 gap-3">
        @foreach($watchGuide as $provider)
        <a href="{{ $provider['url'] }}" target="_blank" rel="noopener nofollow"
           class="group flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-800/50 border border-slate-700/50 hover:border-red-500/40 transition-colors">
            <i class="fa-solid fa-tv text-red-400" aria-hidden="true"></i>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-white truncate" dir="auto">{{ $provider['name'] }}</span>
                @if($provider['paid'])
                <span class="block text-xs text-slate-400">{{ __('Subscription') }}</span>
                @endif
            </span>
            <i class="fa-solid fa-arrow-up-right-from-square text-xs text-slate-500 group-hover:text-red-400" aria-hidden="true"></i>
        </a>
        @endforeach
    </div>
</section>
@endif

@if($openChannels->isNotEmpty())
<section data-widget="open-channels">
    <h2 class="text-lg font-bold text-white">{{ __('Free channels: :sport', ['sport' => $match->sport?->name]) }}</h2>
    <p class="mt-1 mb-4 text-sm text-slate-400">{{ __('On air now on our site. They may be showing a different match.') }}</p>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @foreach($openChannels as $channel)
        @include('components.channel-card', ['channel' => $channel])
        @endforeach
    </div>
</section>
@endif
