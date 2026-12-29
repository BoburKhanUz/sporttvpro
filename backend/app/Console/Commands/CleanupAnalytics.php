<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupAnalytics extends Command
{
    protected $signature = 'analytics:cleanup
                            {--days=30 : Number of days to keep raw events}
                            {--hourly-days=400 : Number of days to keep hourly totals}';

    protected $description = 'Delete old analytics events to prevent unbounded table growth';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);

        $this->info("Deleting analytics events older than {$days} days ({$cutoff->toDateString()})...");

        $totalDeleted = 0;
        do {
            $deleted = DB::table('analytics_events')
                ->where('created_at', '<', $cutoff)
                ->limit(5000)
                ->delete();
            $totalDeleted += $deleted;

            if ($deleted > 0) {
                $this->output->write('.');
                usleep(50000); // 50ms pause between batches
            }
        } while ($deleted > 0);

        $this->newLine();
        $this->info("Deleted {$totalDeleted} old analytics events.");

        // Soatlik jamlar uzoqroq turadi: o'tgan yil shu oy bilan solishtirish uchun
        $hourlyDays = (int) $this->option('hourly-days');
        $hourly = DB::table('analytics_hourly')
            ->where('hour', '<', now()->subDays($hourlyDays))
            ->delete();
        $this->info("Deleted {$hourly} hourly rows older than {$hourlyDays} days.");

        // Faqat oxirgi 5 daqiqa sanaladi; bir kun — ehtiyot zaxirasi
        $viewers = DB::table('stream_viewers')
            ->where('last_seen_at', '<', now()->subDay())
            ->delete();
        $this->info("Deleted {$viewers} stale viewer rows.");

        $vitals = DB::table('web_vitals')->where('created_at', '<', $cutoff)->delete();
        $this->info("Deleted {$vitals} old speed measurements.");

        return self::SUCCESS;
    }
}
