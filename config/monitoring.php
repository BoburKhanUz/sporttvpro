<?php

/*
|--------------------------------------------------------------------------
| Monitoring va ogohlantirish
|--------------------------------------------------------------------------
|
| Loyihaning eng katta muammosi "jimgina sinish" edi: TheSportsDB API kaliti
| o'chirilgan, `matches:fetch` esa oylab "0 ta match yangilandi" deb xotirjam
| log yozib turgan. Hech kim bilmagan. Bu konfiguratsiya shu holat
| takrorlanmasligi uchun.
|
| IKKI XIL SIGNAL BIR-BIRINI TO'LDIRADI:
|   1. onFailure()  — vazifa ISHGA TUSHDI, lekin xato bilan tugadi.
|   2. dead-man switch (ping) — vazifa UMUMAN ISHGA TUSHMADI (cron o'lgan,
|      konteyner ko'tarilmagan, scheduler qotib qolgan). onFailure() bu
|      holatni PRINTSIPIAL ravishda ushlay olmaydi, chunki hech narsa
|      ishlamayapti. Shuning uchun ikkalasi ham kerak.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Telegram
    |--------------------------------------------------------------------------
    |
    | Bot yaratish: @BotFather -> /newbot -> token.
    | chat_id ni bilish: botga xabar yozing, keyin
    |   https://api.telegram.org/bot<TOKEN>/getUpdates
    | Guruhga yuborish uchun chat_id manfiy bo'ladi (masalan -1001234567890).
    |
    */
    'telegram' => [
        'enabled' => env('ALERT_TELEGRAM_ENABLED', false),
        'token' => env('ALERT_TELEGRAM_TOKEN'),
        'chat_id' => env('ALERT_TELEGRAM_CHAT_ID'),
        'timeout' => (int) env('ALERT_TELEGRAM_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Takroriy ogohlantirishlarni bo'g'ish (throttle)
    |--------------------------------------------------------------------------
    |
    | Oqim bir necha soat oflayn tursa, `stream:health-check` har DAQIQADA
    | ishlaydi — bu bir kechada 400+ xabar degani. Shuning uchun har bir
    | ogohlantirish KALITI bo'yicha shu oraliqda faqat bir marta yuboriladi.
    | Log'ga esa HAR SAFAR yoziladi (log bo'g'ilmaydi).
    |
    */
    'throttle' => [
        'enabled' => env('ALERT_THROTTLE_ENABLED', true),
        'minutes' => (int) env('ALERT_THROTTLE_MINUTES', 30),
        'cache_prefix' => 'alert:sent:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dead-man switch (Healthchecks.io yoki shunga o'xshash)
    |--------------------------------------------------------------------------
    |
    | Har bir vazifa tugagach o'z URL'iga ping yuboradi. Ping belgilangan
    | vaqtda kelmasa — xizmat SIZGA xabar beradi. Bu "cron umuman
    | ishlamayapti" holatini ushlaydigan YAGONA usul.
    |
    | Bepul tarif (healthchecks.io) 20 ta tekshiruvga yetadi — bizda 11 ta.
    | URL formati: https://hc-ping.com/<uuid>  (xato uchun /fail qo'shiladi,
    | buni Laravel pingOnFailure() o'zi qiladi).
    |
    | Bo'sh qoldirilsa — ping yuborilmaydi, xato ham bermaydi.
    |
    */
    'heartbeats' => [
        'stream_health' => env('HEARTBEAT_STREAM_HEALTH'),
        'analytics_aggregate' => env('HEARTBEAT_ANALYTICS_AGGREGATE'),
        'analytics_cleanup' => env('HEARTBEAT_ANALYTICS_CLEANUP'),
        'news_parse' => env('HEARTBEAT_NEWS_PARSE'),
        'news_translate' => env('HEARTBEAT_NEWS_TRANSLATE'),
        'imports_reap' => env('HEARTBEAT_IMPORTS_REAP'),
        'translation_collect_batches' => env('HEARTBEAT_TRANSLATION_COLLECT_BATCHES'),
        'matches_fetch' => env('HEARTBEAT_MATCHES_FETCH'),
        'matches_scores' => env('HEARTBEAT_MATCHES_SCORES'),
        'matches_finish' => env('HEARTBEAT_MATCHES_FINISH'),
        'standings_sync' => env('HEARTBEAT_STANDINGS_SYNC'),
        'standings_priority' => env('HEARTBEAT_STANDINGS_PRIORITY'),
        'standings_compute' => env('HEARTBEAT_STANDINGS_COMPUTE'),
        'match_details' => env('HEARTBEAT_MATCH_DETAILS'),
        'match_details_live' => env('HEARTBEAT_MATCH_DETAILS_LIVE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Oqim (stream) ogohlantirishlari
    |--------------------------------------------------------------------------
    |
    | `stream:health-check` oqimni 3 marta ketma-ket muvaffaqiyatsizlikdan
    | keyin oflayn deb belgilaydi (`fail_count >= 3`). Ogohlantirish aynan
    | o'sha chegaraga yetganda yuboriladi — har bir muvaffaqiyatsiz so'rovda emas.
    |
    */
    'streams' => [
        'alert_on_offline' => env('ALERT_STREAM_OFFLINE', true),
        'alert_on_recovery' => env('ALERT_STREAM_RECOVERY', true),
    ],

];
