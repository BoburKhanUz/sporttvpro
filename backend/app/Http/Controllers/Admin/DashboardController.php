<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Services\Translation\DailyLimit;
use App\Services\Translation\TranslationSetup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        return view('admin.dashboard', compact('stats', 'streamHealth', 'failedStreams') + [
            'viewing' => ['day' => $this->siteTotals(24), 'week' => $this->siteTotals(24 * 7)],
            'topChannels' => $this->topChannels(24 * 7),
            'translation' => $this->translationStatus(),
        ]);
    }

    /**
     * AI tarjima holati. Panelda ko'rinmasa, to'xtab qolgan tarjima faqat
     * "nega yangilik chiqmayapti" degan savoldan keyin bilinardi.
     *
     * @return array<string, mixed>
     */
    private function translationStatus(): array
    {
        return [
            'state' => match (true) {
                ! config('translation.enabled') => 'off',
                TranslationSetup::missing() !== null => 'unconfigured',
                default => 'on',
            },
            'driver' => TranslationSetup::label(),
            'today' => DailyLimit::used().(DailyLimit::max() === null ? '' : ' / '.DailyLimit::max()),
            'counts' => NewsImport::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'last' => NewsImport::where('status', 'completed')->latest('updated_at')->value('updated_at'),
            'errors' => NewsImport::where('status', 'failed')->latest('updated_at')->limit(3)->get(['id', 'source_title', 'error_message']),
        ];
    }

    /**
     * Butun sayt jami. FAQAT channel_id = NULL qatorlari: ular jamining o'zi,
     * kanal qatorlari ham qo'shilsa hammasi ikki barobar chiqadi.
     *
     * unique_viewers ataylab yo'q — soatlik noyoblarni qo'shib bo'lmaydi,
     * uch soat ko'rgan bir kishi uch kishi bo'lib chiqardi.
     */
    private function siteTotals(int $hours): object
    {
        return DB::table('analytics_hourly')
            ->whereNull('channel_id')
            ->where('hour', '>=', now()->startOfHour()->subHours($hours))
            ->selectRaw('COALESCE(SUM(page_views), 0) AS page_views')
            ->selectRaw('COALESCE(SUM(stream_plays), 0) AS stream_plays')
            ->selectRaw('COALESCE(SUM(stream_errors), 0) AS stream_errors')
            ->selectRaw('COALESCE(SUM(total_watch_seconds), 0) AS watch_seconds')
            ->first();
    }

    /** @return Collection<int, object> */
    private function topChannels(int $hours): Collection
    {
        // JOIN sayt jami qatorini (channel_id = NULL) o'zi tashlab yuboradi
        return DB::table('analytics_hourly')
            ->join('channels', 'channels.id', '=', 'analytics_hourly.channel_id')
            ->where('hour', '>=', now()->startOfHour()->subHours($hours))
            ->groupBy('channels.id', 'channels.name')
            ->select('channels.id', 'channels.name')
            ->selectRaw('SUM(stream_plays) AS stream_plays')
            ->selectRaw('SUM(total_watch_seconds) AS watch_seconds')
            ->havingRaw('SUM(stream_plays) + SUM(total_watch_seconds) > 0')
            ->orderByDesc('watch_seconds')
            ->orderByDesc('stream_plays')
            ->orderBy('channels.id')
            ->limit(5)
            ->get();
    }
}
