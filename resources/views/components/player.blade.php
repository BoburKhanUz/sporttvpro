{{-- HLS Player Component — Production Grade --}}
{{-- Usage: @include('components.player', ['streams' => $streams, 'poster' => $channel->logo_url, 'channelId' => $channel->id]) --}}
<div x-data="hlsPlayer({{ json_encode($streams ?? []) }}, {{ $channelId ?? 'null' }})"
     class="rounded-2xl overflow-hidden bg-black shadow-2xl shadow-black/50 relative group"
     x-on:beforeunload.window="reportWatchEnd()"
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

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
<script>
function hlsPlayer(streams, channelId) {
    return {
        streams: streams,
        channelId: channelId,
        index: 0,
        hls: null,
        loading: true,
        loadingMessage: '',
        switching: false,
        switchMessage: '',
        error: null,
        viewers: 0,
        retryCount: 0,
        maxRetries: streams.length,
        playbackTimeout: null,
        watchStart: null,
        viewerInterval: null,

        init() {
            this.loadingMessage = this.$root.dataset.tLoading;
            this.play();
            this.trackEvent('stream_play');
            this.watchStart = Date.now();

            // Periodically fetch viewer count
            if (this.channelId) {
                this.fetchViewers();
                this.viewerInterval = setInterval(() => this.fetchViewers(), 30000);
            }
        },

        destroy() {
            if (this.hls) { this.hls.destroy(); this.hls = null; }
            if (this.playbackTimeout) clearTimeout(this.playbackTimeout);
            if (this.viewerInterval) clearInterval(this.viewerInterval);
            this.reportWatchEnd();
        },

        play() {
            this.loading = true;
            this.error = null;
            const video = this.$refs.video;
            const stream = this.streams[this.index];

            if (!stream) {
                this.error = this.$root.dataset.tNoStreams;
                this.loading = false;
                return;
            }

            this.loadingMessage = this.$root.dataset.tLoadingLabel.replace(':label', stream.label);

            // Destroy previous instance
            if (this.hls) { this.hls.destroy(); this.hls = null; }
            if (this.playbackTimeout) clearTimeout(this.playbackTimeout);

            if (window.Hls && Hls.isSupported()) {
                this.hls = new Hls({
                    enableWorker: true,
                    lowLatencyMode: true,
                    maxBufferLength: 30,
                    maxMaxBufferLength: 60,
                    manifestLoadingTimeOut: 8000,
                    manifestLoadingMaxRetry: 2,
                    levelLoadingTimeOut: 8000,
                    fragLoadingTimeOut: 10000,
                });

                this.hls.loadSource(stream.url);
                this.hls.attachMedia(video);

                // Playback timeout — if no manifest parsed in 10s, switch
                this.playbackTimeout = setTimeout(() => {
                    if (this.loading) {
                        console.warn('Playback timeout — switching stream');
                        this.handleFailover('timeout');
                    }
                }, 10000);

                this.hls.on(Hls.Events.MANIFEST_PARSED, () => {
                    this.loading = false;
                    this.switching = false;
                    this.retryCount = 0;
                    clearTimeout(this.playbackTimeout);
                    video.play().catch(() => {});
                });

                this.hls.on(Hls.Events.ERROR, (event, data) => {
                    if (data.fatal) {
                        switch (data.type) {
                            case Hls.ErrorTypes.NETWORK_ERROR:
                                console.warn('HLS network error:', data.details);
                                this.handleFailover('network');
                                break;
                            case Hls.ErrorTypes.MEDIA_ERROR:
                                console.warn('HLS media error — attempting recovery');
                                this.hls.recoverMediaError();
                                break;
                            default:
                                console.warn('HLS error:', data.details);
                                this.handleFailover('other');
                                break;
                        }
                    }
                });
            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                // Native HLS (Safari)
                video.src = stream.url;
                this.playbackTimeout = setTimeout(() => {
                    if (this.loading) this.handleFailover('timeout');
                }, 10000);

                video.addEventListener('loadedmetadata', () => {
                    this.loading = false;
                    this.switching = false;
                    clearTimeout(this.playbackTimeout);
                    video.play().catch(() => {});
                }, { once: true });

                video.addEventListener('error', () => {
                    this.handleFailover('native_error');
                }, { once: true });
            } else {
                this.error = this.$root.dataset.tNotSupported;
                this.loading = false;
            }
        },

        handleFailover(errorType) {
            this.retryCount++;
            clearTimeout(this.playbackTimeout);

            this.trackEvent('stream_error', {
                error_type: errorType,
                stream_index: this.index,
            });

            if (this.retryCount >= this.maxRetries) {
                this.error = this.$root.dataset.tUnavailable;
                this.loading = false;
                this.switching = false;
                return;
            }

            // Switch to next stream
            const nextIndex = (this.index + 1) % this.streams.length;
            const nextStream = this.streams[nextIndex];

            this.switching = true;
            this.switchMessage = this.$root.dataset.tSwitching.replace(':label', nextStream.label);

            this.trackEvent('stream_switch', {
                from_index: this.index,
                to_index: nextIndex,
            });

            this.index = nextIndex;

            // Small delay so user sees the message
            setTimeout(() => this.play(), 800);
        },

        switchStream(i) {
            if (i === this.index) return;
            this.retryCount = 0;
            this.switching = true;
            this.switchMessage = this.$root.dataset.tSwitching.replace(':label', this.streams[i].label);
            this.index = i;

            this.trackEvent('stream_switch', { to_index: i });

            setTimeout(() => this.play(), 300);
        },

        retry() {
            this.retryCount = 0;
            this.index = 0;
            this.error = null;
            this.play();
        },

        reportWatchEnd() {
            if (this.watchStart && this.channelId) {
                const duration = Math.floor((Date.now() - this.watchStart) / 1000);
                if (duration > 3) {
                    this.trackEvent('stream_end', { watch_duration: duration });
                }
            }
        },

        trackEvent(type, extra = {}) {
            const body = {
                event_type: type,
                channel_id: this.channelId,
                stream_id: this.streams[this.index]?.id || null,
                stream_index: this.index,
                ...extra,
            };

            fetch('/api/analytics/track', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content,
                },
                body: JSON.stringify(body),
            }).catch(() => {}); // fire & forget
        },

        fetchViewers() {
            if (!this.channelId) return;
            fetch(`/api/analytics/viewers?channel_id=${this.channelId}`)
                .then(r => r.json())
                .then(data => { this.viewers = data.viewers || 0; })
                .catch(() => {});
        },
    };
}
</script>
@endpush
