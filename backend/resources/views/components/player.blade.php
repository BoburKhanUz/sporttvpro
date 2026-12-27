{{-- HLS Player Component — Production Grade --}}
{{-- Mantiq: resources/js/player.js --}}
{{-- Usage: @include('components.player', ['streams' => $streams, 'poster' => $channel->logo_url, 'channelId' => $channel->id]) --}}
<div x-data="hlsPlayer({{ json_encode($streams ?? []) }}, {{ $channelId ?? 'null' }})"
     class="rounded-2xl overflow-hidden bg-black shadow-2xl shadow-black/50 relative group"
     x-on:pagehide.window="reportWatchEnd()"
     data-t-streams="{{ __('Streams') }}"
     data-t-watching="{{ __('watching') }}"
     data-t-loading="{{ __('Loading stream...') }}"
     data-t-loading-label="{{ __('Loading: :label...') }}"
     data-t-switching="{{ __('Switching to :label...') }}"
     data-t-no-streams="{{ __('No streams available') }}"
     data-t-unavailable="{{ __('Streams currently unavailable') }}"
     data-t-not-supported="{{ __('HLS is not supported in this browser.') }}"
     data-t-retry="{{ __('Retry All Streams') }}"
     data-t-try-next="{{ __('Try Next') }}"
     data-t-offline="{{ __('All streams have been tried. The broadcast may be temporarily offline.') }}">

    {{-- Video element --}}
    <video x-ref="video"
           x-on:timeupdate="onProgress()"
           controls
           autoplay
           playsinline
           @if(!empty($poster)) poster="{{ $poster }}" @endif
           class="w-full aspect-video bg-black">
    </video>

    {{-- Stream selector overlay --}}
    <div class="absolute top-4 right-4 opacity-0 group-hover:opacity-100 transition-opacity z-20"
         x-show="streams.length > 1">
        <div class="bg-black/70 backdrop-blur-md rounded-xl p-2 space-y-1 border border-slate-700/50">
            <p class="text-[10px] text-slate-500 uppercase tracking-wider px-2 pb-1 border-b border-slate-700/50 font-semibold">
                <i class="fa-solid fa-tower-broadcast mr-1"></i> {{ __('Streams') }}
            </p>
            <template x-for="(stream, i) in streams" :key="i">
                <button x-on:click="switchStream(i)"
                        :class="index === i
                            ? 'bg-red-600 text-white shadow-lg shadow-red-600/30'
                            : 'bg-transparent text-slate-300 hover:bg-white/10'"
                        class="flex items-center gap-2 w-full px-3 py-1.5 rounded-lg text-xs font-medium transition-all">
                    <span class="w-1.5 h-1.5 rounded-full flex-shrink-0"
                          :class="index === i ? 'bg-white' : 'bg-slate-500'"></span>
                    <span x-text="stream.label + (stream.quality ? ' · ' + stream.quality : '')"></span>
                </button>
            </template>
        </div>
    </div>

    {{-- Viewer count (if available) --}}
    <div class="absolute top-4 left-4 opacity-0 group-hover:opacity-100 transition-opacity z-20"
         x-show="viewers > 0">
        <div class="flex items-center gap-1.5 px-3 py-1.5 bg-black/70 backdrop-blur-md rounded-lg text-xs text-slate-300 border border-slate-700/50">
            <i class="fa-solid fa-eye text-red-400"></i>
            <span x-text="viewers"></span> {{ __('watching') }}
        </div>
    </div>

    {{-- Loading indicator --}}
    <div x-show="loading"
         class="absolute inset-0 flex items-center justify-center bg-black/60 z-30">
        <div class="text-center">
            <div class="w-14 h-14 border-4 border-red-500 border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
            <p class="text-sm text-slate-400" x-text="loadingMessage"></p>
        </div>
    </div>

    {{-- Stream switching notification --}}
    <div x-show="switching" x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="absolute top-16 left-1/2 -translate-x-1/2 z-30">
        <div class="flex items-center gap-2 px-4 py-2 bg-amber-500/90 backdrop-blur-sm text-black text-sm font-semibold rounded-xl shadow-lg">
            <div class="w-4 h-4 border-2 border-black border-t-transparent rounded-full animate-spin"></div>
            <span x-text="switchMessage"></span>
        </div>
    </div>

    {{-- Error state --}}
    <div x-show="error"
         class="absolute inset-0 flex items-center justify-center bg-black/90 z-30">
        <div class="text-center max-w-md px-6">
            <div class="w-16 h-16 bg-red-500/10 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i class="fa-solid fa-triangle-exclamation text-2xl text-red-400"></i>
            </div>
            <p class="text-lg font-semibold text-white mb-2" x-text="error"></p>
            <p class="text-sm text-slate-400 mb-5" x-text="$root.dataset.tOffline"></p>
            <div class="flex items-center justify-center gap-3">
                <button x-on:click="retry()"
                        class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-sm font-medium transition-colors">
                    <i class="fa-solid fa-rotate-right mr-1"></i> {{ __('Retry All Streams') }}
                </button>
                <button x-on:click="switchStream((index + 1) % streams.length)" x-show="streams.length > 1"
                        class="px-5 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-xl text-sm font-medium transition-colors border border-slate-700">
                    <i class="fa-solid fa-forward mr-1"></i> {{ __('Try Next') }}
                </button>
            </div>
        </div>
    </div>
</div>
