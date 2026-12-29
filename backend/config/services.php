<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    /*
    | Anthropic (Claude) — yangilik tarjimasi uchun.
    |
    | NEGA AYNAN SHU YERDA: AppServiceProvider ilgari kalitni to'g'ridan-to'g'ri
    | `env('ANTHROPIC_API_KEY')` bilan o'qirdi. `php artisan config:cache`
    | ishlatilgan PRODUCTION'da config fayllaridan TASHQARIDAGI `env()`
    | chaqiruvi DOIM null qaytaradi — natijada kalit bo'sh ketib, har bir
    | tarjima 401 bilan yiqilardi. Kalit config orqali o'qilsa, u kesh ichiga
    | tushadi va bu xato yo'qoladi.
    */
    // Tarjima: TRANSLATION_DRIVER=openrouter
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tashrif hisoboti va qidiruv tizimlari kabineti
    |--------------------------------------------------------------------------
    | Bo'sh bo'lsa sahifaga HECH NARSA qo'shilmaydi. Qayerdan olish:
    | docs/SPORTTV_PRO_AUDIT.md. GTM ishlatilsa GA4 ni GTM ichida sozlang,
    | ikkalasini birga yozsangiz har bir tashrif ikki marta sanaladi.
    */
    'analytics' => [
        'ga4_id' => env('GA4_MEASUREMENT_ID'),
        'gtm_id' => env('GTM_CONTAINER_ID'),
        // Haqiqiy tezlikni o'lchaydigan tashrif ulushi: 1 — hammasi, 0.1 — o'ntadan biri, 0 — o'chiq
        'vitals_sample' => (float) env('VITALS_SAMPLE_RATE', 1),
    ],

    'search_console' => [
        'google' => env('GOOGLE_SITE_VERIFICATION'),
        'bing' => env('BING_SITE_VERIFICATION'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
