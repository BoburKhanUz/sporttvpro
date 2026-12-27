import Alpine from 'alpinejs';
import workerUrl from 'hls.js/dist/hls.worker.js?url';

/**
 * HLS pleyer — resources/views/components/player.blade.php.
 *
 * Komponent app.js bilan birga, `Alpine.start()` dan OLDIN ro'yxatdan o'tadi;
 * og'ir hls.js esa alohida chunk va faqat pleyer bor sahifada yuklanadi.
 */

const PLAYBACK_TIMEOUT = 10_000;
// Bitta uzilish kanalni o'chirmasin: oqim shuncha marta qayta ulanadi
const MAX_RECONNECTS = 3;
const VIEWERS_INTERVAL = 30_000;

// Server oxirgi 5 daqiqani sanaydi: daqiqada bitta signal to'rttasi
// yo'qolsa ham tomoshabinni saqlab qoladi. Tez-tez yuborish mumkin emas —
// limit IP bo'yicha, bitta NAT ortida yuzlab tomoshabin bo'lishi mumkin.
const BEAT_INTERVAL = 60_000;

let hlsLibrary = null;

function loadHls() {
    hlsLibrary ??= import('hls.js')
        .then((module) => module.default)
        .catch((error) => {
            hlsLibrary = null;   // "Qayta urinish" yana yuklab ko'ra olsin
            throw error;
        });

    return hlsLibrary;
}

let firstRequest = null;

/**
 * Sessiya cookie'sini (stv_sid) birinchi javob o'rnatadi. Qolganlari shuni
 * kutadi — aks holda bir vaqtda ketgan so'rovlarning har biri yangi sessiya
 * olib, bitta odam bir nechta bo'lib sanalardi.
 */
function send(url, body, { immediate = false } = {}) {
    const request = () => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body),
        keepalive: true,   // sahifa yopilganda brauzer so'rovni bekor qilmasin
    }).catch(() => {});

    if (immediate || !firstRequest) {
        const sent = request();
        firstRequest ??= sent;
        return;
    }

    firstRequest.then(request);
}

