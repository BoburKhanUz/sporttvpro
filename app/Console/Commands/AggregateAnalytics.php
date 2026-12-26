<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate
                            {--hours=1 : Re-aggregate this many past hours (missed hours of the last week are always added)}
                            {--backfill : Re-aggregate all existing data}';

    protected $description = 'Aggregate raw analytics events into hourly summary table';

    /**
     * O'tkazib yuborilgan soatlar shuncha orqaga qidiriladi. Bir hafta: uzoq
     * to'xtash qoplanadi, xom hodisalar esa (30 kun) hali o'chmagan bo'ladi.
     */
    private const CATCH_UP_HOURS = 168;

    /** Davomiylikni brauzer yuboradi — bitta soxta qiymat jamini buzmasin. */
    private const MAX_WATCH_SECONDS = 86400;

    public function handle(): int
    {
        $end = now()->startOfHour(); // joriy soat hali tugamagan

        $firstEvent = DB::table('analytics_events')->min('created_at');
        $firstHour = $firstEvent ? Carbon::parse($firstEvent)->startOfHour() : $end->copy();

        if ($this->option('backfill')) {
            $hours = $this->hoursBetween($firstHour, $end);
        } else {
            $requested = $end->copy()->subHours(max(1, (int) $this->option('hours')));
            $catchUpFrom = $end->copy()->subHours(self::CATCH_UP_HOURS)->max($firstHour);

            $hours = $this->hoursBetween($requested, $end)
                ->concat($this->missingHours($catchUpFrom, $end))
                ->unique(fn (Carbon $hour) => $hour->getTimestamp())
                ->sortBy(fn (Carbon $hour) => $hour->getTimestamp());
        }

        if ($hours->isEmpty()) {
            $this->info('Nothing to aggregate yet (no complete hour with events).');

            return self::SUCCESS;
        }

        $this->info("Aggregating {$hours->count()} hour(s) from {$hours->first()} to {$end}...");

        foreach ($hours as $hour) {
            $this->aggregateHour($hour, $hour->copy()->addHour());
        }

        $count = $hours->count();

        $this->info("Aggregated {$count} hour(s) successfully.");

        return self::SUCCESS;
    }

    /** @return Collection<int, Carbon> */
    protected function hoursBetween(Carbon $from, Carbon $end): Collection
    {
        $hours = collect();

        for ($hour = $from->copy(); $hour->lt($end); $hour->addHour()) {
            $hours->push($hour->copy());
        }

        return $hours;
    }

    /**
     * Jami qatori yo'q soatlar. Scheduler ishlamagan vaqt (deploy, server
     * o'chishi) shu yerda to'ladi — oxirgi soatdan emas, bo'shliqdan qidiramiz,
     * chunki bo'shliqdan keyingi soat allaqachon yozilgan bo'lishi mumkin.
     *
     * @return Collection<int, Carbon>
     */
    protected function missingHours(Carbon $from, Carbon $end): Collection
    {
        $done = DB::table('analytics_hourly')
            ->whereNull('channel_id')
            ->where('hour', '>=', $from)
            ->pluck('hour')
            ->map(fn ($hour) => Carbon::parse($hour)->getTimestamp())
            ->flip();

        return $this->hoursBetween($from, $end)
            ->reject(fn (Carbon $hour) => $done->has($hour->getTimestamp()))
            ->values();
    }

    /**
     * Aggregate a single hour of analytics events.
     */
    protected function aggregateHour(Carbon $hourStart, Carbon $hourEnd): void
    {
        // Yuqori chegara OCHIQ: whereBetween aynan soat boshidagi hodisani
        // ikkala soatga yozardi
        $events = DB::table('analytics_events')
            ->where('created_at', '>=', $hourStart)
            ->where('created_at', '<', $hourEnd);

        $channelIds = (clone $events)
            ->whereNotNull('channel_id')
            ->select('channel_id')
            ->distinct()
            ->pluck('channel_id');

        // null — butun sayt jami. OXIRGI yoziladi: uning borligi missingHours()
        // uchun "bu soat to'liq tugagan" belgisi
        $channelIds->push(null);

        foreach ($channelIds as $channelId) {
            $query = clone $events;

            if ($channelId !== null) {
                $query->where('channel_id', $channelId);
            }

            $pageViews = (clone $query)->where('event_type', 'page_view')->count();
            $streamPlays = (clone $query)->where('event_type', 'stream_play')->count();
            $streamErrors = (clone $query)->where('event_type', 'stream_error')->count();
            $uniqueViewers = (clone $query)->distinct('session_id')->count('session_id');
            $totalWatchSeconds = (clone $query)
                ->where('event_type', 'stream_end')
                ->sum(DB::raw('CASE WHEN watch_duration > '.self::MAX_WATCH_SECONDS.' THEN '.self::MAX_WATCH_SECONDS.' ELSE watch_duration END'));

            DB::table('analytics_hourly')->updateOrInsert(
                [
                    'hour' => $hourStart,
                    'channel_id' => $channelId,
                ],
                // Qayta agregatsiya birinchi yozilgan vaqtni o'chirmasin
                fn (bool $exists) => [
                    'page_views' => $pageViews,
                    'stream_plays' => $streamPlays,
                    'stream_errors' => $streamErrors,
                    'unique_viewers' => $uniqueViewers,
                    'total_watch_seconds' => (int) $totalWatchSeconds,
                    'updated_at' => now(),
                ] + ($exists ? [] : ['created_at' => now()])
            );
        }
    }
}
