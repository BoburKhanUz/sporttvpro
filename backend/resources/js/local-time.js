/**
 * O'yin vaqtlarini tashrifchining O'Z vaqt mintaqasiga o'giradi.
 *
 * ──────────────────── NEGA BRAUZERDA ────────────────────
 * `kickoff_at` bazada UTC'da saqlanadi va sahifaga UTC'da chiqadi. Sahifalar
 * kesh'lanadi, shuning uchun serverda o'girib bo'lmaydi — HTML har bir
 * mintaqa uchun boshqacha bo'lib, keshni mintaqa bo'yicha bo'lishga to'g'ri
 * kelardi. Bu yerda HTML hamma uchun bir xil, o'girish esa shu skriptda.
 *
 * ──────────── TIL ≠ VAQT MINTAQASI ────────────
 * Mintaqa SAHIFA TILIDAN olinmaydi. Rus tilida o'qiydigan toshkentlik
 * `ru` locale'da, lekin UTC+5 da; `es` — Ispaniya (+1) yoki Meksika (−6);
 * `ar` — Marokash (+1) yoki Saudiya (+3). `Intl` esa operatsion tizimdagi
 * HAQIQIY mintaqani qaytaradi va u til sozlamasiga bog'liq emas.
 *
 * Til faqat FORMATGA ta'sir qiladi (oy nomi: "Dec" / "дек" / "дек").
 */

/** `data-local-time` qiymati → Intl.DateTimeFormat sozlamalari. */
const VARIANTS = {
    'time': { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' },
    'date': { month: 'short', day: 'numeric', year: 'numeric' },
    'date-short': { month: 'short', day: 'numeric' },
    'date-numeric': { month: '2-digit', day: '2-digit' },
    'datetime-short': {
        month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    },
};

// Chrome'da o'zbekcha oy nomlari YO'Q: `Intl` xato bermaydi, "2026 M12 27"
// chiqaradi. Shuning uchun oy nomini o'zimiz qo'yamiz.
const UZ_MONTHS = ['yan', 'fev', 'mar', 'apr', 'may', 'iyn', 'iyl', 'avg', 'sen', 'okt', 'noy', 'dek'];

function formatUzbek(date, options) {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-u-nu-latn', { ...options, month: 'numeric' })
            .formatToParts(date).map(({ type, value }) => [type, value]),
    );
    const day = [parts.day, UZ_MONTHS[parts.month - 1], parts.year].filter(Boolean).join(' ');

    return parts.hour ? `${day}, ${parts.hour}:${parts.minute}` : day;
}

function convert(el) {
    // Ikki marta o'girilmasin (Alpine qismni qayta chizishi mumkin).
    if (el.dataset.localTimeDone === '1') return;

    const iso = el.getAttribute('datetime');
    if (!iso) return;

    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return;   // buzuq sana — UTC matni qolsin

    const options = VARIANTS[el.dataset.localTime] || VARIANTS.time;

    // RAQAMLAR LOTIN ALIFBOSIDA (`-u-nu-latn`).
    // Sababi: hisoblar, jadval o'rinlari va ochkolar server tomonda lotin
    // raqamlari bilan chiqadi. `ar` locale sukut bo'yicha arab-hind
    // raqamlarini beradi (٠٠:٣٠) va faqat soat boshqacha ko'rinib,
    // `tabular-nums` tekislashi ham buzilardi.
    const locale = (document.documentElement.lang || 'en') + '-u-nu-latn';

    let formatted;
    try {
        formatted = locale.startsWith('uz') && options.month === 'short'
            ? formatUzbek(date, options)
            : new Intl.DateTimeFormat(locale, options).format(date);
    } catch {
        // Noma'lum locale — zaxira sifatida `en`.
        formatted = new Intl.DateTimeFormat('en-u-nu-latn', options).format(date);
    }

    el.textContent = formatted;
    el.dataset.localTimeDone = '1';

    // Tashrifchi qaysi mintaqa ishlatilganini tekshira olsin — "vaqt
    // noto'g'ri" degan shubha paydo bo'lganda birinchi savol shu bo'ladi.
    try {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (zone) el.title = zone;
    } catch { /* muhim emas */ }
}

export function initLocalTimes(root = document) {
    root.querySelectorAll('time[data-local-time]').forEach(convert);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initLocalTimes());
} else {
    initLocalTimes();
}
