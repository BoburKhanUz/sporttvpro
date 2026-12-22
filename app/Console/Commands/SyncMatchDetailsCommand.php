<?php

namespace App\Console\Commands;

use App\Models\MatchDetail;
use App\Models\SportMatch;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\SportsDataManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * O'yin tafsilotlarini (sostav, forma, H2H, voqealar) tortib `match_details`
 * jadvaliga saqlaydi.
 *
 * ──────────────────────── NEGA ALOHIDA BUYRUQ ────────────────────────
 * Tafsilotni sahifa ko'rinishida tortib bo'lmaydi: har bir tashrif tashqi
 * so'rov degani bo'lardi va `PoliteClient` ning daqiqasiga 20 so'rov
 * chegarasi darhol tugardi. Shuning uchun cron tortadi, sahifa esa
 * bazadan o'qiydi.
 *
 * ──────────────────────── QAYSI O'YINLAR ────────────────────────
 * Hammasini emas — bu minglab bekor so'rov bo'lardi. Faqat:
 *   --live     jonli o'yinlar (tez-tez: hisob, voqealar o'zgaradi)
 *   --soon     yaqin N soat ichida boshlanadigan (sostav ~1 soat oldin chiqadi)
 *   sukut      ikkalasi ham
 * Tugagan o'yin tafsiloti o'zgarmaydi, shuning uchun u bir marta olinadi va
 * qayta so'ralmaydi (`--force` bundan mustasno).
 *
 * ──────────────────────── BO'SH JAVOB XATO EMAS ────────────────────────
 * ESPN sostavni o'yindan ~1 soat oldin beradi, `keyEvents` esa faqat o'yin
 * boshlangach paydo bo'ladi. Jonli tekshirilgan (2026-12-22): kelajakdagi
 * o'yinda `rosters[].roster` BO'SH, `broadcasts` ham bo'sh. Bu normal holat —
 * alert qilinmaydi, lekin `synced_at` yangilanadi (qayta-qayta so'ramaslik uchun).
 */
class SyncMatchDetailsCommand extends Command
{
    protected $signature = 'matches:sync-details
                            {--live       : Faqat jonli o\'yinlar}
                            {--soon=      : Necha soat ichida boshlanadiganlar (default: config)}
                            {--match=     : Faqat bitta o\'yin — id yoki slug}
                            {--stale=     : Shuncha daqiqadan eski tafsilotlarni yangilaydi}
                            {--force      : Tugagan o\'yinlarni ham qayta so\'raydi}
                            {--limit=     : Maksimal nechta o\'yin (tashqi so\'rovni cheklash uchun)}';

    protected $description = 'O\'yin tafsilotlarini (sostav, forma, H2H) provider qatlami orqali saqlaydi';

    private int $synced = 0;

    private int $empty = 0;

    private int $skipped = 0;

    private int $failed = 0;

    /** Artisan buyruq nusxasini qayta ishlatadi — holatni tozalaymiz. */
    private function resetState(): void
    {
        $this->synced = 0;
        $this->empty = 0;
        $this->skipped = 0;
        $this->failed = 0;
    }

    public function handle(SportsDataManager $manager): int
    {
        $this->resetState();

        $matches = $this->resolveMatches();

        if ($matches === null) {
            return self::FAILURE;
        }

        if ($matches->isEmpty()) {
            $this->info('Tafsilot yangilash kerak bo\'lgan o\'yin topilmadi.');

            return self::SUCCESS;
        }

        $this->info("{$matches->count()} ta o'yin tafsiloti yangilanmoqda...");

        foreach ($matches as $match) {
            try {
                $this->syncOne($manager, $match);
            } catch (ProviderException|Throwable $e) {
                $this->failed++;

                Log::error('matches:sync-details — tafsilot olinmadi', [
                    'match_id' => $match->getKey(),
                    'external_id' => $match->external_id,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);

                $this->error("  ✖ #{$match->getKey()}: ".Str::limit($e->getMessage(), 140));
            }
        }

        $this->report();

        // Birorta ham muvaffaqiyatli bo'lmasa va xato bo'lgan bo'lsa — FAILURE
        return ($this->synced === 0 && $this->empty === 0 && $this->failed > 0)
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function syncOne(SportsDataManager $manager, SportMatch $match): void
    {
        $data = $manager->matchDetail($match);

        if ($data === null) {
            // Provider bu o'yinni bilmaydi (boshqa manbadan kelgan yoki 404).
            // Bu kutilgan holat — xato emas.
            $this->skipped++;

            return;
        }

        $source = $match->external_source ?: $manager->getDefaultDriver();

        MatchDetail::updateOrCreate(
            ['match_id' => $match->getKey()],
            MatchDetail::columnsFrom($data, $source),
        );

        // Match sahifasi cache'ini tozalaymiz, aks holda yangi tafsilot
        // TTL tugaguncha ko'rinmasdi
        Cache::forget("match.detail.{$match->getKey()}");

        if ($data->isEmpty()) {
            // synced_at baribir yangilandi — qayta-qayta so'ramaslik uchun
            $this->empty++;
            $this->line("  <fg=gray>—</> #{$match->getKey()} {$match->displayHomeTeam()}: bloklar hali bo'sh");

            return;
        }

        $this->synced++;

        $blocks = [];
        $data->hasForm() and $blocks[] = 'forma';
        $data->hasH2h() and $blocks[] = 'H2H';
        $data->hasLineups() and $blocks[] = 'sostav';
        $data->hasEvents() and $blocks[] = 'voqealar';

        $this->line("  <fg=green>✔</> #{$match->getKey()} {$match->displayHomeTeam()}: ".implode(', ', $blocks));
    }

    /** @return Collection<int, SportMatch>|null */
    private function resolveMatches()
    {
        $query = SportMatch::query()
            ->whereNotNull('external_id')
            // displayHomeTeam() relation'ga qaraydi — preventLazyLoading yoqilgan
            ->with(['homeTeam:id,name', 'league:id,slug,provider,provider_code,sports_category_id']);

        if ($id = $this->option('match')) {
            $query->where(fn (Builder $q) => $q->where('id', (int) $id)->orWhere('slug', $id));

            $matches = $query->get();

            if ($matches->isEmpty()) {
                $this->error("O'yin topilmadi: {$id}");

                return null;
            }

            return $matches;
        }

        $live = (bool) $this->option('live');
        $soonHours = (int) ($this->option('soon') ?: config('sports_data.details.soon_hours', 6));

        $query->where(function (Builder $q) use ($live, $soonHours) {
            $q->where('status', 'live');

            if (! $live) {
                $q->orWhere(fn (Builder $sub) => $sub->where('status', 'scheduled')
                    ->whereBetween('kickoff_at', [now()->subHour(), now()->addHours($soonHours)])
                );
            }
        });

        // Tugagan o'yin tafsiloti o'zgarmaydi — bir marta olingach qayta so'ralmaydi
        if (! $this->option('force')) {
            $stale = (int) ($this->option('stale') ?: config('sports_data.details.stale_minutes', 10));

            $query->where(fn (Builder $q) => $q->whereDoesntHave('detail')
                ->orWhereHas('detail', fn (Builder $d) => $d->stale($stale))
            );
        }

        $query->orderBy('kickoff_at');

        if ($limit = (int) $this->option('limit')) {
            $query->limit(max(1, $limit));
        } else {
            // Tashqi so'rovlarni cheklash — PoliteClient daqiqasiga ~20 beradi
            $query->limit((int) config('sports_data.details.max_per_run', 30));
        }

        return $query->get();
    }

    private function report(): void
    {
        $this->newLine();
        $this->table(
            ['Ko\'rsatkich', 'Soni'],
            [
                ['Tafsilot saqlandi', $this->synced],
                ['Bloklar hali bo\'sh', $this->empty],
                ['Provider bilmaydi (o\'tkazildi)', $this->skipped],
                ['Xato', $this->failed],
            ],
        );
    }
}
