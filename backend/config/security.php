<?php

/*
|--------------------------------------------------------------------------
| Xavfsizlik sarlavhalari (CSP / HSTS)
|--------------------------------------------------------------------------
|
| YOQISH TARTIBI (shoshilmang, aks holda reklama va player sinadi):
|
|   1-qadam: .env ga CSP_ENABLED=true qo'ying. CSP_REPORT_ONLY sukut bo'yicha
|            true — ya'ni brauzer faqat Content-Security-Policy-Report-Only
|            sarlavhasini oladi va hech narsani bloklamaydi, faqat konsolga
|            ogohlantirish yozadi.
|   2-qadam: Saytni brauzerda aylanib chiqing — bosh sahifa, kanal/player
|            sahifasi, yangiliklar, admin panel (CKEditor/TinyMCE), va albatta
|            reklama slotlari bo'lgan sahifalar. DevTools -> Console da
|            "Report only" CSP buzilishlarini yig'ing.
|   3-qadam: Yetishmayotgan domenlarni quyidagi CSP_EXTRA_* env'lari orqali
|            yoki shu fayldagi massivlarga qo'shing.
|   4-qadam: `php artisan csp:report` da yangi manba chiqmay qolgach
|            CSP_REPORT_ONLY=false, so'ng CSP_STRICT=true qiling.
|            Shundan keyin siyosat majburiy bo'ladi va buzilgan resurslar
|            bloklanadi.
|
| Eslatma: reklama tarmoqlari (<x-ad>) admin kiritgan ixtiyoriy HTML/JS ni
| chiqaradi — ularning domenlarini oldindan bilib bo'lmaydi. Shuning uchun
| ommaviy sahifalar uchun script-src/frame-src da `https:` ochiq qoldirilgan.
| Admin panelda reklama yo'q, shuning uchun u yerda qattiqroq siyosat ishlaydi.
|
*/

/**
 * Vergul bilan ajratilgan env qiymatini massivga aylantiradi.
 * Masalan: CSP_EXTRA_SCRIPT_SRC="https://a.com, https://b.com"
 */
$cspExtra = static function (string $key): array {
    $raw = env($key, '');

    if (! is_string($raw) || trim($raw) === '') {
        return [];
    }

    return array_values(array_filter(array_map('trim', explode(',', $raw))));
};

