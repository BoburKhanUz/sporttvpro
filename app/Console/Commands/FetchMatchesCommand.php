<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * O'yin jadvalini (fixture) va jonli hisobni tashqi manbadan tortib oladi.
 *
 * ──────────────────────── NIMA O'ZGARDI ────────────────────────
 * Ilgari bu buyruq to'g'ridan-to'g'ri TheSportsDB v1 ga HTTP so'rov yuborardi
 * va ligalarni `config/match_sources.php` dan olardi. TheSportsDB'ning bepul
 * kaliti `3` BUTUNLAY O'CHIRILGAN, yangi test kaliti `123` esa qattiq kesilgan
 * (`eventsnextleague` -> 1 ta match). Shuning uchun endi:
 *   • ligalar DB dagi `leagues` jadvalidan olinadi (LeaguesSeeder);
 *   • barcha tashqi murojaat `SportsDataManager` (provider qatlami) orqali —
 *     asosiy driver ESPN, u kalitsiz va to'liq ma'lumot beradi.
 * Manba almashtirilishi endi bu faylga umuman tegmaydi.
 *
 * ──────────────────────── external_id KONVENSIYASI ────────────────────────
 * `FixtureData->externalId` provider prefiksi bilan keladi:
 *   ESPN            -> "espn:401671800"   (EspnProvider::ID_PREFIX)
 *   ComputedProvider -> "local:{match_id}"
 * Eski TheSportsDB yozuvlari esa "sportsdb_{idEvent}" ko'rinishida. Prefikslar
 * turlicha bo'lgani uchun eski va yangi yozuvlar TO'QNASHMAYDI — `matches.external_id`
 * ustuni unique va upsert kaliti sifatida xavfsiz ishlatiladi. `external_source`
 * ustuniga driver nomi ('espn', 'wikipedia', ...) yoziladi.
 *
 * ──────────────────────── MUHIM QOIDALAR ────────────────────────
 * • Mass `update()` ISHLATILMAYDI — faqat Eloquent `save()`. Aks holda
 *   `SitemapCacheObserver` ishga tushmaydi va sitemap/bosh sahifa cache'i
 *   eskirib qoladi (`FinishMatchesCommand` da aynan shu xato bor edi).
 * • Tashqi manba `null` bergan maydon mavjud qiymat USTIDAN YOZILMAYDI
 *   (`standings:sync` dagi `form` bilan bir xil printsip).
 * • Admin qo'lda tahrirlagan (`matches.locked_fields`) ustunga TEGILMAYDI —
 *   har bir yozuv `SportMatch::isImportLocked()` dan o'tadi.
 * • Xato YUTILMAYDI: bitta liga yiqilsa qolgani davom etadi, lekin birorta
 *   ham muvaffaqiyatli bo'lmasa `FAILURE` qaytadi — cron alert bera olsin.
 */
