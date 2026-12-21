<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupAnalytics extends Command
{
    protected $signature = 'analytics:cleanup {--days=30 : Number of days to keep}';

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

        return self::SUCCESS;
    }
}
