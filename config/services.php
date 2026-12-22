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
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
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
