/**
 * Haqiqiy tashrifchilardagi tezlik (LCP, INP, CLS …).
 *
 * INP ni laboratoriyada o'lchab bo'lmaydi: u odam haqiqatan bosganda paydo
 * bo'ladi. Cookie va shaxsiy ma'lumot yuborilmaydi, natija:
 * `php artisan vitals:report`.
 */
const root = document.documentElement;
const page = root.dataset.page;

if (page && Math.random() < Number(root.dataset.vitals || 0)) {
    import('web-vitals').then(({ onCLS, onFCP, onINP, onLCP, onTTFB }) => {
        const metrics = {};
        const keep = ({ name, value }) => { metrics[name] = Math.round(value * 1000) / 1000; };

        // Har o'zgarishda yangilab boramiz: sahifadan chiqilayotganda yakuniy
        // hisobni kutishga vaqt yo'q.
        [onCLS, onFCP, onINP, onLCP, onTTFB].forEach((on) => on(keep, { reportAllChanges: true }));

        let sent = false;
        // Kechiktirmasdan, shu zahoti: havola bosilganda setTimeout bajarilmay qoladi
        addEventListener('visibilitychange', () => {
            if (sent || document.visibilityState !== 'hidden' || !Object.keys(metrics).length) return;
            sent = true;
            navigator.sendBeacon('/api/vitals', new Blob([JSON.stringify({
                page,
                device: window.matchMedia('(max-width: 767px)').matches ? 'mobile' : 'desktop',
                metrics,
            })], { type: 'application/json' }));
        });
    }).catch(() => {});
}
