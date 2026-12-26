<?php

use App\Services\Monitoring\AlertService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| onOneServer()        — bir nechta node bo'lganda vazifa FAQAT bittasida ishlaydi.
| withoutOverlapping(N) — bitta mashina ichidagi ustma-ust tushishni to'xtatadi.
| onFailure()          — vazifa ishga tushdi-yu xato bilan tugadi -> Telegram.
| pingOnSuccess/Failure — dead-man switch (Healthchecks.io).
|
| NEGA IKKALA SIGNAL HAM KERAK:
|   onFailure() faqat vazifa ISHGA TUSHGANDA ishlaydi. Agar cron butunlay
|   o'lsa (konteyner ko'tarilmagan, scheduler qotgan), hech narsa ishlamaydi
|   va onFailure() ham chaqirilmaydi — jimlik "hammasi joyida" dek ko'rinadi.
|   Dead-man switch aynan shu holatni ushlaydi: ping kutilgan vaqtda kelmasa,
|   tashqi xizmat O'ZI bizga xabar beradi.
|
|   Aynan shu bo'shliq tufayli `matches:fetch` oylab o'lik API kaliti bilan
|   ishlab, "0 ta match yangilandi" deb xotirjam log yozib turgan edi.
|
| NEGA withoutOverlapping() ARGUMENTSIZ YOZILMAYDI:
|   Sukut muddat — 1440 daqiqa. Vazifa o'rtada o'ldirilsa (deploy, OOM) qulf
|   yechilmaydi va jonli hisob bir sutka jim turadi. N — buyruqning eng yomon
|   davomiyligidan (hamma so'rov timeout + retry bilan tugasa) katta daqiqa:
|   kichik bo'lsa ikkinchi nusxa birinchisi ustiga ishga tushadi.
|   Scheduler ko'tarilganda qulflar baribir tozalanadi (docker-compose.yml).
|
| Sozlash: config/monitoring.php + .env (ALERT_TELEGRAM_*, HEARTBEAT_*).
| Heartbeat URL bo'sh bo'lsa ping yuborilmaydi — xato bermaydi.
|
*/

/**
 * Vazifaga monitoring qo'shadi: xato bo'lsa Telegram, tugagach heartbeat ping.
 *
 * @param  string  $heartbeat  config('monitoring.heartbeats.*') kaliti
 */
$monitor = function (Event $event, string $command, string $heartbeat): Event {
    $event->onFailure(function () use ($command) {
        app(AlertService::class)->commandFailed($command);
    });

    $url = config("monitoring.heartbeats.{$heartbeat}");

    if (filled($url)) {
        $event->pingOnSuccess($url)->pingOnFailure(rtrim((string) $url, '/').'/fail');
    }

    return $event;
};

// ── Oqim salomatligi — har daqiqada ────────────────────────────────────────
$monitor(
    Schedule::command('stream:health-check')
        ->everyMinute()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground(),
    'stream:health-check',
    'stream_health',
);

// ── Analitika agregatsiyasi — har soatda ───────────────────────────────────
$monitor(
    Schedule::command('analytics:aggregate')
        ->hourly()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground(),
    'analytics:aggregate',
    'analytics_aggregate',
);

// ── Analitika tozalash — 30 kundan eski voqealar ───────────────────────────
$monitor(
    Schedule::command('analytics:cleanup --days=30')
        ->daily()
        ->at('03:00')
        ->withoutOverlapping(120)
        ->onOneServer(),
    'analytics:cleanup',
    'analytics_cleanup',
);

// ── Yangilik parseri — RSS dan news_imports ga ─────────────────────────────
$monitor(
    Schedule::command('news:parse')
        ->everyThirtyMinutes()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/news-parser.log')),
    'news:parse',
    'news_parse',
);

// ── RSS manbalar salomatligi — haftada bir marta ───────────────────────────
//
// NEGA HAFTADA BIR: tekshiruv 51 ta tashqi hostga so'rov yuboradi, lekin RSS
// URL lari kamdan-kam o'zgaradi. Tez-tez tekshirish manbalarni bekorga
// bezovta qiladi va bizni bloklanishga yaqinlashtiradi.
//
// NEGA UMUMAN KERAK: ilgari bu buyruq SCHEDULE QILINMAGAN edi va natijani
// hech qayerga yozmasdi — faqat konsolga chiqarardi. Ya'ni manba URL'i
// o'zgarsa yoki sayt bizni bloklasa, buni faqat kimdir qo'lda
// tekshirgandagina bilardik. Birinchi yurishdayoq 2 ta 403 va 12 YILDAN
// BERI yangi maqola bermagan uchta lenta topildi.
$monitor(
    Schedule::command('news:check-sources')
        ->weeklyOn(1, '04:00')          // dushanba 04:00 — eng kam yuk payti
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/news-sources.log')),
    'news:check-sources',
    'news_check_sources',
);

// ── Yangilik tarjimasi — pending importlarni queue job'iga uzatadi ─────────
// news:parse qatorni 'pending' qilib qoldiradi; ilgari undan keyingi bo'g'in
// TASHQI n8n da edi va repoda yo'q edi. Bu vazifa shu bo'g'inni ichkariga
// qaytaradi. Har 10 daqiqa — maqola tez chiqsin, lekin --limit xarajatni
// cheklab tursin. Nima uzatilgani logga yoziladi: bu Claude xarajatining
// yagona auditi.
$monitor(
    Schedule::command('news:translate')
        ->everyTenMinutes()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/news-translate.log')),
    'news:translate',
    'news_translate',
);

// ── Qotgan importlarni tiklash — soatiga bir marta ────────────────────────
// 'processing' holatida osilib qolgan qator NA pending, NA failed bo'lib
// ko'rinmay ketadi. Bu vazifa ularni qaytaradi yoki urinishlar tugagach
// failed qiladi. Ko'p qator birdan qotsa — AlertService signal beradi.
$monitor(
    Schedule::command('imports:reap')
        ->hourly()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/news-translate.log')),
    'imports:reap',
    'imports_reap',
);

// ── Claude batch natijalarini yig'ib olish — har 15 daqiqada ──────────────
// `news:translate --batch` so'rovni yuboradi va darhol qaytadi; natija odatda
// 1 soat ichida (kafolat 24 soat) tayyor bo'ladi. MUHIM: batch yuborilgandan
// keyin PUL KETGAN — natijani yig'ib olmasak ham to'langan. Shuning uchun bu
// vazifa to'xtamasligi kerak; xato bo'lsa topshiriq 'pending' qoladi va
// keyingi yurishda qayta o'qiladi (Claude natijani 29 kun saqlaydi).
$monitor(
    Schedule::command('translation:collect-batches')
        ->everyFifteenMinutes()
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/news-translate.log')),
    'translation:collect-batches',
    'translation_collect_batches',
);

// ── O'yin jadvali — ESPN provider qatlami orqali (har 6 soat) ──────────────
$monitor(
    Schedule::command('matches:fetch')
        ->everySixHours()
        ->withoutOverlapping(120)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/matches-fetch.log')),
    'matches:fetch',
    'matches_fetch',
);

// ── Jonli hisob — faqat bugun o'yini bor ligalar (har 5 daqiqa) ────────────
$monitor(
    Schedule::command('matches:fetch --scores')
        ->everyFiveMinutes()
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground(),
    'matches:fetch --scores',
    'matches_scores',
);

// ── Match statusi — vaqti o'tganlarni finished ga ──────────────────────────
$monitor(
    Schedule::command('matches:finish')
        ->everyFifteenMinutes()
        ->withoutOverlapping(15)
        ->onOneServer()
        ->runInBackground(),
    'matches:finish',
    'matches_finish',
);

// ── Turnir jadvali — barcha faol ligalar (har soatda) ─────────────────────
$monitor(
    Schedule::command('standings:sync')
        ->hourly()
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/standings-sync.log')),
    'standings:sync',
    'standings_sync',
);

// ── Jadvalning "issiq" qismi — o'yin soatlarida har 10 daqiqada ───────────
$monitor(
    Schedule::command('standings:sync --priority')
        ->everyTenMinutes()
        ->between('14:00', '23:59')
        ->withoutOverlapping(30)
        ->onOneServer()
        ->runInBackground(),
    'standings:sync --priority',
    'standings_priority',
);

// ── Hisoblangan jadval — `form` ustunini to'ldiradi (kechasi) ─────────────
$monitor(
    Schedule::command('standings:compute')
        ->dailyAt('04:00')
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground(),
    'standings:compute',
    'standings_compute',
);

// ── O'yin tafsilotlari: sostav, forma, H2H ────────────────────────────────
// Yaqin boshlanadigan o'yinlar uchun har 15 daqiqada. ESPN sostavni kikoffga
// ~1 soat qolganda beradi, shuning uchun undan oldin so'rash deyarli bekor —
// qamrov config('sports_data.details.soon_hours') bilan cheklangan.
$monitor(
    Schedule::command('matches:sync-details')
        ->everyFifteenMinutes()
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground(),
    'matches:sync-details',
    'match_details',
);

// ── Jonli o'yinlar tafsiloti — voqealar lentasi tez o'zgaradi ─────────────
$monitor(
    Schedule::command('matches:sync-details --live')
        ->everyTwoMinutes()
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground(),
    'matches:sync-details --live',
    'match_details_live',
);
