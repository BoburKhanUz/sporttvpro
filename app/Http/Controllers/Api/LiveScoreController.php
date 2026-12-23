<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Live\LiveScoreboard;
use Illuminate\Http\JsonResponse;

/**
 * Jonli skorbord — brauzer har 30 soniyada so'raydigan yengil JSON.
 *
 * ──────────────────── NEGA TOKENSIZ ────────────────────
 * Qolgan `/api/v1/*` marshrutlari `api.token` middleware ostida, bu esa
 * YO'Q: uni saytning O'Z sahifasidagi JS chaqiradi, ya'ni token baribir
 * HTML ichida ochiq turardi — himoya emas, bezak bo'lardi. Ma'lumot ham
 * maxfiy emas: aynan shu hisoblar sahifada ko'rinib turibdi.
 *
 * O'rniga `throttle` qo'yilgan — suiiste'moldan himoya shu.
 */
class LiveScoreController extends Controller
{
    public function __invoke(LiveScoreboard $scoreboard): JsonResponse
    {
        $payload = $scoreboard->payload();

        return response()->json($payload)
            // Brauzer va CDN ham keshlasin. `stale-while-revalidate`:
            // muddati o'tgan javob yangisi kelgunicha ko'rsatilaveradi,
            // ya'ni tomoshabin bo'sh skorbord ko'rmaydi.
            ->header(
                'Cache-Control',
                'public, max-age='.LiveScoreboard::TTL.', stale-while-revalidate=60'
            );
    }
}
