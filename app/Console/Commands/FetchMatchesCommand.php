<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FetchMatchesCommand extends Command
{
    protected $signature = 'matches:fetch
                            {--league=  : Faqat bitta liga ID (masalan: 4328)}
                            {--days=    : Necha kunlik fixture (default: config dagi fetch_days)}
                            {--scores   : Faqat bugungi natijalarni yangilash}
                            {--dry-run  : DB ga yozmasdan nima topilishini ko\'rsatadi}';

    protected $description = 'TheSportsDB dan matchlar tortib oladi, logo va score larni saqlaydi';

    private string $base;
    private int    $timeout;

    public function handle(): int
    {
        $this->base    = config('match_sources.api_base');
        $this->timeout = (int) config('match_sources.timeout', 15);

        $leagues = collect(config('match_sources.leagues'));

        if ($leagueId = $this->option('league')) {
            $leagues = $leagues->filter(fn ($l) => (string) $l['id'] === (string) $leagueId);
            if ($leagues->isEmpty()) {
                $this->error("Liga topilmadi: {$leagueId}");
                return self::FAILURE;
            }
        }

        // --scores: faqat bugun va kecha natijalarni yangilash
        if ($this->option('scores')) {
            return $this->updateTodayScores($leagues);
        }

        $days  = (int) ($this->option('days') ?: config('match_sources.fetch_days', 7));
        $saved = $updated = $skipped = 0;

        foreach ($leagues as $league) {
            $this->line("⏳ <fg=cyan>{$league['name']}</> (ID: {$league['id']}) ...");

            // Avval bugundan {days} kun oldingacha bo'lgan kunlar bo'yicha fixture
            $foundByDate = false;
            for ($i = 0; $i < $days; $i++) {
                $date   = now()->addDays($i)->format('Y-m-d');
                $events = $this->fetch("{$this->base}/eventsday.php?d={$date}&l=" . urlencode($league['name']));

                foreach ($events as $event) {
                    [$s, $u, $sk] = $this->processEvent($event, $league);
                    $saved   += $s;
                    $updated += $u;
                    $skipped += $sk;
                    if ($s || $u) $foundByDate = true;
                }
            }

            // eventsday bo'sh qaytsa — eventsnextleague bilan fallback
            if (! $foundByDate) {
                $events = $this->fetch("{$this->base}/eventsnextleague.php?id={$league['id']}");
                foreach ($events as $event) {
                    [$s, $u, $sk] = $this->processEvent($event, $league);
                    $saved   += $s;
                    $updated += $u;
                    $skipped += $sk;
                }
            }

            // Oxirgi o'yinlarni ham tortib — natijalarni yangilash
            $lastEvents = $this->fetch("{$this->base}/eventslast.php?id={$league['id']}");
            foreach ($lastEvents as $event) {
                $this->updateScoreOnly($event);
            }
        }

        $this->info("Jami: {$saved} yangi  |  {$updated} yangilandi  |  {$skipped} o'tkazildi");
        return self::SUCCESS;
    }

    // ── Faqat bugungi natijalar ───────────────────────────────────────────────

    private function updateTodayScores($leagues): int
    {
        $this->line('Bugungi natijalar yangilanmoqda...');
        $count = 0;

        // Bugun va kechagi o'yinlar
        foreach ([now()->subDay()->format('Y-m-d'), now()->format('Y-m-d')] as $date) {
            $events = $this->fetch("{$this->base}/eventsday.php?d={$date}");
            foreach ($events as $event) {
                if ($this->updateScoreOnly($event)) $count++;
            }
        }

        // Har bir liganing oxirgi natijalari
        foreach ($leagues as $league) {
            $events = $this->fetch("{$this->base}/eventslast.php?id={$league['id']}");
            foreach ($events as $event) {
                if ($this->updateScoreOnly($event)) $count++;
            }
        }

        $this->info("{$count} ta match yangilandi.");
        return self::SUCCESS;
    }

    // ── Event processing ─────────────────────────────────────────────────────

    private function processEvent(array $event, array $league): array
    {
        $externalId = 'sportsdb_' . $event['idEvent'];
        $kickoffAt  = $this->parseKickoff($event['dateEvent'] ?? null, $event['strTime'] ?? null);

        if (! $kickoffAt) return [0, 0, 1];

        $status = $this->mapStatus($event['strStatus'] ?? 'NS', $kickoffAt);
        $score  = $this->formatScore($event);

        $data = [
            'external_source'    => 'thesportsdb',
            'sports_category_id' => $league['sports_category_id'],
            'home_team'          => $event['strHomeTeam'] ?? 'TBD',
            'away_team'          => $event['strAwayTeam'] ?? 'TBD',
            'home_team_logo'     => $event['strHomeTeamBadge'] ?: null,
            'away_team_logo'     => $event['strAwayTeamBadge'] ?: null,
            'league'             => $event['strLeague'] ?? $league['name'],
            'league_logo'        => $event['strLeagueBadge'] ?: null,
            'kickoff_at'         => $kickoffAt,
            'status'             => $status,
            'score'              => $score,
        ];

        if ($this->option('dry-run')) {
            $this->line(sprintf(
                '   [dry-run] %s  %s vs %s  (%s)%s',
                $kickoffAt->format('d.m H:i'),
                $data['home_team'],
                $data['away_team'],
                $status,
                $score ? "  $score" : '',
            ));
            return [1, 0, 0];
        }

        $existing = SportMatch::where('external_id', $externalId)->first();

        if ($existing) {
            $existing->update([
                'status'      => $status,
                'score'       => $score,
                'home_team_logo' => $data['home_team_logo'] ?? $existing->home_team_logo,
                'away_team_logo' => $data['away_team_logo'] ?? $existing->away_team_logo,
                'league_logo' => $data['league_logo'] ?? $existing->league_logo,
            ]);
            return [0, 1, 0];
        }

        try {
            SportMatch::create(array_merge($data, ['external_id' => $externalId]));
            $this->line(sprintf(
                '   <fg=green>+</> %s vs %s  (%s)',
                $data['home_team'], $data['away_team'], $kickoffAt->format('d.m H:i'),
            ));
            return [1, 0, 0];
        } catch (\Throwable $e) {
            Log::warning('matches:fetch save error', [
                'event' => $event['idEvent'],
                'error' => $e->getMessage(),
            ]);
            return [0, 0, 1];
        }
    }

    private function updateScoreOnly(array $event): bool
    {
        $match = SportMatch::where('external_id', 'sportsdb_' . $event['idEvent'])->first();
        if (! $match) return false;

        $kickoffAt = $this->parseKickoff($event['dateEvent'] ?? null, $event['strTime'] ?? null);
        $status    = $this->mapStatus($event['strStatus'] ?? 'NS', $kickoffAt ?? now());
        $score     = $this->formatScore($event);

        if ($match->status !== $status || $match->score !== $score) {
            $match->update(['status' => $status, 'score' => $score]);
            return true;
        }
        return false;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function fetch(string $url): array
    {
        try {
            $response = Http::timeout($this->timeout)->get($url);
            return $response->ok() ? ($response->json('events') ?? []) : [];
        } catch (\Throwable $e) {
            Log::warning('matches:fetch HTTP error', ['url' => $url, 'error' => $e->getMessage()]);
            return [];
        }
    }

    private function parseKickoff(?string $date, ?string $time): ?Carbon
    {
        if (! $date) return null;
        try {
            return Carbon::parse("{$date} " . ($time ?: '00:00:00'), 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    private function mapStatus(string $apiStatus, Carbon $kickoff): string
    {
        return match (strtoupper(trim($apiStatus))) {
            'LIVE', 'IN PROGRESS', '1H', '2H', 'HT', 'ET', 'PEN' => 'live',
            'FT', 'AET', 'PEN_FT', 'FINISHED', 'FT_PEN'           => 'finished',
            'POSTP', 'POSTPONED'                                    => 'postponed',
            'CANCL', 'CANCELLED', 'ABD'                            => 'cancelled',
            default                                                 => 'scheduled',
        };
    }

    private function formatScore(array $event): ?string
    {
        $home = $event['intHomeScore'] ?? null;
        $away = $event['intAwayScore'] ?? null;
        if ($home === null || $away === null) return null;
        return "{$home} - {$away}";
    }
}
