<?php

use App\Http\Controllers\Api\BrowserReportController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LiveScoreController;
use App\Http\Controllers\Api\MatchController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\NewsImportController;
use Illuminate\Support\Facades\Route;

// Public — no auth required
Route::get('/health', [HealthController::class, 'index']);

// Jonli skorbord — saytning O'Z sahifasidagi JS chaqiradi, shuning uchun
// TOKENSIZ: token HTML ichida ochiq turardi, ya'ni himoya emas bezak
// bo'lardi. Ma'lumot ham maxfiy emas — aynan shu hisoblar sahifada
// ko'rinib turibdi. Suiiste'moldan himoya — throttle.
Route::get('/live/scores', LiveScoreController::class)
    ->middleware('throttle:60,1,live-scores')
    ->name('api.live.scores');

// Brauzer hisobotlari. `/api/analytics` ostida emas: reklama bloklagichlar "analytics"
// so'zli manzilni to'sadi va o'lchov bir tomonlama bo'lib qoladi.
Route::post('/vitals', [BrowserReportController::class, 'vitals'])
    ->middleware('throttle:60,1,vitals')->name('api.vitals');
Route::post('/csp-report', [BrowserReportController::class, 'csp'])
    ->middleware('throttle:60,1,csp-report')->name('api.csp-report');

Route::middleware('api.token')->group(function () {
    Route::prefix('v1')->name('api.v1.')->group(function () {

        // ── News CRUD ──────────────────────────────────────────────────────────
        Route::apiResource('news', NewsController::class)->only(['index', 'store', 'update', 'destroy']);

        // ── News Import Pipeline (n8n workflow) ────────────────────────────────
        Route::prefix('news/imports')->name('news.imports.')->group(function () {
            Route::get('/', [NewsImportController::class, 'index'])->name('index');
            Route::get('/check', [NewsImportController::class, 'check'])->name('check');
            Route::post('/', [NewsImportController::class, 'store'])->name('store');
            Route::patch('/{import}/processing', [NewsImportController::class, 'markProcessing'])->name('processing');
            Route::post('/{import}/publish', [NewsImportController::class, 'publish'])->name('publish');
            Route::patch('/{import}/failed', [NewsImportController::class, 'markFailed'])->name('failed');
        });

        // ── Matches ────────────────────────────────────────────────────────────
        Route::apiResource('matches', MatchController::class)->only(['index', 'store', 'update']);
        Route::patch('matches/{match}/score', [MatchController::class, 'updateScore']);
        Route::patch('matches/{match}/status', [MatchController::class, 'updateStatus']);

        // ── Channels (read-only) ───────────────────────────────────────────────
        Route::apiResource('channels', ChannelController::class)->only(['index']);
    });
});