return [

    /*
    |--------------------------------------------------------------------------
    | Bayroqlar
    |--------------------------------------------------------------------------
    */

    // CSP sarlavhasi umuman yuborilsinmi?
    'csp_enabled' => env('CSP_ENABLED', false),

    // true  -> Content-Security-Policy-Report-Only (bloklamaydi, faqat xabar beradi)
    // false -> Content-Security-Policy (majburiy, buzilgan resurs bloklanadi)
    'csp_report_only' => env('CSP_REPORT_ONLY', true),

    // Hisobotlar shu yerga keladi, ko'rish: `php artisan csp:report`
    'csp_report_uri' => env('CSP_REPORT_URI', '/api/csp-report'),

    /*
    | Quyidagi direktivalarda ochiq `https:` bor, ya'ni kuzatuv rejimi hech qanday
    | tashqi domenni XABAR QILMASDI. Qattiq rejim `https:` ni shulardan olib tashlaydi:
    | kuzatuvda doim, majburiy rejimda esa faqat CSP_STRICT=true bo'lsa — avval
    | yig'ilgan domenlar CSP_EXTRA_* ga yozilishi kerak, aks holda reklama to'siladi.
    */
    'csp_strict' => env('CSP_STRICT', false),
    'csp_strict_directives' => ['script-src', 'style-src', 'font-src', 'frame-src'],

    /*
    |--------------------------------------------------------------------------
    | HSTS — faqat HTTPS so'rovlarda yuboriladi
    |--------------------------------------------------------------------------
    | Diqqat: preload=true qilishdan oldin barcha subdomenlar HTTPS da
    | ishlashiga ishonch hosil qiling — preload ro'yxatidan chiqish qiyin.
    */

    'hsts' => [
        'enabled' => env('HSTS_ENABLED', true),
        'max_age' => (int) env('HSTS_MAX_AGE', 31536000), // 1 yil
        'include_subdomains' => env('HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => env('HSTS_PRELOAD', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ommaviy sahifalar uchun CSP
    |--------------------------------------------------------------------------
    | Bo'sh massiv [] — qiymatsiz direktiva (masalan upgrade-insecure-requests).
    | null yoki false — direktiva umuman yuborilmaydi.
    |
    | 'unsafe-eval' Alpine.js uchun shart (x-data/x-on ifodalarini eval qiladi),
    | 'unsafe-inline' esa reklama kodlari uchun kerak.
    */

    'csp' => [
        'default-src' => ["'self'"],

        /*
        | script-src — JONLI TEKSHIRILGAN (2026-12-23, barcha asosiy sahifalar)
        |
        | `data:` va `blob:` OLIB TASHLANDI. Sayt ulardan bitta ham skript
        | yuklamaydi (tekshirildi), `script-src data:` esa XSS ni chetlab
        | o'tishning ma'lum yo'li: hujumchi `data:text/javascript,...` ni
        | joylay olsa, siyosat uni to'smaydi. Ya'ni bu ikkisi hech narsa
        | bermasdan himoyani zaiflashtirib turardi.
        | `blob:` worker uchun kerak, lekin u alohida `worker-src` da.
        |
        | `https:` ATAYLAB QOLDIRILDI va bu CHEKLOV: u istalgan HTTPS
        | hostdan skript yuklashga ruxsat beradi, ya'ni script-src XSS dan
        | deyarli himoya qilmaydi. Sabab — reklama tizimi: `AdNetwork`
        | yozuvlari admin paneldan qo'shiladi va ixtiyoriy tashqi skript
        | olib keladi, ularning hostlarini oldindan sanab bo'lmaydi.
        |
        | HAQIQIY HIMOYA KERAK BO'LSA: `https:` va `'unsafe-inline'` ni
        | olib tashlab, nonce yoki hash ga o'tish kerak. Buning uchun
        | reklama hostlarini `CSP_EXTRA_SCRIPT_SRC` ga sanab chiqish lozim.
        | Saytning o'z skriptlari (hls.js ham) faqat 'self' dan yuklanadi.
        */
        'script-src' => array_merge([
            "'self'",
            // Reklama kodlari uchun. JSON-LD (4 ta) bunga kirmaydi — u
            // bajariladigan skript emas.
            "'unsafe-inline'",
            // Alpine.js x-data/x-on ifodalarini eval qiladi — shartsiz kerak.
            "'unsafe-eval'",
            'https:',
            'https://www.googletagmanager.com', // components/analytics
        ], $cspExtra('CSP_EXTRA_SCRIPT_SRC')),

        'style-src' => array_merge([
            "'self'",
            "'unsafe-inline'",
            'https:',
        ], $cspExtra('CSP_EXTRA_STYLE_SRC')),

        // Yangilik rasmlari tashqi hostlardan hotlink qilingan.
        'img-src' => array_merge([
            "'self'",
            'data:',
            'blob:',
            'https:',
        ], $cspExtra('CSP_EXTRA_IMG_SRC')),

        'font-src' => array_merge([
            "'self'",
            'data:',
            'https:',
        ], $cspExtra('CSP_EXTRA_FONT_SRC')),

        // HLS (hls.js) segmentlarni blob/MSE orqali o'ynatadi.
        'media-src' => array_merge([
            "'self'",
            'blob:',
            'data:',
            'https:',
        ], $cspExtra('CSP_EXTRA_MEDIA_SRC')),

        // XHR/fetch: stream-proxy, analytics beacon, reklama trackerlari.
        'connect-src' => array_merge([
            "'self'",
            'https:',
            'wss:',
            'blob:',
            'data:',
        ], $cspExtra('CSP_EXTRA_CONNECT_SRC')),

        // Reklama tarmoqlari odatda iframe ishlatadi.
        'frame-src' => array_merge([
            "'self'",
            'https:',
            'https://www.youtube.com', // o'yin sahifasidagi rasmiy efir
            'https://www.googletagmanager.com',
        ], $cspExtra('CSP_EXTRA_FRAME_SRC')),

        'worker-src' => ["'self'", 'blob:'],
        'manifest-src' => ["'self'"],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],

        // X-Frame-Options: SAMEORIGIN ning zamonaviy ekvivalenti.
        'frame-ancestors' => ["'self'"],

        // Aralash kontentni (http:// rasmlar) avtomatik https ga ko'taradi.
        'upgrade-insecure-requests' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel (/admin/*) uchun qattiqroq CSP
    |--------------------------------------------------------------------------
    | Bu yerda reklama yo'q, shuning uchun ochiq `https:` o'rniga faqat
    | kerakli CDN domenlari ruxsat etilgan. Muharrir (CKEditor/TinyMCE) CDN dan
    | yuklanadi, Alpine uchun yana 'unsafe-eval' kerak.
    */

    'csp_admin' => [
        'default-src' => ["'self'"],

        'script-src' => array_merge([
            "'self'",
            "'unsafe-inline'",
            "'unsafe-eval'",
            'blob:',
            'https://cdn.ckeditor.com',
            'https://cdnjs.cloudflare.com',
            'https://cdn.tiny.cloud',
        ], $cspExtra('CSP_ADMIN_EXTRA_SCRIPT_SRC')),

        'style-src' => array_merge([
            "'self'",
            "'unsafe-inline'",
            'https://cdn.ckeditor.com',
            'https://cdnjs.cloudflare.com',
            'https://cdn.tiny.cloud',
            'https://fonts.bunny.net',
            'https://fonts.googleapis.com',
        ], $cspExtra('CSP_ADMIN_EXTRA_STYLE_SRC')),

        // Admin yuklangan va tashqi yangilik rasmlarini oldindan ko'rish uchun.
        'img-src' => array_merge([
            "'self'",
            'data:',
            'blob:',
            'https:',
        ], $cspExtra('CSP_ADMIN_EXTRA_IMG_SRC')),

        'font-src' => array_merge([
            "'self'",
            'data:',
            'https://fonts.bunny.net',
            'https://fonts.gstatic.com',
            'https://cdnjs.cloudflare.com',
        ], $cspExtra('CSP_ADMIN_EXTRA_FONT_SRC')),

        // Admin ham stream oldindan ko'rishini ishlatadi.
        'media-src' => ["'self'", 'blob:', 'data:', 'https:'],

        'connect-src' => array_merge([
            "'self'",
            'blob:',
            'https://cdn.tiny.cloud',
        ], $cspExtra('CSP_ADMIN_EXTRA_CONNECT_SRC')),

        'worker-src' => ["'self'", 'blob:'],
        'frame-src' => ["'self'", 'blob:'],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
        'frame-ancestors' => ["'none'"],
        'upgrade-insecure-requests' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin sifatida hisoblanadigan yo'llar
    |--------------------------------------------------------------------------
    */

    'admin_paths' => [
        'admin',
        'admin/*',
    ],
];
