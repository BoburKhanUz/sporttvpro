<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate
                            {--hours=1 : Number of past hours to aggregate}
                            {--backfill : Re-aggregate all existing data}';

    protected $description = 'Aggregate raw analytics events into hourly summary table';

    public function handle(): int
    {
        if ($this->option('backfill')) {
            $from = DB::table('analytics_events')->min('created_at');
            if (! $from) {
                $this->info('No analytics events found.');
                return self::SUCCESS;
            }
            $start = \Carbon\Carbon::parse($from)->startOfHour();
        } else {
            $hours = max(1, (int) $this->option('hours'));
            $start = now()->subHours($hours)->startOfHour();
        }

        $end = now()->startOfHour(); // don't include current partial hour

        if ($start->gte($end)) {
            $this->info('Nothing to aggregate yet (current hour not complete).');
            return self::SUCCESS;
        }

        $this->info("Aggregating from {$start} to {$end}...");

        $current = $start->copy();
        $count = 0;

        while ($current->lt($end)) {
            $hourStart = $current->copy();
            $hourEnd = $current->copy()->addHour();

            $this->aggregateHour($hourStart, $hourEnd);

            $current->addHour();
            $count++;
        }

        $this->info("Aggregated {$count} hour(s) successfully.");

        return self::SUCCESS;
    }

    /**
     * Aggregate a single hour of analytics events.
     */
    protected function aggregateHour(\Carbon\Carbon $hourStart, \Carbon\Carbon $hourEnd): void
    {
        // Get all channel IDs that had events this hour (including NULL for site-wide)
        $channelIds = DB::table('analytics_events')
            ->whereBetween('created_at', [$hourStart, $hourEnd])
            ->select('channel_id')
            ->distinct()
            ->pluck('channel_id');

        // Always include a null (site-wide) row
        if (! $channelIds->contains(null)) {
            $channelIds->push(null);
        }

        foreach ($channelIds as $channelId) {
            $query = DB::table('analytics_events')
                ->whereBetween('created_at', [$hourStart, $hourEnd]);

            if ($channelId !== null) {
                $query->where('channel_id', $channelId);
            }

            $pageViews = (clone $query)->where('event_type', 'page_view')->count();
            $streamPlays = (clone $query)->where('event_type', 'stream_play')->count();
            $streamErrors = (clone $query)->where('event_type', 'stream_error')->count();
            $uniqueViewers = (clone $query)->distinct('session_id')->count('session_id');
            $totalWatchSeconds = (clone $query)
                ->where('event_type', 'stream_end')
                ->sum('watch_duration');

            DB::table('analytics_hourly')->updateOrInsert(
                [
                    'hour' => $hourStart,
                    'channel_id' => $channelId,
                ],
                [
                    'page_views' => $pageViews,
                    'stream_plays' => $streamPlays,
                    'stream_errors' => $streamErrors,
                    'unique_viewers' => $uniqueViewers,
                    'total_watch_seconds' => (int) $totalWatchSeconds,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
}
