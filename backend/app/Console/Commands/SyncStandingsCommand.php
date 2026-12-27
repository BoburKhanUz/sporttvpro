<?php

namespace App\Console\Commands;

use App\Http\Controllers\HomeController;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Services\Monitoring\AlertService;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\SeasonMismatchException;
use App\Services\SportsData\SportsDataManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turnir jadvalini TASHQI MANBADAN tortib olib `standings` jadvaliga yozadi.
 *
 * Qaysi manbadan kelishini bu buyruq BILMAYDI — SportsDataManager `leagues.provider`
 * ustuniga qarab driverni o'zi tanlaydi. 'computed' zaxirasi haqida 5-bandga qarang.
 *
 * MUHIM XULQLAR (ataylab shunday):
 *
 *  1) FORMA USTUNI HECH QACHON NULL BILAN USTIDAN YOZILMAYDI.
 *     ESPN `form` ni ko'p ligada bermaydi (null keladi). Agar uni shundayligicha
 *     yozsak, `standings:compute` to'ldirgan "WWDLW" har soatda o'chib ketardi.
 *     Shuning uchun upsert'dan oldin bazadagi mavjud forma o'qiladi va provider
 *     null bersa — eski qiymat saqlanadi.
 *
 *  2) BO'SH JAVOB — "jadval bo'shadi" DEGANI EMAS.
 *     Provider bo'sh Collection qaytarsa liga O'TKAZIB YUBORILADI (skipped),
 *     bazadagi haqiqiy jadval tegilmaydi.
 *
 *  3) ESKI QATORLARNI TOZALASH EHTIYOTKOR.
 *     Guruh nomi o'zgarsa (ESPN "" → "Group A") eski qatorlar jadvalda
 *     dublikat bo'lib ko'rinadi, shuning uchun payload'da yo'q qatorlar
 *     o'chiriladi — LEKIN faqat javob to'liq ko'rinsa (yangi qatorlar soni
 *     bazadagidan kam bo'lmasa). Javob qisqargan bo'lsa (ehtimol qisman
 *     javob) hech narsa o'chirilmaydi, faqat ogohlantirish yoziladi.
 *
 *  4) BITTA LIGANING YIQILISHI QOLGANINI TO'XTATMAYDI.
 *     Har bir nosozlik Log::error ga tushadi. FAILURE faqat kamida bitta xato
 *     bo'lib, BIRORTA ham liga muvaffaqiyatli yozilmaganda qaytariladi.
 *     ("Skipped" nosozlik emas — tashqi manba haqiqatan bo'sh bo'lishi mumkin.)
 *
 *  5) ZAXIRA HISOB ISHONCHLI JADVALNI ALMASHTIRMAYDI.
 *     Manba yiqilsa va bazada undan olingan jadval bo'lsa — o'sha turaveradi,
 *     liga "xato" deb hisoblanadi. 'computed' faqat jadval umuman yo'q bo'lsa.
 *
 *  6) BOSHQA MAVSUM JADVALI YOZILMAYDI — admin ogohlantiriladi.
 *
 * CACHE KALITLARI (StandingsController ham AYNAN shularni ishlatadi):
 *   standings.index                      — ligalar ro'yxati sahifasi
 *   standings.{league_slug}.{season}     — bitta liganing jadvali
 */
