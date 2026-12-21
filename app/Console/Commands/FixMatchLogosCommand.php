<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FixMatchLogosCommand extends Command
{
    protected $signature = 'matches:fix-logos
                            {--all : Logo bor matchlarni ham yangilash}';

    protected $description = 'TheSportsDB dan logosi yo\'q matchlarga badge URL topib saqlaydi';

    public function handle(): int
    {
        $query = SportMatch::whereNotNull('external_id');

        if (! $this->option('all')) {
            $query->where(fn ($q) =>
                $q->whereNull('home_team_logo')
                  ->orWhereNull('away_team_logo')
            );
        }

        $matches = $query->get();

        if ($matches->isEmpty()) {
            $this->info('Logosize matchlar yo\'q.');
            return self::SUCCESS;
        }

        $this->info("{$matches->count()} ta match tekshiriladi...");
        $fixed = 0;

        foreach ($matches as $match) {
            // external_id formatı: "sportsdb_1234567"
            $eventId = str_replace('sportsdb_', '', $match->external_id);

            try {
                $response = Http::timeout(10)
                    ->get("https://www.thesportsdb.com/api/v1/json/3/lookupevent.php?id={$eventId}");

                $event = ($response->json('events') ?? [])[0] ?? null;

                if (! $event) {
                    $this->line("  <fg=gray>— #{$match->id} {$match->home_team}: event topilmadi</fg=gray>");
                    continue;
                }

                $homeBadge   = $event['strHomeTeamBadge'] ?: null;
                $awayBadge   = $event['strAwayTeamBadge'] ?: null;
                $leagueBadge = $event['strLeagueBadge']   ?: null;

                if (! $homeBadge && ! $awayBadge && ! $leagueBadge) {
                    $this->line("  <fg=gray>— #{$match->id} {$match->home_team}: badge yo'q</fg=gray>");
                    continue;
                }

                $match->update([
                    'home_team_logo' => $homeBadge   ?? $match->home_team_logo,
                    'away_team_logo' => $awayBadge   ?? $match->away_team_logo,
                    'league_logo'    => $leagueBadge ?? $match->league_logo,
                ]);

                $fixed++;
                $this->line("  <fg=green>✓</fg=green> #{$match->id} {$match->home_team} vs {$match->away_team}");

                // Bepul API rate-limit: har so'rovdan keyin 200ms pauza
                usleep(200_000);

            } catch (\Throwable $e) {
                $this->line("  <fg=red>✗</fg=red> #{$match->id}: {$e->getMessage()}");
            }
        }

        $this->info("{$fixed}/{$matches->count()} ta match logo yangilandi.");
        return self::SUCCESS;
    }
}
