@props(['at', 'variant' => 'time'])

{{--
    O'yin vaqtini TASHRIFCHINING O'Z vaqt mintaqasida ko'rsatadi.

    ──────────────────── NEGA KERAK ────────────────────
    `kickoff_at` bazada UTC'da saqlanadi (config/app.php → 'UTC') va ilgari
    ekranga SHUNDAYLIGICHA chiqardi. 16 ta ko'rsatish joyidan faqat 2 tasida
    "UTC" yozuvi bor edi, qolganida shunchaki "00:30" deb turardi.

    Natijada vaqt BIRORTA HAM tashrifchi uchun to'g'ri emasdi: 00:30 UTC
    Toshkentda 05:30, Moskvada 03:30, Madridda 02:30. O'zbekistonlik
    foydalanuvchi "00:30 da boshlanadi" deb o'qib, o'yinni 5 soatga
    o'tkazib yuborardi.

    ──────────── NEGA TILDAN EMAS, BRAUZERDAN SO'RAYMIZ ────────────
    TIL ≠ VAQT MINTAQASI. Rus tilida o'qiydigan toshkentlik `ru` locale'da,
    lekin UTC+5 da — tilga qarab Moskva vaqtini qo'ysak 2 soat xato
    bo'lardi. Xuddi shunday: `es` — Ispaniya (+1) yoki Meksika (−6);
    `ar` — Marokash (+1) yoki Saudiya (+3).
    Brauzer esa operatsion tizimdan HAQIQIY mintaqani biladi
    (`Intl.DateTimeFormat().resolvedOptions().timeZone`) va bu til
    sozlamasiga umuman bog'liq emas.

    ──────────── NEGA SERVERDA EMAS, BRAUZERDA ────────────
    Sahifalar kesh'lanadi (bosh sahifa 2–300s). Serverda o'girsak, HTML har
    bir mintaqa uchun boshqacha bo'lardi va keshni mintaqa bo'yicha
    bo'lishga to'g'ri kelardi. Shu yondashuvda HTML HAMMA uchun bir xil —
    o'girish brauzerda bo'ladi, kesh buzilmaydi.

    ──────────── JS O'CHIQ BO'LSA ────────────
    Matn UTC'da qoladi, lekin "UTC" YOZUVI BILAN — ya'ni noto'g'ri emas,
    shunchaki tashrifchining o'z vaqtiga o'girilmagan. Belgisiz raqam
    ko'rsatishdan ko'ra shu afzal.
--}}

@php
    // Server tomondagi zaxira matn — UTC'da. `data-variant` ni JS o'qiydi.
    $fallback = match ($variant) {
        'date' => $at->format('M j, Y'),
        'date-short' => $at->format('M j'),
        'date-numeric' => $at->format('d.m'),
        'datetime-short' => $at->format('M j, H:i').' UTC',
        default => $at->format('H:i').' UTC',
    };
@endphp

<time
    datetime="{{ $at->toIso8601String() }}"
    data-local-time="{{ $variant }}"
    {{ $attributes }}
>{{ $fallback }}</time>
