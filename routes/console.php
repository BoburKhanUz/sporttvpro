<?php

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
| onOneServer() — bir nechta web/worker node bo'lganda vazifa FAQAT bittasida
| ishlasin. withoutOverlapping() bitta mashina ichidagi ustma-ust tushishni
| to'xtatadi, lekin klasterda yetarli emas edi.
|
| TODO (Faza 8 — monitoring): har bir vazifaga onFailure() hook qo'shilsin,
| hozircha nosozlik faqat buyruqning o'z Log::error chaqiruvlaridan ko'rinadi.
|
*/

// Stream health monitoring — runs every minute
Schedule::command('stream:health-check')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Analytics aggregation — runs every hour
Schedule::command('analytics:aggregate')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Analytics cleanup — delete events older than 30 days
Schedule::command('analytics:cleanup --days=30')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping()
    ->onOneServer();

// News parser — RSS dan maqolalar tortib news_imports ga saqlaydi
Schedule::command('news:parse')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/news-parser.log'));

// Match fixtures — TheSportsDB dan kelgusi 7 kunlik jadval (har 6 soat)
Schedule::command('matches:fetch')
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/matches-fetch.log'));

// Live score yangilash — bugungi matchlar natijasi (har 5 daqiqa)
Schedule::command('matches:fetch --scores')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Match status yangilash — vaqti o'tgan matchlarni finished ga o'tkazadi
Schedule::command('matches:finish')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Turnir jadvali — barcha faol ligalar uchun tashqi manbadan (har soatda)
Schedule::command('standings:sync')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/standings-sync.log'));

// Jadvalning "issiq" qismi — bugun o'yini bor ligalar o'yin soatlarida
// har 10 daqiqada yangilanadi (o'yin tugashi bilan jadval darhol o'zgaradi)
Schedule::command('standings:sync --priority')
    ->everyTenMinutes()
    ->between('14:00', '23:59')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Hisoblangan jadval — tashqi manbasi yo'q ligalar uchun jadval yasaydi va
// ESPN bermaydigan `form` ustunini to'ldiradi (kechasi, yuk kam paytda)
Schedule::command('standings:compute')
    ->dailyAt('04:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();
