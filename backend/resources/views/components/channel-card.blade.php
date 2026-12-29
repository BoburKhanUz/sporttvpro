{{-- Kanal kartasi: @include('components.channel-card', ['channel' => $channel]) --}}
{{-- `is_online` Channel::watchable() dan keladi --}}
@php $online = $channel->is_online ?? true; @endphp
<a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $channel->slug]) }}"
   class="group block min-w-0 rounded-2xl overflow-hidden border border-white/[0.06] bg-slate-900/60 hover:border-red-500/40 transition-colors {{ $online ? '' : 'opacity-60' }}">
    <div class="relative aspect-video flex items-center justify-center bg-gradient-to-br from-[#1b2440] via-[#141a30] to-[#3a0f1c]">
        <span class="px-3 text-center text-base sm:text-lg font-extrabold text-white/80 line-clamp-2">{{ $channel->name }}</span>
        @if($channel->logo_url)
        {{-- Logo ochilmasa ostidagi nom ko'rinadi --}}
        <span class="absolute inset-0 flex items-center justify-center p-5 sm:p-7 bg-gradient-to-br from-[#1b2440] via-[#141a30] to-[#3a0f1c]">
            <img src="{{ $channel->logo_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.parentNode.remove()"
                 class="max-w-full max-h-full object-contain">
        </span>
        @endif

        <span class="absolute top-2 start-2 inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider text-white {{ $online ? 'bg-red-600' : 'bg-slate-700' }}">
            @if($online)<span class="w-1.5 h-1.5 bg-white rounded-full"></span>@endif
            {{ $online ? __('LIVE') : __('Offline') }}
        </span>
        <span class="absolute inset-0 hidden sm:flex items-center justify-center bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity" aria-hidden="true">
            <span class="w-12 h-12 rounded-full bg-red-600 flex items-center justify-center"><i class="fa-solid fa-play text-white ms-0.5"></i></span>
        </span>
    </div>
    <div class="p-3 sm:p-4">
        <h3 dir="auto" class="font-semibold text-white text-sm sm:text-[15px] truncate group-hover:text-red-400 transition-colors">{{ $channel->name }}</h3>
        <p class="mt-1 flex items-center gap-1.5 text-xs text-slate-400 min-w-0">
            <i class="fa-solid {{ $channel->sport?->icon ?? 'fa-medal' }} text-[10px] text-red-500/70" aria-hidden="true"></i>
            <span class="truncate">{{ collect([$channel->sport?->name, $channel->broadcast_language ? __($channel->broadcast_language) : null])->filter()->implode(' · ') }}</span>
        </p>
    </div>
</a>