class FetchMatchesCommand extends Command
{
    protected $signature = 'matches:fetch
                            {--league=  : Faqat bitta liga — slug yoki id}
                            {--days=    : Necha kunlik fixture (default: config sports_data.fixtures.default_days)}
                            {--past=0   : Qo\'shimcha ravishda shuncha O\'TGAN kunni ham so\'raydi (form ustuni uchun)}
                            {--scores   : Faqat jonli hisobni yangilaydi (yangi yozuv yaratmaydi)}
                            {--all      : --scores bilan: bugun o\'yini yo\'q ligalarni ham so\'raydi}
                            {--dry-run  : DB ga yozmasdan nima topilishini ko\'rsatadi}';

    protected $description = 'O\'yin jadvali va jonli hisobni provider qatlami orqali tortib oladi';

    private bool $dryRun = false;

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    private int $createdTeams = 0;

    private int $okLeagues = 0;

    private int $failedLeagues = 0;

    /**
     * Buyruq nusxasi Artisan tomonidan QAYTA ISHLATILADI — bitta jarayonda
     * ikkinchi chaqiruvda oldingi holat qolib ketadi va hisobot yolg'on
     * bo'ladi. `teams:backfill` da aynan shu xato jonli sinovda topilgan.
     */
    private function resetState(): void
    {
        $this->dryRun = false;
        $this->created = 0;
        $this->updated = 0;
        $this->skipped = 0;
        $this->createdTeams = 0;
        $this->okLeagues = 0;
        $this->failedLeagues = 0;
    }

    public function handle(SportsDataManager $manager): int
    {
        $this->resetState();
        $this->dryRun = (bool) $this->option('dry-run');

        $leagues = $this->resolveLeagues();

        if ($leagues === null) {
            return self::FAILURE;
        }

        if ($leagues->isEmpty()) {
            $this->warn('Faol liga topilmadi — avval `php artisan db:seed --class=LeaguesSeeder` ni ishlating.');

            return self::FAILURE;
        }

        $live = (bool) $this->option('scores');

        if ($live && ! $this->option('all')) {
            $leagues = $this->leaguesPlayingToday($leagues);

            if ($leagues->isEmpty()) {
                $this->info('Bugun o\'yini bor liga yo\'q — so\'rov yuborilmadi.');

                return self::SUCCESS;
            }
        }

        $this->info(($this->dryRun ? '[DRY-RUN] ' : '')
            .($live ? 'Jonli hisob' : 'O\'yin jadvali')." yangilanmoqda: {$leagues->count()} ta liga...");

        foreach ($leagues as $league) {
            try {
                $count = $live
                    ? $this->syncLive($manager, $league)
                    : $this->syncFixtures($manager, $league);

                $this->okLeagues++;
                $this->line("  <fg=green>✔</> {$league->name}: {$count} ta o'yin");
            } catch (ProviderException|Throwable $e) {
                $this->failedLeagues++;

                // Xatoni YUTMAYMIZ — jimgina [] qaytarish aynan shu pipeline'ni
                // oylab o'lik holatda ushlab turgan edi.
                Log::error('matches:fetch — liga yangilanmadi', [
                    'league' => $league->slug,
                    'provider' => $league->provider,
                    'mode' => $live ? 'live' : 'fixtures',
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);

                $this->error("  ✖ {$league->name}: ".Str::limit($e->getMessage(), 160));
            }
        }

        $this->report();

        return $this->okLeagues === 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── liga tanlash ─────────────────────────── */

    /** @return Collection<int, League>|null null — --league berildi, lekin topilmadi */
    private function resolveLeagues(): ?Collection
    {
        $query = League::query()->active()->orderBy('sort_order');

        if ($filter = $this->option('league')) {
            $query->where(fn ($q) => $q->where('slug', $filter)->orWhere('id', (int) $filter));

            $leagues = $query->get();

            if ($leagues->isEmpty()) {
                $this->error("Liga topilmadi: {$filter}");

                return null;
            }

            return $leagues;
        }

        return $query->get();
    }

    /**
     * Jonli rejimda faqat bugun o'yini bor ligalarni so'raymiz.
     *
     * Sabab: `PoliteClient` har bir host uchun daqiqasiga ~20 so'rov beradi,
     * cron esa `--scores` ni har 5 daqiqada ishga tushiradi. 16 ta liganing
     * hammasini so'rash kunlik ~4600 so'rov bo'lardi va ko'pchiligi bo'sh.
     * `--all` bayrog'i bu filtrni o'chiradi.
     *
     * @param  Collection<int, League>  $leagues
     * @return Collection<int, League>
     */
    private function leaguesPlayingToday(Collection $leagues): Collection
    {
        $withMatches = SportMatch::query()
            ->whereIn('league_id', $leagues->pluck('id'))
            ->whereIn('status', ['scheduled', 'live'])
            ->whereBetween('kickoff_at', [now()->subHours(6), now()->addHours(6)])
            ->distinct()
            ->pluck('league_id')
            ->all();

        return $leagues->whereIn('id', $withMatches)->values();
    }

    /* ─────────────────────────── fixture sinxroni ─────────────────────── */

    private function syncFixtures(SportsDataManager $manager, League $league): int
    {
        $days = (int) ($this->option('days') ?: config('sports_data.fixtures.default_days', 7));
        $days = max(1, $days);

        // --past: O'TGAN kunlarni ham so'raydi.
        //
        // NEGA KERAK: `standings:compute` `form` ustunini ("WWDLW") FAQAT
        // TUGAGAN o'yinlardan hisoblaydi, ESPN esa `form` maydonini bermaydi.
        // Buyruq faqat bugundan OLDINGA qaraganida bazada tugagan o'yin
        // umuman paydo bo'lmasdi — ya'ni `standings:compute` har safar
        // "hisoblash uchun tugagan o'yin yo'q" deb chiqardi va `form` ustuni
        // abadiy bo'sh turardi (jonli sinovda: 0/376 qator).
        //
        // DIQQAT: har bir kun = har bir liga uchun ALOHIDA so'rov (ESPN sana
        // oralig'ini qo'llamaydi). --past=30 --days=7 → liga boshiga 37,
        // 16 liga uchun ~592 so'rov. Shuning uchun sukut bo'yicha 0 va bu
        // odatda bir martalik to'ldirish uchun qo'lda ishlatiladi.
        $past = max(0, (int) $this->option('past'));

        $period = CarbonPeriod::create(
            today()->subDays($past),
            today()->addDays($days - 1),
        );

        $fixtures = $manager->fixtures($league, $period);
        $count = 0;

        foreach ($fixtures as $fixture) {
            if ($this->writeFixture($fixture, $league)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Bitta fixture'ni yozadi. Yangi yozuv yaratilsa yoki mavjudi o'zgarsa true.
     */
    private function writeFixture(FixtureData $fixture, League $league): bool
    {
        $externalId = trim($fixture->externalId);

        if ($externalId === '') {
            $this->skipped++;

            return false;
        }

        $match = SportMatch::query()->where('external_id', $externalId)->first();
        $isNew = $match === null;

        if ($this->dryRun) {
            $this->line(sprintf(
                '   [dry-run] %s  %s vs %s  (%s)%s',
                $fixture->kickoffAt->format('d.m H:i'),
                $fixture->homeTeamName,
                $fixture->awayTeamName,
                $fixture->status,
                $fixture->scoreText() ? '  '.$fixture->scoreText() : '',
            ));

            $isNew ? $this->created++ : $this->updated++;

            return true;
        }

        $match ??= new SportMatch(['external_id' => $externalId]);

        // Tashqi manba null bergan maydon mavjud qiymat ustidan yozilmaydi
        foreach ($fixture->toArray() as $column => $value) {
            if ($column === 'external_id' || $match->isImportLocked($column)) {
                continue;
            }

            if ($value === null && $match->exists && $match->{$column} !== null) {
                continue;
            }

            $match->{$column} = $value;
        }

        $match->external_source = $league->provider;

        if (! $match->isImportLocked('league_id')) {
            $match->league_id = $league->id;
        }

        if (! $match->isImportLocked('sports_category_id')) {
            $match->sports_category_id ??= $league->sports_category_id;
        }

        // Qulflangan tomon uchun resolveTeamId() CHAQIRILMAYDI ham: u topilmagan
        // nomga yangi jamoa yaratadi, ya'ni admin tuzatgan xato nom har
        // importda `teams` ga keraksiz yozuv bo'lib qaytardi.
        if (! $match->isImportLocked('home_team_id')) {
            $match->home_team_id = $this->resolveTeamId(
                $fixture->homeTeamName, $fixture->homeTeamLogo, $league
            ) ?? $match->home_team_id;
        }

        if (! $match->isImportLocked('away_team_id')) {
            $match->away_team_id = $this->resolveTeamId(
                $fixture->awayTeamName, $fixture->awayTeamLogo, $league
            ) ?? $match->away_team_id;
        }

        if (! $isNew && ! $match->isDirty()) {
            $this->skipped++;

            return false;
        }

        // Mass update() EMAS — observer ishga tushishi kerak
        $match->save();

        $isNew ? $this->created++ : $this->updated++;

        return true;
    }

    /* ─────────────────────────── jonli hisob ──────────────────────────── */

    /**
     * Jonli hisobni yangilaydi. YANGI yozuv YARATMAYDI: live endpoint o'yin
     * haqida to'liq ma'lumot bermaydi (logo, venue, round), shuning uchun
     * yarim to'ldirilgan yozuv yasash o'rniga fixture sinxroniga qoldiramiz.
     */
    private function syncLive(SportsDataManager $manager, League $league): int
    {
        $live = $manager->liveScores($league);
        $count = 0;

        foreach ($live as $fixture) {
            $externalId = trim($fixture->externalId);

            if ($externalId === '') {
                continue;
            }

            $match = SportMatch::query()->where('external_id', $externalId)->first();

            if ($match === null) {
                $this->skipped++;

                continue;
            }

            if ($this->dryRun) {
                $this->updated++;
                $count++;

                continue;
            }

            foreach ($fixture->toLiveArray() as $column => $value) {
                if ($match->isImportLocked($column)) {
                    continue;
                }

                if ($value === null && $match->{$column} !== null) {
                    continue;
                }

                $match->{$column} = $value;
            }

            if (! $match->isDirty()) {
                continue;
            }

            $match->save();
            $this->updated++;
            $count++;
        }

        return $count;
    }

    /* ─────────────────────────── jamoalar ─────────────────────────────── */

    /**
     * Jamoa nomidan `teams.id`.
     *
     * CHEKLOV: `FixtureData` jamoaning tashqi id'sini olib yurmaydi (faqat nom
     * va logo), shuning uchun moslashtirish NOM bo'yicha ketadi —
     * `Team::matchByName()` "Arsenal" / "Arsenal FC" / "&" va "and"
     * variantlarini hal qiladi. `StandingRow` da tashqi id bor, shuning uchun
     * `standings:sync` aniqroq ishlaydi; ikkala buyruq bir xil `teams`
     * jadvaliga yozgani uchun vaqt o'tib yozuvlar birlashadi.
     */
    private function resolveTeamId(?string $name, ?string $logo, League $league): ?int
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');

        if ($name === '' || Str::upper($name) === 'TBD') {
            return null;
        }

        $team = Team::matchByName($name, $league->sports_category_id);

        if ($team) {
            // Logotipni EHTIYOTKOR yangilaymiz: admin qo'lda yuklagan fayl
            // yo'lini provider URL'i bilan ustidan yozmaymiz
            if (filled($logo) && $logo !== $team->logo
                && (blank($team->logo) || str_starts_with((string) $team->logo, 'http'))) {
                $team->logo = $logo;
                $team->save();
            }

            return $team->getKey();
        }

        if ($this->dryRun) {
            return null;
        }

        $this->createdTeams++;

        return Team::create([
            'sports_category_id' => $league->sports_category_id,
            'name' => $name,
            'logo' => filled($logo) ? $logo : null,
        ])->getKey();
    }

    /* ─────────────────────────── hisobot ──────────────────────────────── */

    private function report(): void
    {
        $this->newLine();
        $this->table(
            ['Ko\'rsatkich', 'Soni'],
            [
                ['Yangi o\'yin', $this->created],
                ['Yangilandi', $this->updated],
                ['O\'zgarmadi / o\'tkazildi', $this->skipped],
                ['Yangi jamoa', $this->createdTeams],
                ['Muvaffaqiyatli liga', $this->okLeagues],
                ['Xato bergan liga', $this->failedLeagues],
            ],
        );

        if ($this->failedLeagues > 0) {
            $this->warn("{$this->failedLeagues} ta liga xato berdi — storage/logs ni tekshiring.");
        }

        if ($this->dryRun) {
            $this->newLine();
            $this->comment('[DRY-RUN] Bazaga hech narsa yozilmadi.');
        }
    }
}
