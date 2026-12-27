<?php

namespace App\Console\Commands;

use App\Http\Controllers\HomeController;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Providers\ComputedProvider;
use App\Services\SportsData\SportsDataManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turnir jadvalini loyihaning O'Z `matches` jadvalidan hisoblaydi (ComputedProvider).
 *
 * Ikki vazifasi bor:
 *   a) tashqi manbasi umuman yo'q ligalar uchun jadval yasash;
 *   b) ESPN BERMAYDIGAN `form` ("WWDLW") ustunini to'ldirish.
 *
 * ──────────────────────── XULQ (ANIQ SHARTNOMA) ────────────────────────
 *
 * SUKUT BO'YICHA — "TO'LDIRISH REJIMI" (--force YO'Q):
 *   • Mavjud qator (manbasi ESPN bo'lsa ham) USTIDAN YOZILMAYDI.
 *     Faqat `form` ustuni bo'sh bo'lsa to'ldiriladi; `source` o'zgarmaydi
 *     (ya'ni qator "espn" bo'lib qolaveradi — statistikasi o'shanikidan).
 *   • Bazada umuman yo'q jamoa uchun TO'LIQ yangi qator qo'shiladi,
 *     `source = 'computed'`.
 *
 * --force BILAN — "QAYTA YOZISH REJIMI":
 *   • Mavjud qatorning o'yin statistikasi (played, won, drawn, lost,
 *     goals_for, goals_against, goal_diff, points, form) hisoblangan qiymat
 *     bilan ALMASHTIRILADI, `source = 'computed'` bo'ladi.
 *   • `note` (promotion/relegation zonasi) HECH QACHON tegilmaydi — uni faqat
 *     tashqi manba biladi, hisoblash esa null berardi.
 *   • `position` faqat guruhsiz qatorlarda (group = '') qayta yoziladi.
 *     Sabab: ComputedProvider guruhlarni bilmaydi (`matches` jadvalida bunday
 *     ustun yo'q), shuning uchun konferensiyali ligada hisoblangan o'rin
 *     noto'g'ri bo'lardi.
 *
 * QATORNI TOPISH — team_id BO'YICHA, `group` E'TIBORGA OLINMAYDI.
 *   ComputedProvider doim `group = ''` qaytaradi. Agar qatorni to'liq unique
 *   kalit (league, season, group, team_id) bo'yicha izlaganimizda, ESPN
 *   "Eastern Conference" guruhiga yozgan jamoa topilmay, yonига group=''
 *   bilan DUBLIKAT qator qo'shilardi va sahifada jamoa ikki marta chiqardi.
 *   Shuning uchun moslik team_id bo'yicha qidiriladi; bir jamoaning bir
 *   nechta qatori bo'lsa — hammasi yangilanadi.
 *
 * HECH NARSA O'CHIRMAYDI. Hisoblangan jadval tashqi manbadagidan ko'ra
 * kambag'alroq (masalan, hali o'yin o'ynamagan jamoa umuman chiqmaydi),
 * shuning uchun "ortiqcha" qatorlarni tozalash xavfli bo'lardi.
 *
 * CACHE KALITLARI — SyncStandingsCommand bilan BIR XIL:
 *   standings.index, standings.{league_slug}.{season}
 */
class ComputeStandingsCommand extends Command
{
    protected $signature = 'standings:compute
                            {--league= : Faqat bitta liga — slug yoki id}
                            {--season= : Mavsum (masalan 2026-2027); berilmasa liganing joriy mavsumi}
                            {--force : Mavjud qatorlarni hisoblangan qiymat bilan to\'liq qayta yozadi}';

    protected $description = 'Turnir jadvalini o\'z matches jadvalidan hisoblaydi (form ustunini ham to\'ldiradi)';

    /** --force rejimida almashtiriladigan statistika ustunlari. */
    private const STAT_COLUMNS = [
        'played', 'won', 'drawn', 'lost', 'ot_lost',
        'goals_for', 'goals_against', 'goal_diff', 'points',
    ];

    public function handle(SportsDataManager $manager): int
    {
        try {
            // Ataylab forLeague() EMAS: bu buyruqning butun maqsadi aynan
            // hisoblangan jadval, liga provideri nima bo'lishidan qat'i nazar.
            $provider = $manager->driver(ComputedProvider::NAME);
        } catch (Throwable $e) {
            Log::error('standings:compute — computed driver qurilmadi', [
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            $this->error("Hisoblovchi driver ishga tushmadi: {$e->getMessage()}");

            return self::FAILURE;
        }

        $leagues = $this->resolveLeagues();

        if ($leagues === null) {
            return self::FAILURE;
        }

        if ($leagues->isEmpty()) {
            $this->info('Hisoblash uchun liga topilmadi.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');

        $this->info(
            "Jadval hisoblanmoqda: {$leagues->count()} ta liga"
            .($force ? ' (--force: mavjud qatorlar qayta yoziladi)' : ' (to\'ldirish rejimi)')
        );

        $ok = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($leagues as $league) {
            try {
                if ($this->computeLeague($provider, $manager, $league, $force)) {
                    $ok++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $failed++;

                Log::error('standings:compute — liga hisoblanmadi', [
                    'league_id' => $league->getKey(),
                    'league' => $league->slug,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);

                $this->error("  ✖ {$league->name}: {$e->getMessage()}");
            }
        }

        if ($ok > 0) {
            Cache::forget(SyncStandingsCommand::CACHE_KEY_INDEX);

            // Bosh sahifadagi mini-jadval — `standings:sync` dagi bilan bir xil
            // sabab: bu buyruq ham `upsert()` ishlatadi, upsert esa model
            // hodisasini otmaydi, ya'ni observer ishga tushmaydi.
            // Ayniqsa muhim: `form` ustunini FAQAT shu buyruq to'ldiradi,
            // ya'ni tozalamasak vidjetda forma 5 daqiqa bo'sh turardi.
            Cache::forget(HomeController::CACHE_KEY_STANDINGS);
        }

        $this->newLine();
        $this->info("Natija: {$ok} yangilandi  |  {$skipped} o'tkazildi  |  {$failed} xato");

        return $failed > 0 && $ok === 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── liga tanlash ──────────────────────────── */

    /**
     * @return Collection<int, League>|null null — --league berilgan, lekin topilmadi
     */
    protected function resolveLeagues(): ?Collection
    {
        if ($needle = $this->option('league')) {
            $needle = (string) $needle;

            $league = League::query()
                ->where('slug', $needle)
                ->when(ctype_digit($needle), fn (Builder $q) => $q->orWhere('id', (int) $needle))
                ->first();

            if (! $league) {
                $this->error("Liga topilmadi: {$needle}");

                return null;
            }

            return collect([$league]);
        }

        return League::query()
            ->active()
            ->withStandings()
            ->orderBy('sort_order')
            ->get();
    }

    /* ─────────────────────────── bitta liga ────────────────────────────── */

    /**
     * @return bool true — kamida bitta qator o'zgardi, false — o'zgarish yo'q
     *
     * @throws Throwable
     */
    protected function computeLeague(
        SportsDataProvider $provider,
        SportsDataManager $manager,
        League $league,
        bool $force,
    ): bool {
        $season = (string) ($this->option('season') ?: $manager->seasonFor($league));

        /** @var Collection<int, StandingRow> $rows */
        $rows = $provider->standings($league, $season);

        if ($rows->isEmpty()) {
            $this->line("  ○ {$league->name} ({$season}): hisoblash uchun tugagan o'yin yo'q");

            return false;
        }

        // Mavjud qatorlar team_id bo'yicha guruhlanadi (yuqoridagi docblock'ga qarang)
        $existing = DB::table('standings')
            ->where('league_id', $league->getKey())
            ->where('season', $season)
            ->get(['id', 'group', 'team_id', 'form'])
            ->groupBy(fn (object $row) => (int) $row->team_id);

        $now = now();
        $updates = [];   // [id => [ustun => qiymat]]
        $inserts = [];
        $positionSkips = 0;

        foreach ($rows as $row) {
            $teamId = $this->resolveTeamId($row, $league);

            if (! $teamId) {
                // Hisoblangan qatorlar FK'dan keladi, shuning uchun bu deyarli
                // bo'lmaydigan holat — baribir jimgina o'tib ketmaymiz
                Log::warning('standings:compute — jamoa aniqlanmadi', [
                    'league_id' => $league->getKey(),
                    'league' => $league->slug,
                    'season' => $season,
                    'external_team_id' => $row->externalTeamId,
                    'team_name' => $row->teamName,
                ]);

                continue;
            }

            $current = $existing->get($teamId);

            if ($current === null || $current->isEmpty()) {
                $inserts[$teamId] ??= [
                    'league_id' => $league->getKey(),
                    'team_id' => $teamId,
                    'season' => $season,
                    'group' => '',
                    'position' => max(0, $row->position),
                    'played' => max(0, $row->played),
                    'won' => max(0, $row->won),
                    'drawn' => max(0, $row->drawn),
                    'lost' => max(0, $row->lost),
                    'ot_lost' => max(0, $row->otLost),
                    'goals_for' => $row->goalsFor,
                    'goals_against' => $row->goalsAgainst,
                    'goal_diff' => $row->goalDiff,
                    'points' => $row->points,
                    'form' => $row->form,
                    'note' => null,
                    'source' => ComputedProvider::NAME,
                    'synced_at' => $now,
                ];

                continue;
            }

            foreach ($current as $db) {
                $patch = $this->buildPatch($row, $db, $force, $positionSkips);

                if ($patch !== []) {
                    $updates[(int) $db->id] = $patch + ['synced_at' => $now];
                }
            }
        }

        if ($updates === [] && $inserts === []) {
            $this->line("  ○ {$league->name} ({$season}): o'zgarish yo'q");

            return false;
        }

        DB::transaction(function () use ($updates, $inserts) {
            foreach ($updates as $id => $patch) {
                Standing::query()->whereKey($id)->update($patch);
            }

            if ($inserts !== []) {
                Standing::upsert(
                    array_values($inserts),
                    ['league_id', 'season', 'group', 'team_id'],
                    [
                        'position', 'played', 'won', 'drawn', 'lost', 'ot_lost',
                        'goals_for', 'goals_against', 'goal_diff', 'points',
                        'form', 'source', 'synced_at',
                    ],
                );
            }
        });

        Cache::forget(SyncStandingsCommand::cacheKey($league->slug, $season));

        $parts = [];
        if ($inserts !== []) {
            $parts[] = count($inserts).' yangi';
        }
        if ($updates !== []) {
            $parts[] = count($updates).' yangilandi';
        }
        if ($positionSkips > 0) {
            $parts[] = "{$positionSkips} ta o'rin tegilmadi (guruhli)";
        }

        $this->line("  ✔ <fg=green>{$league->name}</> ({$season}): ".implode(', ', $parts));

        return true;
    }

    /**
     * Bitta mavjud qator uchun o'zgartiriladigan ustunlar.
     *
     * To'ldirish rejimida FAQAT bo'sh `form` to'ldiriladi — boshqa hech narsa.
     *
     * @param  object{id: int, group: string, form: ?string}  $db
     * @return array<string, mixed> bo'sh bo'lsa — yangilash shart emas
     */
    protected function buildPatch(StandingRow $row, object $db, bool $force, int &$positionSkips): array
    {
        if (! $force) {
            // ESPN form bermaydi → bo'sh bo'lsa hisoblanganini qo'yamiz.
            // Allaqachon to'ldirilgan bo'lsa tegmaymiz: tashqi manbaniki aniqroq.
            if (blank($db->form) && filled($row->form)) {
                return ['form' => mb_substr($row->form, 0, 10)];
            }

            return [];
        }

        $patch = [
            'played' => max(0, $row->played),
            'won' => max(0, $row->won),
            'drawn' => max(0, $row->drawn),
            'lost' => max(0, $row->lost),
            'ot_lost' => max(0, $row->otLost),
            'goals_for' => $row->goalsFor,
            'goals_against' => $row->goalsAgainst,
            'goal_diff' => $row->goalDiff,
            'points' => $row->points,
            'form' => filled($row->form) ? mb_substr($row->form, 0, 10) : $db->form,
            'source' => ComputedProvider::NAME,
        ];

        // Guruhli qatorda hisoblangan o'rin ishonchsiz (docblock'ga qarang)
        if (((string) $db->group) === '') {
            $patch['position'] = max(0, $row->position);
        } else {
            $positionSkips++;
        }

        return $patch;
    }

    /**
     * Hisoblangan qator uchun `teams.id`.
     *
     * ComputedProvider jamoalarni FK orqali oladi, shuning uchun kalit odatda
     * "local:{id}" yoki jamoaning `external_id` qiymati bo'ladi. Bu buyruq
     * jamoa YARATMAYDI — hisoblash manbai allaqachon `teams` jadvali.
     */
    protected function resolveTeamId(StandingRow $row, League $league): ?int
    {
        $external = trim($row->externalTeamId);

        if (str_starts_with($external, 'local:')) {
            return (int) substr($external, 6) ?: null;
        }

        if ($external !== '') {
            $id = Team::query()->where('external_id', $external)->value('id');

            if ($id) {
                return (int) $id;
            }
        }

        $name = trim($row->teamName);

        return $name === ''
            ? null
            : Team::matchByName($name, $league->sports_category_id)?->getKey();
    }
}
