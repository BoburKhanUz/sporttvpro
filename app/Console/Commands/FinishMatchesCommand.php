<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;

class FinishMatchesCommand extends Command
{
    protected $signature = 'matches:finish';

    protected $description = 'Vaqti o\'tgan scheduled matchlarni finished ga o\'tkazadi';

    public function handle(): int
    {
        // Scheduled va kickoff vaqtidan 2.5 soat o'tgan matchlar
        $updated = SportMatch::where('status', 'scheduled')
            ->where('kickoff_at', '<', now()->subMinutes(150))
            ->update(['status' => 'finished']);

        // Live matchlar ham tekshiriladi (4 soatdan ko'p bo'lsa)
        $liveFinished = SportMatch::where('status', 'live')
            ->where('kickoff_at', '<', now()->subHours(4))
            ->update(['status' => 'finished']);

        $total = $updated + $liveFinished;

        if ($total > 0) {
            $this->info("{$total} ta match 'finished' ga o'tkazildi.");
        }

        return self::SUCCESS;
    }
}
