<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class FinishMatchesCommand extends Command
{
    protected $signature = 'matches:finish';

    protected $description = 'Vaqti o\'tgan scheduled matchlarni finished ga o\'tkazadi';

    public function handle(): int
    {
        // Scheduled va kickoff vaqtidan 2.5 soat o'tgan matchlar
        $updated = $this->finish(SportMatch::where('status', 'scheduled')
            ->where('kickoff_at', '<', now()->subMinutes(150)));

        // Live matchlar ham tekshiriladi (4 soatdan ko'p bo'lsa)
        $liveFinished = $this->finish(SportMatch::where('status', 'live')
            ->where('kickoff_at', '<', now()->subHours(4)));

        $total = $updated + $liveFinished;

        if ($total > 0) {
            $this->info("{$total} ta match 'finished' ga o'tkazildi.");
        }

        return self::SUCCESS;
    }

    /**
     * Mass update() EMAS, yozuvma-yozuv save(): observer keshni tozalaydi,
     * aks holda tugagan o'yin bosh sahifada "LIVE" bo'lib turaverardi.
     *
     * Qulf SQL da emas, PHP da tekshiriladi: `locked_fields` NULL bo'lganda
     * Postgres'da "JSON ichida yo'q" sharti ham NULL beradi va qulfsiz
     * (ya'ni deyarli barcha) o'yinlar natijadan jimgina tushib qolardi.
     *
     * @param  Builder<SportMatch>  $query
     */
    private function finish(Builder $query): int
    {
        $count = 0;

        $query->chunkById(200, function ($matches) use (&$count) {
            foreach ($matches as $match) {
                if ($match->isImportLocked('status')) {
                    continue;
                }

                $match->status = 'finished';
                $match->save();
                $count++;
            }
        });

        return $count;
    }
}
