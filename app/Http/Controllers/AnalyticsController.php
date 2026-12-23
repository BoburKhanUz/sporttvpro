<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AnalyticsController extends Controller
{
    /**
     * Record an analytics event from the frontend.
     */
    public function track(Request $request)
    {
        $validated = $request->validate([
            'event_type' => 'required|string|in:page_view,stream_play,stream_error,stream_switch,stream_end',
            'channel_id' => 'nullable|integer',
            'stream_id' => 'nullable|integer',
            'match_id' => 'nullable|integer',
            'error_type' => 'nullable|string|max:100',
            'watch_duration' => 'nullable|integer|min:0',
            'stream_index' => 'nullable|integer|min:0',
            'meta' => 'nullable|array',
        ]);

        // Generate or reuse session-based visitor ID
        $sessionId = $request->cookie('stv_sid') ?? Str::random(32);

        // Anonymize IP (GDPR): zero last octet
        $ip = $request->ip();
        $anonIp = preg_replace('/\d+$/', '0', $ip);

        AnalyticsEvent::create([
            'event_type' => $validated['event_type'],
            'channel_id' => $validated['channel_id'] ?? null,
            'stream_id' => $validated['stream_id'] ?? null,
            'match_id' => $validated['match_id'] ?? null,
            'session_id' => $sessionId,
            'ip_address' => $anonIp,
            'user_agent' => Str::limit($request->userAgent(), 500),
            'referrer' => Str::limit($request->header('referer'), 500),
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
     * Get current active viewer count (viewers in last 5 minutes).
     */
    public function activeViewers(Request $request)
    {
        $channelId = $request->query('channel_id');

        // ──────────────────── AUDITDAGI P-6 ────────────────────
        // Bu endpoint HAR BIR tomoshabin tomonidan HAR 30 SONIYADA
        // chaqiriladi, ichida esa `COUNT(DISTINCT session_id)` bor va
        // `analytics_events` jadvali doim o'sib boradi.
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
            $query = AnalyticsEvent::where('event_type', 'stream_play')
                ->where('created_at', '>=', now()->subMinutes(5));

            if ($channelId) {
                $query->where('channel_id', $channelId);
            }

            return $query->distinct('session_id')->count('session_id');
        });

        return response()->json(['viewers' => $count])
            ->header('Cache-Control', 'public, max-age=30');
    }
}
