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
|   4-qadam: Konsol toza bo'lganidan keyingina CSP_REPORT_ONLY=false qiling.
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

    // Ixtiyoriy: buzilish hisobotlari yuboriladigan URL (report-uri direktivasi).
    'csp_report_uri' => env('CSP_REPORT_URI'),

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
    | 'unsafe-inline' esa inline <script> bloklari (player, JSON-LD) va
    | reklama kodlari uchun kerak.
    */

    'csp' => [
        'default-src' => ["'self'"],

        // https: — reklama tarmoqlari va tashqi player skriptlari uchun.
        'script-src' => array_merge([
            "'self'",
            "'unsafe-inline'",
            "'unsafe-eval'",
            'https:',
            'data:',
            'blob:',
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
            'https://cdn.jsdelivr.net',
            'https://cdnjs.cloudflare.com',
            'https://cdn.tiny.cloud',
        ], $cspExtra('CSP_ADMIN_EXTRA_SCRIPT_SRC')),

        'style-src' => array_merge([
            "'self'",
            "'unsafe-inline'",
            'https://cdn.ckeditor.com',
            'https://cdn.jsdelivr.net',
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
            'https://cdn.jsdelivr.net',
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
