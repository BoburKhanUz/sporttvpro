import Alpine from 'alpinejs';

/**
 * Jonli skorbord — `/api/live/scores` dan davriy o'qiydi.
 *
 * ──────────────────── NEGA POLLING, SSE EMAS ────────────────────
 * SSE har bir tomoshabin uchun OCHIQ ulanish talab qiladi, php-fpm da esa
 * har ulanish bitta worker'ni band qiladi — 500 tomoshabin = 500 worker,
 * ya'ni sayt o'ladi. SSE uchun Redis pub/sub va alohida uzun-yashovchi
 * jarayon (Swoole/Octane) kerak. Polling esa keshdan o'qiydi va javobni
 * CDN ham keshlay oladi.
 *
 * ──────────────────── ARZONLASHTIRUVCHI UCHTA QOIDA ────────────────────
 * 1. Sahifa ko'rinmasa so'ramaydi (`document.hidden`). Ochiq qolgan
 *    o'nlab tablar kechasi bilan bekorga so'rov yuborib turmasin.
 * 2. Ketma-ket xatolarda interval USHAYADI (60s → 120s → 240s, maks 5
 *    daqiqa). Server yiqilsa, uni so'rovlar bilan ko'mib tashlamaymiz.
 * 3. Jonli o'yin YO'Q bo'lsa interval 2 barobar uzayadi — kutish
 *    rejimida tez-tez so'rashning ma'nosi yo'q.
 */

const BASE_INTERVAL = 30_000;   // kesh TTL bilan bir xil (LiveScoreboard::TTL)
const MAX_INTERVAL = 300_000;   // 5 daqiqa — xatolar ketma-ket kelganda

Alpine.data('liveScoreboard', (initial = null, hide = null) => ({
    live: initial?.live ?? [],
    upcoming: initial?.upcoming ?? [],
    loading: false,
    // Birinchi yangilanishgacha qatorlarni server chizgani turadi: ularni darhol
    // almashtirsak, sahifaning asosiy matni qaytadan chiziladi va LCP kechikadi.
    fresh: false,
    failures: 0,
    timer: null,

    /** Jonlilar avval, keyin yaqinlashayotganlar. */
    get rows() {
        return [...this.live, ...this.upcoming.filter((m) => m.id !== hide)];
    },

    start() {
        this.schedule();

        // Tabga qaytilganda DARHOL yangilaymiz: foydalanuvchi eskirgan
        // hisobni ko'rib turmasin.
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) this.fetchNow();
        });
    },

    schedule() {
        clearTimeout(this.timer);

        let delay = BASE_INTERVAL;

        // Jonli o'yin yo'q — kutish rejimi, tez-tez so'rashning ma'nosi yo'q.
        if (this.live.length === 0) delay *= 2;

        // Ketma-ket xatolar — eksponensial ortish.
        if (this.failures > 0) {
            delay = Math.min(delay * 2 ** this.failures, MAX_INTERVAL);
        }

        this.timer = setTimeout(() => this.fetchNow(), delay);
    },

    async fetchNow() {
        // Ko'rinmayotgan sahifa so'rov yubormaydi — keyingi urinishni
        // rejalashtirib qo'yamiz, `visibilitychange` ham ushlab oladi.
        if (document.hidden) {
            this.schedule();
            return;
        }

        this.loading = true;

        try {
            const res = await fetch('/api/live/scores', {
                headers: { 'Accept': 'application/json' },
            });

            if (!res.ok) throw new Error('HTTP ' + res.status);

            const data = await res.json();

            this.live = data.live ?? [];
            this.upcoming = data.upcoming ?? [];
            this.fresh = true;
            this.failures = 0;
        } catch {
            // ESKI MA'LUMOT SAQLANADI. Xato bo'lganda ro'yxatni
            // tozalamaymiz — tomoshabin uchun biroz eskirgan hisob bo'sh
            // ekrandan afzal.
            this.failures++;
        } finally {
            this.loading = false;
            this.schedule();
        }
    },

    /** O'yin sahifasiga havola — joriy locale bilan. */
    matchUrl(slug) {
        const locale = document.documentElement.lang || 'en';
        return `/${locale}/match/${slug}`;
    },

    /**
     * Boshlanish vaqti tashrifchining O'Z mintaqasida.
     *
     * TIL ≠ MINTAQA: mintaqa operatsion tizimdan (`Intl`), til esa
     * `<html lang>` dan olinadi. Raqamlar lotincha (`-u-nu-latn`) —
     * sababi resources/js/local-time.js da yozilgan.
     */
    localTime(iso) {
        if (!iso) return '';

        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) return '';

        const locale = (document.documentElement.lang || 'en') + '-u-nu-latn';

        try {
            return new Intl.DateTimeFormat(locale, {
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
            }).format(date);
        } catch {
            return new Intl.DateTimeFormat('en-u-nu-latn', {
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
            }).format(date);
        }
    },
}));
