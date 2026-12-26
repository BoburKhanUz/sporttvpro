<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class AnalyticsController extends Controller
{
    /**
     * Record an analytics event from the frontend.
     */
    public function track(Request $request)
    {
        $validated = $request->validate([
            'event_type' => 'required|string|in:page_view,stream_play,stream_error,stream_switch,stream_end',
            // Bazada FK bor: yo'q kanal ID si 500 berardi
            'channel_id' => 'nullable|integer|exists:channels,id',
            'stream_id' => 'nullable|integer|min:0',
            'match_id' => 'nullable|integer|min:0',
            'error_type' => 'nullable|string|max:100',
            // Postgres integer chegarasi
            'watch_duration' => 'nullable|integer|min:0|max:2147483647',
            'stream_index' => 'nullable|integer|min:0|max:2147483647',
            'meta' => 'nullable|array',
        ]);

        // Generate or reuse session-based visitor ID
        $sessionId = $request->cookie('stv_sid') ?? Str::random(32);

        // GDPR: IPv4 ning oxirgi okteti, IPv6 ning oxirgi 64 biti nolga
        // aylanadi. Regex emas — u harf bilan tugagan IPv6 ga tegmasdi.
        $anonIp = IpUtils::anonymize((string) $request->ip());

        AnalyticsEvent::create([
            'event_type' => $validated['event_type'],
            'channel_id' => $validated['channel_id'] ?? null,
            'stream_id' => $validated['stream_id'] ?? null,
            'match_id' => $validated['match_id'] ?? null,
            'session_id' => $sessionId,
            'ip_address' => $anonIp,
            'user_agent' => $this->headerValue($request->userAgent()),
            'referrer' => $this->headerValue($request->header('referer')),
            'error_type' => $validated['error_type'] ?? null,
            'watch_duration' => $validated['watch_duration'] ?? null,
            'stream_index' => $validated['stream_index'] ?? null,
            'meta' => $validated['meta'] ?? null,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true])
            ->cookie('stv_sid', $sessionId, 60 * 24 * 30); // 30 days
    }

    /**
     * Pleyer signali: "shu sessiya shu kanalni hozir ko'ryapti".
     */
    public function beat(Request $request)
    {
        $validated = $request->validate([
            'channel_id' => 'required|integer|exists:channels,id',
        ]);

        $sessionId = $request->cookie('stv_sid');

        // Cookie'siz signal sanalmaydi: cookie bloklangan brauzer har safar
        // yangi ID olib, bitta odam bir necha tomoshabin bo'lib ko'rinardi.
        if (! is_string($sessionId) || $sessionId === '') {
            return response()->noContent()
                ->cookie('stv_sid', Str::random(32), 60 * 24 * 30);
        }

        DB::table('stream_viewers')->upsert(
            [[
                'channel_id' => (int) $validated['channel_id'],
                'session_id' => $sessionId,
                'last_seen_at' => now(),
            ]],
            ['channel_id', 'session_id'],
            ['last_seen_at'],
        );

        return response()->noContent();
    }

    /**
     * Hozir ko'rayotganlar soni (oxirgi 5 daqiqada signal berganlar).
     */
    public function activeViewers(Request $request)
    {
        $channelId = $request->query('channel_id');

        // Postgres bigint ga matnni aylantirmaydi — "abc" 500 berardi
        if ($channelId !== null && filter_var($channelId, FILTER_VALIDATE_INT) === false) {
            return response()->json(['error' => 'Invalid channel_id'], 422);
        }

        // ──────────────────── AUDITDAGI P-6 ────────────────────
        // Bu endpoint HAR BIR tomoshabin tomonidan HAR 30 SONIYADA
        // chaqiriladi, ichida esa `COUNT(DISTINCT session_id)` bor.
        //
        // Keshsiz: 500 tomoshabin = daqiqasiga 1000 ta og'ir COUNT so'rovi.
        // Ya'ni tomoshabin ko'paygan sari baza sekinlashardi — aynan yuk
        // ko'tarilgan paytda. Natija esa HAR KIM UCHUN BIR XIL, demak uni
        // qayta-qayta hisoblashning ma'nosi yo'q edi.
        //
        // 30 soniya: ko'rsatkichning o'zi taxminiy ("so'nggi 5 daqiqadagi
        // tomoshabinlar"), shuning uchun 30 soniyalik kechikish uni
        // buzmaydi. Bitta so'rov natijasi 30 soniya hammaga xizmat qiladi.
        $cacheKey = 'analytics.viewers.'.($channelId !== null ? (int) $channelId : 'all');

        $count = Cache::remember($cacheKey, 30, function () use ($channelId) {
            $query = DB::table('stream_viewers')
                ->where('last_seen_at', '>=', now()->subMinutes(5));

            if ($channelId !== null) {
                $query->where('channel_id', $channelId);
            }

            return $query->distinct('session_id')->count('session_id');
        });

        return response()->json(['viewers' => $count])
            ->header('Cache-Control', 'public, max-age=30');
    }

    /**
     * varchar(500) ga sig'adigan sarlavha. Str::limit EMAS: u kesgandan keyin
     * "..." qo'shib 503 belgi beradi. mb_scrub — Postgres buzuq UTF-8 ni rad etadi.
     */
    private function headerValue(?string $value): ?string
    {
        return $value === null ? null : mb_substr(mb_scrub($value, 'UTF-8'), 0, 500);
    }
}
