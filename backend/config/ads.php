<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Country Code
    |--------------------------------------------------------------------------
    |
    | Faqat lokal/xususiy IP uchun (ishlab chiqishda reklamani ko'rish). Davlati
    | aniqlanmagan haqiqiy tashrifchiga "hamma davlat" va zaxira reklamasi chiqadi.
    |
    */
    'default_country' => env('ADS_DEFAULT_COUNTRY', 'UZ'),

    /*
    |--------------------------------------------------------------------------
    | GeoIP Detection Method
    |--------------------------------------------------------------------------
    |
    | Priority order for detecting visitor country:
    |
    | 1. "header"   — CF-IPCountry (CloudFlare) or X-Country-Code (Nginx/CDN)
    | 2. "maxmind"  — MaxMind GeoLite2 local database (fast, no HTTP calls).
    |                 `geoip2/geoip2` paketi va .mmdb fayl O'RNATILMAGAN — bu qadam hozir ishlamaydi.
    | 3. "api"      — ip-api.com bepul API: daqiqasiga 45 so'rov, tijoriy foydalanish
    |                 taqiqlangan. Ko'p davlatli saytda Cloudflare'ga tayaning.
    |
    | All methods are tried in order. If one fails, next is tried automatically.
    |
    */
    'geoip' => [

        // HTTP headers to check (set by CloudFlare, Nginx GeoIP module, etc.)
        'headers' => [
            'CF-IPCountry',         // CloudFlare (free plan includes this)
            'X-Country-Code',       // Custom Nginx geoip_country header
            'X-Vercel-IP-Country',  // Vercel
        ],

        // MaxMind GeoLite2 database path (download from maxmind.com — free)
        'maxmind_db' => env('MAXMIND_DB_PATH', storage_path('app/geoip/GeoLite2-Country.mmdb')),

        // External API fallback
        'api' => [
            'enabled' => env('GEOIP_API_ENABLED', true),
            'url' => env('GEOIP_API_URL', 'http://ip-api.com/json/{ip}?fields=status,countryCode'),
            'timeout' => env('GEOIP_API_TIMEOUT', 2), // seconds — keep low!
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache TTL (seconds)
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'ads' => env('ADS_CACHE_TTL', 300),      // 5 min for ad resolution
        'geoip' => env('GEOIP_CACHE_TTL', 86400),  // 24 hours for IP → country
    ],

    /*
    |--------------------------------------------------------------------------
    | Ads Enabled
    |--------------------------------------------------------------------------
    |
    | Master switch to disable all ads globally (useful for maintenance).
    |
    */
    'enabled' => env('ADS_ENABLED', true),

];
