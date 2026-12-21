{{-- Premium Channel Card --}}
{{-- Usage: @include('components.channel-card', ['channel' => $channel]) --}}
<a href="{{ route('channel.show', ['locale' => app()->getLocale(), 'channel' => $channel->slug]) }}"
   class="group relative block rounded-2xl overflow-hidden card-hover">

    {{-- Card background with gradient border effect --}}
    <div class="absolute inset-0 rounded-2xl bg-gradient-to-br from-slate-800/60 to-slate-900/80 border border-white/[0.06] group-hover:border-red-500/30 transition-all duration-500"></div>
    <div class="absolute inset-0 rounded-2xl opacity-0 group-hover:opacity-100 transition-opacity duration-500 bg-gradient-to-br from-red-500/[0.03] to-transparent"></div>

    <div class="relative p-4 sm:p-5">
        <div class="flex items-center gap-4">
            {{-- Logo --}}
            <div class="relative flex-shrink-0">
                <div class="w-14 h-14 rounded-xl bg-slate-800/80 border border-white/[0.06] flex items-center justify-center overflow-hidden group-hover:border-red-500/20 transition-colors duration-300">
                    @if($channel->logo_path)
                        <img src="{{ $channel->logo_url }}" alt="{{ $channel->name }}" class="w-full h-full object-cover" loading="lazy">
                    @else
                        <span class="text-2xl font-bold text-slate-600">{{ strtoupper(substr($channel->name, 0, 2)) }}</span>
                    @endif
                </div>
                {{-- Live dot --}}
                <div class="absolute -top-1 -right-1 w-3.5 h-3.5 bg-red-500 rounded-full border-2 border-[#060918] animate-pulse"></div>
            </div>

            {{-- Info --}}
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-white group-hover:text-red-400 transition-colors duration-200 truncate text-[15px]">
                    {{ $channel->name }}
                </h3>
                <div class="flex items-center gap-2 mt-1.5">
                    @if($channel->sport)
                    <span class="inline-flex items-center gap-1 text-xs text-slate-500">
                        <i class="fa-solid {{ $channel->sport->icon ?? 'fa-medal' }} text-[10px] text-red-500/60"></i>
                        {{ $channel->sport->name }}
                    </span>
                    @endif
                </div>
            </div>

            {{-- Right: Live badge + stream count --}}
            <div class="flex-shrink-0 flex flex-col items-end gap-1.5">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-red-500/10 text-red-400 text-[11px] font-bold rounded-lg tracking-wider uppercase">
                    <span class="w-1.5 h-1.5 bg-red-500 rounded-full live-pulse"></span>
                    LIVE
                </span>
            </div>
        </div>
    </div>
</a>