class SyncStandingsCommand extends Command
{
    protected $signature = 'standings:sync
                            {--league= : Faqat bitta liga — slug yoki id}
                            {--season= : Mavsum (masalan 2026-2027); berilmasa liganing joriy mavsumi}
                            {--priority : Faqat bugun o\'yini bor ligalar}';

    protected $description = 'Turnir jadvalini tashqi manbadan tortib standings jadvaliga yozadi';

    /** Ligalar ro'yxati sahifasining cache kaliti. */
    public const CACHE_KEY_INDEX = 'standings.index';

    /** Bir upsert so'rovida yuboriladigan qatorlar soni. */
    private const UPSERT_CHUNK = 200;

    /** Yangi yaratilgan jamoalar soni (hisobot uchun). */
    private int $createdTeams = 0;

    /** Jamoasi aniqlanmagani uchun tashlab ketilgan qatorlar soni. */
    private int $unmatchedRows = 0;

    /**
     * Bitta liganing jadval cache kaliti.
     *
     * StandingsController SHU formatdan foydalanadi — o'zgartirilsa ikkala
     * joyda birga o'zgarishi kerak.
     */
    public static function cacheKey(string $leagueSlug, string $season): string
    {
        return "standings.{$leagueSlug}.{$season}";
    }

    public function handle(SportsDataManager $manager): int
    {
        $leagues = $this->resolveLeagues();

        if ($leagues === null) {
            return self::FAILURE;
        }

        if ($leagues->isEmpty()) {
            $this->info('Sinxronlash uchun liga topilmadi.');

            return self::SUCCESS;
        }

        $this->info("Jadval sinxronlanmoqda: {$leagues->count()} ta liga...");

        $ok = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($leagues as $league) {
            try {
                if ($this->syncLeague($manager, $league)) {
                    $ok++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $failed++;

                // Xatoni YUTMAYMIZ — oldingi pipeline aynan shu sababli oylab
                // jimgina bo'sh ishlagan edi
                Log::error('standings:sync — liga sinxronlanmadi', [
                    'league_id' => $league->getKey(),
                    'league' => $league->slug,
                    'provider' => $league->provider,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);

                $this->error("  ✖ {$league->name}: {$e->getMessage()}");
            }
        }

        if ($ok > 0) {
            Cache::forget(self::CACHE_KEY_INDEX);

            // Bosh sahifadagi mini-jadval. SitemapCacheObserver buni Standing
            // modeli hodisalarida tozalaydi, LEKIN bu yerda `upsert()`
            // ishlatiladi va upsert MODEL HODISASINI UMUMAN OTMAYDI — demak
            // observer'ga tayanib bo'lmaydi, kalitni o'zimiz tozalaymiz.
            Cache::forget(HomeController::CACHE_KEY_STANDINGS);
        }

        $this->newLine();
        $this->info("Natija: {$ok} yozildi  |  {$skipped} o'tkazildi  |  {$failed} xato");

        if ($this->createdTeams > 0) {
            $this->line("  Yangi jamoa yaratildi: {$this->createdTeams}");
        }

        if ($this->unmatchedRows > 0) {
            $this->warn("  Jamoasi aniqlanmagan qator: {$this->unmatchedRows} (loglarga qarang)");
        }

        // Kamida bitta xato bo'lib, hech narsa yozilmagan bo'lsa — bu nosozlik
        return $failed > 0 && $ok === 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── liga tanlash ──────────────────────────── */

    /**
     * Sinxronlanadigan ligalar.
     *
     * @return Collection<int, League>|null null — --league berilgan, lekin topilmadi
     */
    protected function resolveLeagues(): ?Collection
    {
        $query = League::query()->active()->withStandings()->orderBy('sort_order');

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

            // --league bilan is_active/has_standings filtri ATAYLAB qo'llanmaydi:
            // yangi liganing jadvalini qo'lda bir marta tortish mumkin bo'lsin
            return collect([$league]);
        }

        if ($this->option('priority')) {
            // Bugun o'yini bor ligalar — jonli kunlarda jadval tez eskiradi
            $query->whereHas('matches', fn (Builder $q) => $q->today());
        }

        return $query->get();
    }

    /* ─────────────────────────── bitta liga ────────────────────────────── */

    /**
     * Bitta liganing jadvalini yozadi.
     *
     * @return bool true — yozildi, false — o'tkazib yuborildi (bo'sh javob)
     *
     * @throws Throwable Provider xatosi yoki DB xatosi — yuqorida ushlanadi
     */
    protected function syncLeague(SportsDataManager $manager, League $league): bool
    {
        $season = (string) ($this->option('season') ?: $manager->seasonFor($league));

        // Bazadagi mavjud qatorlar: forma saqlab qolish, eskilarini tozalash va
        // ishonchli jadval bor-yo'qligini bilish uchun
        $existing = $this->existingRows($league, $season);

        // Tashqi manbadan olingan jadval bor bo'lsa, zaxira hisob UNGA TEGMAYDI:
        // bizda mavsumning hamma o'yini yo'q, ya'ni hisoblangan jadval 18 o'yinli
        // peshqadamni "1 o'yin, 0 ochko" qilib qo'yardi. Eski to'g'ri jadval
        // yangi noto'g'risidan yaxshi. Zaxira faqat bo'sh joyni to'ldiradi.
        $hasTrusted = $existing->contains(
            fn (object $row) => filled($row->source) && $row->source !== $manager->getFallbackDriver(),
        );

        try {
            ['rows' => $rows, 'source' => $source] = $manager->standingsWithSource(
                $league,
                $season,
                allowFallback: ! $hasTrusted,
            );
        } catch (SeasonMismatchException $e) {
            $this->reportSeasonMismatch($league, $e, $season === $manager->seasonFor($league));

            return false;
        }

        if ($rows->isEmpty()) {
            // Bo'sh javobni "jadval bo'shadi" deb TUSHUNMAYMIZ — bazani tegmaymiz
            $this->warn("  ○ {$league->name} ({$season}): manba bo'sh javob qaytardi, o'tkazildi");

            Log::warning('standings:sync — provider bo\'sh jadval qaytardi', [
                'league_id' => $league->getKey(),
                'league' => $league->slug,
                'season' => $season,
                'provider' => $league->provider,
            ]);

            return false;
        }

        // Provider ba'zan bir jamoani ikki marta qaytaradi (ESPN guruh dublikati)
        $rows = $rows->keyBy(fn (StandingRow $row) => $row->uniqueKey())->values();

        $now = now();

        $payload = [];

        foreach ($rows as $row) {
            $team = $this->resolveTeam($row, $league);

            if (! $team) {
                $this->unmatchedRows++;

                Log::warning('standings:sync — jamoa aniqlanmadi, qator tashlab ketildi', [
                    'league_id' => $league->getKey(),
                    'league' => $league->slug,
                    'season' => $season,
                    'external_team_id' => $row->externalTeamId,
                    'team_name' => $row->teamName,
                ]);

                continue;
            }

            $group = $this->clip($row->group, 50) ?? '';
            $key = $group.'|'.$team->getKey();

            // Ikki xil tashqi id bitta jamoaga moslashishi mumkin — Postgres
            // bitta upsert ichida bir qatorni ikki marta yangilashga ruxsat
            // bermaydi, shuning uchun bu yerda ham dedupe qilamiz
            if (isset($payload[$key])) {
                continue;
            }

            $payload[$key] = [
                'league_id' => $league->getKey(),
                'team_id' => $team->getKey(),
                'season' => $season,
                'group' => $group,
                'position' => $this->positive($row->position),
                'played' => $this->positive($row->played),
                'won' => $this->positive($row->won),
                'drawn' => $this->positive($row->drawn),
                'lost' => $this->positive($row->lost),
                'ot_lost' => $this->positive($row->otLost),
                'goals_for' => $row->goalsFor,
                'goals_against' => $row->goalsAgainst,
                'goal_diff' => $row->goalDiff,
                'points' => $row->points,
                // Provider forma bermasa — bazadagi qiymat saqlanadi
                'form' => $this->clip($row->form, 10) ?? ($existing[$key]->form ?? null),
                'note' => $this->clip($row->note, 255),
                'source' => $source,
                'synced_at' => $now,
            ];
        }

        if ($payload === []) {
            $this->warn("  ○ {$league->name} ({$season}): birorta qator jamoaga bog'lanmadi, o'tkazildi");

            return false;
        }

        $stale = $this->staleIds($existing, array_keys($payload), $league, $season);

        DB::transaction(function () use ($payload, $stale) {
            foreach (array_chunk(array_values($payload), self::UPSERT_CHUNK) as $chunk) {
                Standing::upsert(
                    $chunk,
                    ['league_id', 'season', 'group', 'team_id'],
                    [
                        'position', 'played', 'won', 'drawn', 'lost', 'ot_lost',
                        'goals_for', 'goals_against', 'goal_diff', 'points',
                        'form', 'note', 'source', 'synced_at',
                    ],
                );
            }

            if ($stale !== []) {
                Standing::whereIn('id', $stale)->delete();
            }
        });

        Cache::forget(self::cacheKey($league->slug, $season));

        $count = count($payload);
        $staleNote = $stale === [] ? '' : ', '.count($stale).' ta eski qator o\'chirildi';
        $this->line("  ✔ <fg=green>{$league->name}</> ({$season}): {$count} qator [{$source}]{$staleNote}");

        return true;
    }

    /**
     * Manba boshqa mavsumni bergan holat: bazaga tegilmaydi.
     *
     * Mavsum AVTOMATIK almashtirilmaydi, chunki ESPN yangi mavsumga birinchi
     * o'yindan ancha oldin o'tadi — sayt yozda bo'm-bo'sh jadval ko'rsatardi.
     * Qachon almashtirishni admin hal qiladi (/admin/leagues).
     */
    protected function reportSeasonMismatch(League $league, SeasonMismatchException $e, bool $isCurrent): void
    {
        $this->warn("  ○ {$league->name}: {$e->getMessage()}, o'tkazildi");

        Log::warning('standings:sync — manba boshqa mavsumni qaytardi, jadval saqlab qolindi', [
            'league_id' => $league->getKey(),
            'league' => $league->slug,
            ...$e->context(),
        ]);

        if (! $isCurrent || ! $e->sourceIsNewer()) {
            return;
        }

        // Buyruq soatiga bir necha marta ishlaydi, mavsum almashishi esa
        // shoshilinch emas — kuniga bitta xabar yetadi. Shu kalit admin
        // ro'yxatida ham ko'rsatiladi.
        if (Cache::add($league->newSeasonCacheKey(), $e->actual, now()->addDay())) {
            app(AlertService::class)->send(
                key: "standings.new-season.{$league->getKey()}",
                title: "Yangi mavsum: {$league->name} — {$e->actual}",
                body: "Saytda hali {$e->expected}. Admin panel → Ligalar bo'limida mavsumni almashtiring.",
            );
        }
    }

    /**
     * Shu liga+mavsumdagi mavjud qatorlar, kaliti "group|team_id".
     *
     * Eloquent emas, DB::table — bizga faqat bir necha ustun kerak va bu yerda
     * modelni to'liq yuklash bekor xarajat.
     *
     * @return Collection<string, object{id: int, group: string, team_id: int, form: ?string, source: ?string}>
     */
    protected function existingRows(League $league, string $season): Collection
    {
        return DB::table('standings')
            ->where('league_id', $league->getKey())
            ->where('season', $season)
            ->get(['id', 'group', 'team_id', 'form', 'source'])
            ->keyBy(fn (object $row) => ((string) $row->group).'|'.$row->team_id);
    }

    /**
     * Yangi payload'da yo'q qolgan eski qatorlarning id'lari.
     *
     * TOZALASH FAQAT ISHONCHLI JAVOBDA: yangi qatorlar soni bazadagidan kam
     * bo'lsa, bu ehtimol qisman javob (provider yarmini bergan) — bunday
     * holatda hech narsa o'chirilmaydi, faqat log yoziladi.
     *
     * @param  Collection<string, object>  $existing
     * @param  list<string>  $keys  payload kalitlari
     * @return list<int>
     */
    protected function staleIds(Collection $existing, array $keys, League $league, string $season): array
    {
        $stale = $existing->except($keys);

        if ($stale->isEmpty()) {
            return [];
        }

        if (count($keys) < $existing->count()) {
            Log::warning('standings:sync — javob bazadagidan qisqa, eski qatorlar saqlab qolindi', [
                'league_id' => $league->getKey(),
                'league' => $league->slug,
                'season' => $season,
                'incoming' => count($keys),
                'existing' => $existing->count(),
            ]);

            $this->warn("  ! {$league->name} ({$season}): javob qisqargan (".count($keys).' < '.$existing->count().'), eski qatorlar saqlandi');

            return [];
        }

        return $stale->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /* ──────────────────────────── jamoalar ─────────────────────────────── */

    /**
     * StandingRow uchun `teams` yozuvi — topiladi yoki yaratiladi.
     *
     * Qidirish tartibi:
     *   1. "local:{id}" (ComputedProvider formati) — to'g'ridan-to'g'ri id
     *   2. external_id bo'yicha aniq moslik
     *   3. Team::matchByName() — nom/alias/normallashtirilgan taqqoslash
     *   4. yangi jamoa yaratish
     */
    protected function resolveTeam(StandingRow $row, League $league): ?Team
    {
        $external = trim($row->externalTeamId);
        $name = trim(preg_replace('/\s+/u', ' ', $row->teamName) ?? '');

        // 1) ComputedProvider tashqi id bo'lmaganda "local:{id}" beradi
        if (str_starts_with($external, 'local:')) {
            $local = Team::find((int) substr($external, 6));

            if ($local) {
                $this->refreshTeam($local, $row);

                return $local;
            }

            // Jamoa o'chirilgan — tashqi id sifatida yozib qo'yish ma'nosiz
            $external = '';
        }

        // 2) Tashqi id — eng ishonchli kalit
        if ($external !== '') {
            $team = Team::query()->where('external_id', $external)->first();

            if ($team) {
                $this->refreshTeam($team, $row);

                return $team;
            }
        }

        // 3) Nom bo'yicha — "Arsenal" / "Arsenal FC" muammosini Team hal qiladi
        if ($name !== '') {
            $team = Team::matchByName($name, $league->sports_category_id);

            if ($team) {
                $this->refreshTeam($team, $row, $external);

                return $team;
            }
        }

        if ($name === '') {
            return null;
        }

        // 4) Yangi jamoa. updateOrCreate emas, create — chunki yuqorida
        // external_id bo'yicha allaqachon qidirdik; `creating` hook slug yasaydi.
        $this->createdTeams++;

        return Team::create([
            'external_id' => $external !== '' ? $external : null,
            'sports_category_id' => $league->sports_category_id,
            'name' => $name,
            'logo' => $row->teamLogo ?: $this->knownLogo($row),
        ]);
    }

    /**
     * Mavjud jamoani jadval qatoridagi ma'lumot bilan yangilaydi.
     *
     * LOGOTIP EHTIYOTKOR YANGILANADI: admin qo'lda yuklagan fayl yo'li
     * ("teams/arsenal.png") provider URL'i bilan ustidan YOZILMAYDI. Faqat
     * logo umuman bo'lmasa yoki avvalgi qiymat ham tashqi http URL bo'lsa
     * yangilanadi.
     *
     * @param  string|null  $external  Nom bo'yicha topilganda tashqi id ni bog'lab qo'yish uchun
     */
    protected function refreshTeam(Team $team, StandingRow $row, ?string $external = null): void
    {
        if (filled($external) && blank($team->external_id)) {
            $team->external_id = $external;
        }

        $logo = $row->teamLogo;

        if (filled($logo) && $logo !== $team->logo
            && (blank($team->logo) || str_starts_with((string) $team->logo, 'http'))) {
            $team->logo = $logo;
        }

        // Manba logo bermasa — tekshirilgan ro'yxatdan, lekin faqat bo'sh joyga
        if (blank($team->logo)) {
            $team->logo = $this->knownLogo($row);
        }

        if ($team->isDirty()) {
            $team->save();
        }
    }

    /** config/team_logos.php dagi logo yoki null. */
    protected function knownLogo(StandingRow $row): ?string
    {
        // config('team_logos.X') emas: kalitda nuqta bo'lsa jimgina topilmasdi
        return config('team_logos')[trim($row->externalTeamId)] ?? null;
    }

    /* ──────────────────────────── yordamchilar ─────────────────────────── */

    /**
     * Matnni ustun uzunligiga moslaydi (form 10, group 50, note 255).
     * Bo'sh satr null'ga aylanadi — `group` dan tashqari (uni chaqiruvchi ?? '' qiladi).
     */
    protected function clip(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    /** unsignedSmallInteger ustunlari manfiy qiymatni qabul qilmaydi. */
    protected function positive(int $value): int
    {
        return max(0, $value);
    }
}
