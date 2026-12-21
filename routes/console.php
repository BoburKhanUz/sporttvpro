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
*/

// Stream health monitoring — runs every minute
Schedule::command('stream:health-check')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

// Analytics aggregation — runs every hour
Schedule::command('analytics:aggregate')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Analytics cleanup — delete events older than 30 days
Schedule::command('analytics:cleanup --days=30')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping();

// News parser — RSS dan maqolalar tortib news_imports ga saqlaydi
Schedule::command('news:parse')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/news-parser.log'));

// Match fixtures — TheSportsDB dan kelgusi 7 kunlik jadval (har 6 soat)
Schedule::command('matches:fetch')
    ->everySixHours()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/matches-fetch.log'));

// Live score yangilash — bugungi matchlar natijasi (har 5 daqiqa)
Schedule::command('matches:fetch --scores')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Match status yangilash — vaqti o'tgan matchlarni finished ga o'tkazadi
Schedule::command('matches:finish')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();
