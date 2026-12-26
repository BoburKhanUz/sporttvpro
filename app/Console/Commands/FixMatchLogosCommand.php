<?php

namespace App\Console\Commands;

use App\Models\SportMatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * @deprecated Faqat ESKI TheSportsDB yozuvlari uchun qoldirilgan.
 *
 * `matches:fetch` endi ESPN provider qatlami orqali logotiplarni o'zi
 * to'ldiradi, shuning uchun yangi yozuvlar uchun bu buyruq kerak emas.
 * Qolaversa TheSportsDB bepul tarifi kesilgan — bu yerdagi so'rovlar
 * ham ishlamasligi mumkin.
 */
class FixMatchLogosCommand extends Command
{
    protected $signature = 'matches:fix-logos
                            {--all : Logo bor matchlarni ham yangilash}';

    protected $description = '[ESKIRGAN] Eski TheSportsDB yozuvlariga badge URL topib saqlaydi';

    public function handle(): int
    {
        $this->warn('Bu buyruq ESKIRGAN: matches:fetch logotiplarni ESPN dan o\'zi to\'ldiradi.');

        // FAQAT eski TheSportsDB yozuvlari. ESPN yozuvlarining external_id si
        // "espn:401878737" ko'rinishida — undan sportsdb prefiksini olib
        // tashlab bo'lmaydi va natijada yaroqsiz id bilan so'rov ketardi.
        $query = SportMatch::whereNotNull('external_id')
            // '_' ESCAPE qilinmaydi: '\_' Postgres'da ishlaydi, SQLite'da esa
            // hech narsa topmaydi. Boshqa prefikslar baribir to'qnashmaydi.
            ->where('external_id', 'like', 'sportsdb%');

        if (! $this->option('all')) {
            $query->where(fn ($q) => $q->whereNull('home_team_logo')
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
                // Bazani config dan olamiz — kalit "3" BUTUNLAY O'CHIRILGAN,
                // hardcode qilingani uchun bu buyruq jimgina yiqilardi.
                $base = rtrim((string) config('match_sources.api_base'), '/');

                $response = Http::timeout(10)
                    ->get("{$base}/lookupevent.php?id={$eventId}");

                $event = ($response->json('events') ?? [])[0] ?? null;

                if (! $event) {
                    $this->line("  <fg=gray>— #{$match->id} {$match->home_team}: event topilmadi</fg=gray>");

                    continue;
                }

                $homeBadge = $event['strHomeTeamBadge'] ?: null;
                $awayBadge = $event['strAwayTeamBadge'] ?: null;
                $leagueBadge = $event['strLeagueBadge'] ?: null;

                if (! $homeBadge && ! $awayBadge && ! $leagueBadge) {
                    $this->line("  <fg=gray>— #{$match->id} {$match->home_team}: badge yo'q</fg=gray>");

                    continue;
                }

                // Admin qulflagan jamoa/liga logosi bosilmaydi: manba badge'i
                // admin almashtirgan ESKI jamoaniki bo'lardi.
                $match->update(array_filter([
                    'home_team_logo' => $homeBadge ?? $match->home_team_logo,
                    'away_team_logo' => $awayBadge ?? $match->away_team_logo,
                    'league_logo' => $leagueBadge ?? $match->league_logo,
                ], fn (string $column) => ! $match->isImportLocked($column), ARRAY_FILTER_USE_KEY));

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