Alpine.data('hlsPlayer', (streams, channelId) => {
    // Alpine holatidan TASHQARIDA: u obyektni Proxy ga o'raydi, hls.js ning
    // ichki holati esa buni kutmaydi.
    let hls = null;
    let attempt = 0;
    let playTimer = null;
    let playbackTimeout = null;
    let viewerInterval = null;
    let lastBeat = 0;
    let watchStart = null;
    let started = false;
    let progressed = false;   // shu urinishda video haqiqatan yurdimi
    let reconnects = 0;
    let useFallback = false;
    let lastMediaRecovery = 0;

    return {
        streams,
        channelId,
        index: 0,
        loading: true,
        loadingMessage: '',
        switching: false,
        switchMessage: '',
        error: null,
        viewers: 0,
        retryCount: 0,

        init() {
            this.loadingMessage = this.$root.dataset.tLoading;
            this.trackEvent('page_view');
            this.play();

            if (this.channelId) {
                this.fetchViewers();
                viewerInterval = setInterval(() => this.fetchViewers(), VIEWERS_INTERVAL);
            }
        },

        destroy() {
            attempt++;
            this.stopStream();
            clearTimeout(playTimer);
            clearInterval(viewerInterval);
            this.reportWatchEnd();
        },

        stopStream() {
            clearTimeout(playbackTimeout);
            hls?.destroy();
            hls = null;
        },

        async play() {
            const current = ++attempt;
            const isCurrent = () => current === attempt;
            const video = this.$refs.video;
            const stream = this.streams[this.index];

            this.loading = true;
            this.error = null;
            this.stopStream();

            if (!stream) {
                this.fail(this.$root.dataset.tNoStreams);
                return;
            }

            this.loadingMessage = this.$root.dataset.tLoadingLabel.replace(':label', stream.label);
            progressed = false;

            const source = useFallback && stream.fallback ? stream.fallback : stream.url;

            const native = video.canPlayType('application/vnd.apple.mpegurl') !== '';
            let Hls = null;

            try {
                Hls = await loadHls();
            } catch (error) {
                console.warn('hls.js yuklanmadi:', error);

                if (isCurrent() && !native) {
                    this.trackEvent('stream_error', { error_type: 'player_load' });
                    this.fail(this.$root.dataset.tUnavailable);
                    return;
                }
            }

            // Kutish paytida boshqa oqim tanlangan yoki pleyer yopilgan
            if (!isCurrent()) return;

            const ready = () => {
                if (!isCurrent()) return;
                clearTimeout(playbackTimeout);
                this.loading = false;
                this.switching = false;
                // Brauzer ovozli avtoijroni bloklasa ovozsiz boshlaymiz,
                // qora ekran o'rniga
                video.play().catch((error) => {
                    if (error?.name !== 'NotAllowedError' || !isCurrent()) return;
                    video.muted = true;
                    video.play().catch(() => {});
                });
            };
            const failover = (type) => {
                if (isCurrent()) this.handleFailover(type);
            };

            if (Hls?.isSupported()) {
                hls = new Hls({
                    // ESM yig'mada worker ichkariga joylanmagan: yo'li
                    // berilmasa segmentlar asosiy oqimda ochiladi
                    workerPath: workerUrl,
                    enableWorker: true,
                    // Past kechikish buferni 1–2 soniyaga tushiradi va sekin
                    // internetda tez-tez qotadi; bizga silliq ijro muhimroq
                    lowLatencyMode: false,
                    maxBufferLength: 30,
                    maxMaxBufferLength: 60,
                    // Ko'rilgan qism xotirada qolmasin — uzoq tomoshada
                    // telefon brauzeri sekinlashadi
                    backBufferLength: 30,
                    // Kichik pleyerga 1080p yuklanmasin
                    capLevelToPlayerSize: true,
                    capLevelOnFPSDrop: true,
                    manifestLoadingTimeOut: 8000,
                    manifestLoadingMaxRetry: 2,
                    levelLoadingTimeOut: 8000,
                    fragLoadingTimeOut: 10000,
                });

                hls.on(Hls.Events.MANIFEST_PARSED, ready);
                hls.on(Hls.Events.ERROR, (event, data) => {
                    if (!data.fatal || !isCurrent()) return;

                    console.warn('HLS error:', data.type, data.details);

                    // Ketma-ket takrorlansa tiklash yordam bermayapti
                    if (data.type === Hls.ErrorTypes.MEDIA_ERROR && Date.now() - lastMediaRecovery > 5000) {
                        lastMediaRecovery = Date.now();
                        hls.recoverMediaError();
                    } else {
                        failover(data.type === Hls.ErrorTypes.NETWORK_ERROR ? 'network' : 'other');
                    }
                });

                hls.loadSource(source);
                hls.attachMedia(video);
            } else if (native) {
                // Safari
                video.addEventListener('loadedmetadata', ready, { once: true });
                video.addEventListener('error', () => failover('native_error'), { once: true });
                video.src = source;
            } else {
                this.fail(this.$root.dataset.tNotSupported);
                return;
            }

            playbackTimeout = setTimeout(() => {
                if (this.loading) failover('timeout');
            }, PLAYBACK_TIMEOUT);
        },

        fail(message) {
            this.error = message;
            this.loading = false;
            this.switching = false;
        },

        playSoon(delay) {
            clearTimeout(playTimer);
            playTimer = setTimeout(() => this.play(), delay);
        },

        handleFailover(errorType) {
            attempt++;   // shu urinishning kechikkan xatolari ikkinchi marta o'tkazmasin
            this.stopStream();

            // Yurib turgan oqim uzildi: ko'pincha internet bir lahza yo'qolgan
            // bo'ladi, shuning uchun avval o'sha oqimning o'ziga qaytamiz
            if ((progressed || reconnects > 0) && reconnects < MAX_RECONNECTS) {
                reconnects++;
                this.loading = true;
                this.playSoon(1000 * reconnects);
                return;
            }

            reconnects = 0;

            if (this.streams[this.index]?.fallback && !useFallback) {
                useFallback = true;
                this.playSoon(0);
                return;
            }

            useFallback = false;
            this.retryCount++;

            this.trackEvent('stream_error', { error_type: errorType });

            if (this.retryCount >= this.streams.length) {
                this.fail(this.$root.dataset.tUnavailable);
                return;
            }

            this.index = (this.index + 1) % this.streams.length;
            this.announceSwitch();
            // Xabar ko'rinib ulgursin
            this.playSoon(800);
        },

        switchStream(i) {
            if (i === this.index) return;

            this.retryCount = 0;
            reconnects = 0;
            useFallback = false;
            this.index = i;
            this.announceSwitch();
            this.playSoon(300);
        },

        announceSwitch() {
            this.switching = true;
            this.switchMessage = this.$root.dataset.tSwitching.replace(':label', this.streams[this.index].label);
            this.trackEvent('stream_switch');
        },

        retry() {
            this.retryCount = 0;
            reconnects = 0;
            useFallback = false;
            this.index = 0;
            this.play();
        },

        /**
         * `timeupdate` — taymer emas: u faqat video haqiqatan yurganda keladi,
         * yashirin tabda ham. Ya'ni pauza yoki qotgan oqim o'zi sanalmaydi.
         */
        onProgress() {
            if (this.$refs.video.paused) return;   // pauzada surish ham shu hodisani beradi

            const now = Date.now();

            // Manifest kelganda EMAS: segmenti yo'q oqimlar hisobni har safar
            // nolga tushirib, pleyer ular orasida cheksiz aylanardi
            this.retryCount = 0;
            reconnects = 0;
            progressed = true;

            if (!started) {
                started = true;
                this.trackEvent('stream_play');
            }

            watchStart ??= now;

            if (this.channelId && now - lastBeat >= BEAT_INTERVAL) {
                lastBeat = now;
                send('/api/analytics/beat', { channel_id: this.channelId });
            }
        },

        reportWatchEnd() {
            if (watchStart === null) return;

            const duration = Math.floor((Date.now() - watchStart) / 1000);
            // Ikki marta yuborilmasin; bfcache'dan qaytilsa onProgress yangisini boshlaydi
            watchStart = null;

            if (this.channelId && duration > 3) {
                this.trackEvent('stream_end', { watch_duration: duration }, { immediate: true });
            }
        },

        trackEvent(type, extra = {}, options = {}) {
            send('/api/analytics/track', {
                event_type: type,
                channel_id: this.channelId,
                stream_id: this.streams[this.index]?.id || null,
                stream_index: this.index,
                ...extra,
            }, options);
        },

        fetchViewers() {
            fetch(`/api/analytics/viewers?channel_id=${this.channelId}`)
                .then((r) => r.json())
                .then((data) => { this.viewers = data.viewers || 0; })
                .catch(() => {});
        },
    };
});
