<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Language;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Stream;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $stats = [
            'channels' => Channel::count(),
            'active_channels' => Channel::active()->count(),
            'streams' => Stream::count(),
            'news' => News::count(),
            'published_news' => News::published()->count(),
            'languages' => Language::enabled()->count(),
            'sports_categories' => SportsCategory::active()->count(),
            'matches' => SportMatch::count(),
            'live_matches' => SportMatch::live()->count(),
        ];

        // Stream health stats
        $streamHealth = [
            'online' => Stream::where('is_active', true)->where('health_status', true)->count(),
            'offline' => Stream::where('is_active', true)->where('health_status', false)->count(),
            'unchecked' => Stream::where('is_active', true)->whereNull('last_checked_at')->count(),
            'total_active' => Stream::where('is_active', true)->count(),
        ];

        // Recently failed streams
        $failedStreams = Stream::with('channel:id,name')
            ->where('is_active', true)
            ->where('health_status', false)
            ->orderByDesc('fail_count')
            ->limit(10)
            ->get(['id', 'label', 'channel_id', 'url', 'health_status', 'fail_count', 'latency_ms', 'response_code', 'last_checked_at']);

        return view('admin.dashboard', compact('stats', 'streamHealth', 'failedStreams'));
    }
}
