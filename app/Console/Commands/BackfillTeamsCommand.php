<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * ESKI `matches` yozuvlarini NORMALLASHTIRADI: matn ustunlaridagi
 * (home_team / away_team / league) nomlarni `teams` va `leagues`
 * jadvallaridagi yozuvlarga bog'laydi.
 *
 * NEGA KERAK: standings:compute `form` ustunini aynan `matches` dan hisoblaydi
 * va u faqat home_team_id/away_team_id bo'yicha ishlaydi. FK'lar bo'sh ekan,
 * forma ustuni abadiy bo'sh qoladi va jamoa sahifalari ham qurilmaydi.
 *
 * ──────────────────────── XULQ (ANIQ SHARTNOMA) ────────────────────────
 *
 * QAYSI YOZUVLAR OLINADI:
 *   • home_team_id YOKI away_team_id bo'sh bo'lgan har qanday yozuv;
 *   • shuningdek league_id bo'sh, lekin `league` matni to'ldirilgan yozuvlar
 *     (aks holda jamoalari allaqachon bog'langan yozuvning ligasi hech qachon
 *     to'ldirilmay qolardi).
 *
 * JAMOA TOPISH TARTIBI (Team::matchByName): aniq nom/qisqa nom → aliases →
 * normallashtirilgan taqqoslash ("Arsenal FC" ↔ "Arsenal"). Topilmasa YANGI
 * jamoa yaratiladi.
 *
 * MUQOBIL NOMLAR — BU BUYRUQNING ASOSIY QIYMATI.
 *   Bir jamoa bazada turlicha yozilgan bo'ladi ("Arsenal", "Arsenal FC").
 *   Nom normallashtirish orqali topilganda uchragan variant `aliases` ga
 *   QO'SHILADI — keyingi safar (va boshqa pipeline'lar) uni aniq moslik
 *   bo'yicha darhol topadi.
 *
 * LIGA HECH QACHON YARATILMAYDI. `leagues` uchun LeaguesSeeder javobgar:
 *   provider/provider_code ni bu buyruq bilmaydi, "Premier League" nomidan
 *   yasalgan bo'sh liga esa butun standings pipeline'ini adashtirardi.
 *   Topilmagan nomlar hisobot jadvalida ko'rsatiladi.
 *
 * IDEMPOTENT: ikkinchi marta ishga tushsa, bog'langan yozuvlar umuman
 * tanlanmaydi va dublikat jamoa yaratilmaydi (bir ishga tushish ichida ham
 * nomlar normallashtirilgan kalit bo'yicha keshlanadi).
 *
 * --dry-run: BAZAGA UMUMAN YOZMAYDI. Yangi jamoalar "xayolan" yaratiladi
 * (saqlanmaydi), shuning uchun bir nomning bir necha varianti hisobotda
 * bitta jamoa bo'lib ko'rinadi.
 */
class BackfillTeamsCommand extends Command
{
    protected $signature = 'teams:backfill
                            {--dry-run : Bazaga yozmaydi, faqat nima bo\'lishini ko\'rsatadi}
                            {--chunk=500 : Bir qadamda o\'qiladigan yozuvlar soni}
                            {--league= : Faqat bitta liga — slug, id yoki matches.league matni}';

    protected $description = 'Eski matches yozuvlaridagi jamoa/liga nomlarini teams va leagues FK\'lariga bog\'laydi';

    /** Bitta jamoada saqlanadigan muqobil nomlar chegarasi. */
    private const MAX_ALIASES = 25;

    private bool $dryRun = false;

    /**
     * Normallashtirilgan "{sportId}|{nom}" → jamoa.
     * Team::matchByName har chaqiriqda butun jadvalni kursor bilan o'qiydi,
     * shuning uchun bir ishga tushish ichida natijani eslab qolamiz.
     *
     * @var array<string, Team>
     */
    private array $teamCache = [];

    /** @var array<string, int> "{sportId}|{aniq nom}" → league id */
    private array $leagueExact = [];

    /** @var array<string, int> "{sportId}|{normallashtirilgan nom}" → league id */
    private array $leagueNormalized = [];

    /** @var array<string, int> Topilmagan liga nomlari → nechta yozuvda uchradi */
    private array $unresolvedLeagues = [];

    private int $scanned = 0;

    private int $updated = 0;

    private int $linkedTeams = 0;

    private int $createdTeams = 0;

    private int $addedAliases = 0;

    private int $linkedLeagues = 0;

    private int $unresolvedLeagueRows = 0;

    private int $emptyNames = 0;

    private int $failed = 0;

    /**
     * Buyruq nusxasi qayta ishlatilganda oldingi ishga tushishdan qolgan
     * holatni tozalaydi. handle() ning ENG BIRINCHI qadami bo'lishi shart.
     */
    private function resetState(): void
    {
        $this->dryRun = false;
        $this->teamCache = [];
        $this->leagueExact = [];
        $this->leagueNormalized = [];
        $this->unresolvedLeagues = [];
        $this->scanned = 0;
        $this->updated = 0;
        $this->linkedTeams = 0;
        $this->createdTeams = 0;
        $this->addedAliases = 0;
        $this->linkedLeagues = 0;
        $this->unresolvedLeagueRows = 0;
        $this->emptyNames = 0;
        $this->failed = 0;
    }

    public function handle(): int
    {
        // MUHIM: Artisan buyruq nusxasini konteynerdan QAYTA ISHLATADI, shuning
        // uchun bitta jarayonda ikkinchi marta chaqirilganda oldingi ishga
        // tushishning holati qolib ketadi. Tozalamasak:
        //   • hisoblagichlar qo'shilib ketadi (7 ta yozuv -> "14 ta tekshirildi");
        //   • $teamCache --dry-run dan SAQLANMAGAN (exists=false) modellarni
        //     ushlab qoladi va keyingi HAQIQIY run o'shalarni qaytaradi —
        //     natijada bironta jamoa yaratilmaydi, FK lar bog'lanmaydi,
        //     buyruq esa "10 ta jamoa yaratildi" deb YOLG'ON hisobot beradi.
        // Jonli sinovda aniqlangan (2026-12-22): dry-run'dan keyingi haqiqiy
        // run 0 ta jamoa yaratgan, lekin exit kodi 0 va hisobot "muvaffaqiyat".
        $this->resetState();

        $this->dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        // Statik nom keshi jarayon davomida yashaydi (testlarda bitta jarayonda
        // buyruq bir necha marta ishga tushadi) — eskirgan xaritadan qutulamiz
        Team::flushNameMapCache();

        $query = $this->buildQuery();

        if ($query === null) {
            return self::FAILURE;
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Normallashtirish kerak bo\'lgan yozuv topilmadi.');

            return self::SUCCESS;
        }

        $this->loadLeagueMaps();

        $this->info(($this->dryRun ? '[DRY-RUN] ' : '')."{$total} ta yozuv tekshiriladi...");

        $query->chunkById($chunk, function (EloquentCollection $matches) {
            foreach ($matches as $match) {
                try {
                    $this->processMatch($match);
                } catch (Throwable $e) {
                    $this->failed++;

                    // Xatoni YUTMAYMIZ — jimgina o'tib ketish aynan shu
                    // pipeline'ni ilgari oylab o'lik holatda saqlab turgan edi
                    Log::error('teams:backfill — yozuv normallashtirilmadi', [
                        'match_id' => $match->getKey(),
                        'home_team' => $match->home_team,
                        'away_team' => $match->away_team,
                        'league' => $match->league,
                        'error' => $e->getMessage(),
                        'exception' => $e::class,
                    ]);

                    $this->error("  ✖ #{$match->getKey()}: {$e->getMessage()}");
                }
            }
        });

        $this->report();

        return $this->failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── yozuv tanlash ─────────────────────────── */

    /**
     * @return Builder<SportMatch>|null null — --league berilgan, lekin filtr yasab bo'lmadi
     */
    protected function buildQuery(): ?Builder
    {
        $query = SportMatch::query()
            ->select([
                'id', 'sports_category_id', 'league_id', 'home_team_id', 'away_team_id',
                'home_team', 'away_team', 'home_team_logo', 'away_team_logo', 'league',
            ])
            ->where(function (Builder $q) {
                $q->whereNull('home_team_id')
                    ->orWhereNull('away_team_id')
                    ->orWhere(fn (Builder $inner) => $inner->whereNull('league_id')->whereNotNull('league'));
            });

        $needle = $this->option('league');

        if (blank($needle)) {
            return $query;
        }

        $needle = trim((string) $needle);

        $league = League::query()
            ->where('slug', $needle)
            ->when(ctype_digit($needle), fn (Builder $q) => $q->orWhere('id', (int) $needle))
            ->first();

        if ($league) {
            $names = array_values(array_filter([$league->name, $league->short_name], 'filled'));

            $query->where(fn (Builder $q) => $q
                ->where('league_id', $league->getKey())
                ->orWhereIn('league', $names));

            return $query;
        }

        // Liga yozuvi yo'q — demak qiymat eski matn ustunidagi nom bo'lishi mumkin.
        // Jimgina bo'sh natija qaytarmaymiz, nima qilayotganimizni aytamiz.
        $this->warn("Liga yozuvi topilmadi: «{$needle}» — matches.league matni bo'yicha filtrlanadi.");

        $query->where('league', $needle);

        return $query;
    }

    /* ──────────────────────────── bitta yozuv ──────────────────────────── */

    protected function processMatch(SportMatch $match): void
    {
        $this->scanned++;

        $sportId = $match->sports_category_id;

        if ($match->home_team_id === null) {
            $team = $this->resolveTeam((string) $match->home_team, $sportId, $match->home_team_logo);

            if ($team) {
                $this->linkedTeams++;

                if ($team->exists) {
                    $match->home_team_id = $team->getKey();
                }
            }
        }

        if ($match->away_team_id === null) {
            $team = $this->resolveTeam((string) $match->away_team, $sportId, $match->away_team_logo);

            if ($team) {
                $this->linkedTeams++;

                if ($team->exists) {
                    $match->away_team_id = $team->getKey();
                }
            }
        }

        if ($match->league_id === null && filled($match->league)) {
            $leagueId = $this->resolveLeagueId((string) $match->league, $sportId);

            if ($leagueId !== null) {
                $this->linkedLeagues++;
                $match->league_id = $leagueId;
            } else {
                $this->unresolvedLeagueRows++;
                $name = $this->squash((string) $match->league);
                $this->unresolvedLeagues[$name] = ($this->unresolvedLeagues[$name] ?? 0) + 1;
            }
        }

        if (! $match->isDirty()) {
            return;
        }

        $this->updated++;

        if ($this->dryRun) {
            return;
        }

        $match->save();
    }

    /* ──────────────────────────── jamoalar ─────────────────────────────── */

    /**
     * Matn ko'rinishidagi jamoa nomi uchun `teams` yozuvi.
     *
     * --dry-run holatida saqlanmagan (exists = false) model qaytishi mumkin:
     * chaqiruvchi shuning uchun getKey() ni emas, exists ni tekshiradi.
     */
    protected function resolveTeam(string $rawName, ?int $sportId, ?string $logo): ?Team
    {
        $name = $this->squash($rawName);

        if ($name === '') {
            $this->emptyNames++;

            Log::info('teams:backfill — jamoa nomi bo\'sh, o\'tkazildi', [
                'sports_category_id' => $sportId,
            ]);

            return null;
        }

        $key = ($sportId ?? 0).'|'.(Team::normalizeName($name) ?: Str::lower($name));

        $team = $this->teamCache[$key] ?? $this->lookupTeam($name, $sportId);

        if ($team === null) {
            $team = $this->makeTeam($name, $sportId, $logo);
        } else {
            $this->enrichTeam($team, $name, $logo);
        }

        return $this->teamCache[$key] = $team;
    }

    /**
     * Mavjud jamoani qidiradi.
     *
     * SPORTI BIRIKTIRILMAGAN JAMOANI "EGALLAB OLAMIZ": eski yozuvlarda
     * sports_category_id ba'zan bo'sh, shu sabab avval sportsiz jamoa
     * yaratilib, keyin o'sha nom sportli yozuvda uchrasa DUBLIKAT yasalardi.
     * Boshqa sportga tegishli jamoa esa HECH QACHON olinmaydi.
     */
    protected function lookupTeam(string $name, ?int $sportId): ?Team
    {
        $team = Team::matchByName($name, $sportId);

        if ($team) {
            return $team;
        }

        if ($sportId === null) {
            return null;
        }

        $loose = Team::matchByName($name, null);

        if ($loose && $loose->sports_category_id === null) {
            $loose->sports_category_id = $sportId;

            return $loose;
        }

        return null;
    }

    /** Yangi jamoa. --dry-run da saqlanmagan model qaytadi. */
    protected function makeTeam(string $name, ?int $sportId, ?string $logo): Team
    {
        $this->createdTeams++;

        $attributes = [
            'sports_category_id' => $sportId,
            'name' => $name,
            'logo' => $this->externalLogo($logo),
        ];

        if ($this->output->isVerbose()) {
            $this->line("  <fg=yellow>+</> yangi jamoa: {$name}");
        }

        // `creating` hook slug'ni nomdan o'zi yasaydi (dublikatda -1, -2 qo'shadi)
        return $this->dryRun ? new Team($attributes) : Team::create($attributes);
    }

    /**
     * Topilgan jamoani uchragan variant bilan boyitadi: muqobil nom va
     * (faqat logo umuman bo'lmasa) tashqi logo URL.
     */
    protected function enrichTeam(Team $team, string $name, ?string $logo): void
    {
        $this->rememberAlias($team, $name);

        $external = $this->externalLogo($logo);

        if ($external !== null && blank($team->logo)) {
            $team->logo = $external;
        }

        if (! $this->dryRun && $team->exists && $team->isDirty()) {
            $team->save();
        }
    }

    /**
     * Uchragan yozilish variantini `aliases` ga qo'shadi — shu tufayli keyingi
     * safar Team::matchByName uni aniq moslik bosqichida topadi.
     */
    protected function rememberAlias(Team $team, string $name): void
    {
        if ($team->name === $name || $team->short_name === $name) {
            return;
        }

        $aliases = array_values(array_filter($team->aliases ?? [], 'is_string'));

        if (in_array($name, $aliases, true)) {
            return;
        }

        if (count($aliases) >= self::MAX_ALIASES) {
            Log::warning('teams:backfill — aliases chegarasi to\'ldi, variant qo\'shilmadi', [
                'team_id' => $team->getKey(),
                'team' => $team->name,
                'variant' => $name,
            ]);

            return;
        }

        $aliases[] = $name;
        $team->aliases = $aliases;
        $this->addedAliases++;

        if ($this->output->isVerbose()) {
            $this->line("  <fg=cyan>~</> «{$name}» → {$team->name} (alias)");
        }
    }

    /** Faqat to'liq http(s) URL qabul qilinadi — nisbiy yo'l jamoa logosi emas. */
    protected function externalLogo(?string $logo): ?string
    {
        if (! is_string($logo)) {
            return null;
        }

        $logo = trim($logo);

        return str_starts_with($logo, 'http') ? $logo : null;
    }

    /* ───────────────────────────── ligalar ─────────────────────────────── */

    /**
     * Ligalar xaritasi bir marta o'qiladi: aniq nom va normallashtirilgan nom,
     * ikkalasi ham sportga bog'langan va sportdan qat'i nazar variantda.
     */
    protected function loadLeagueMaps(): void
    {
        League::query()
            ->select(['id', 'name', 'short_name', 'aliases', 'sports_category_id'])
            ->cursor()
            ->each(function (League $league) {
                $sportId = $league->sports_category_id;

                // `aliases` ham xaritaga kiradi — `teams` bilan bir xil naqsh.
                // Usiz eski yozuvlardagi "English Premier League" kabi nomlar
                // "Premier League" ga bog'lanmay, league_id bo'sh qolardi.
                $candidates = array_merge(
                    [$league->name, $league->short_name],
                    (array) ($league->aliases ?? []),
                );

                foreach ($candidates as $candidate) {
                    if (! is_string($candidate)) {
                        continue;
                    }

                    $exact = $this->squash($candidate);

                    if ($exact === '') {
                        continue;
                    }

                    // Birinchi topilgan liga ustunlikka ega — ustiga yozmaymiz
                    $this->leagueExact[$sportId.'|'.$exact] ??= $league->getKey();
                    $this->leagueExact['|'.$exact] ??= $league->getKey();

                    $normalized = $this->normalizeLeague($exact);

                    if ($normalized === '') {
                        continue;
                    }

                    $this->leagueNormalized[$sportId.'|'.$normalized] ??= $league->getKey();
                    $this->leagueNormalized['|'.$normalized] ??= $league->getKey();
                }
            });
    }

    /**
     * `matches.league` matnini liga id'siga aylantiradi. Topilmasa null —
     * YANGI LIGA YARATILMAYDI (LeaguesSeeder javobgar).
     */
    protected function resolveLeagueId(string $rawName, ?int $sportId): ?int
    {
        $name = $this->squash($rawName);

        if ($name === '') {
            return null;
        }

        // 1) Aniq moslik: avval shu sport ichidan, keyin umumiy
        foreach ($this->keysFor($name, $sportId) as $key) {
            if (isset($this->leagueExact[$key])) {
                return $this->leagueExact[$key];
            }
        }

        // 2) Normallashtirilgan taqqoslash: "premier  league" / "Premier-League"
        $normalized = $this->normalizeLeague($name);

        if ($normalized === '') {
            return null;
        }

        foreach ($this->keysFor($normalized, $sportId) as $key) {
            if (isset($this->leagueNormalized[$key])) {
                return $this->leagueNormalized[$key];
            }
        }

        return null;
    }

    /** @return list<string> */
    protected function keysFor(string $value, ?int $sportId): array
    {
        return $sportId === null
            ? ['|'.$value]
            : [$sportId.'|'.$value, '|'.$value];
    }

    /**
     * Liga nomini taqqoslash uchun soddalashtiradi.
     *
     * Team::normalizeName dan ATAYIN foydalanmaymiz: u klub affikslarini
     * ("as", "ac", "sc") olib tashlaydi va liga nomini buzadi.
     */
    protected function normalizeLeague(string $name): string
    {
        $value = Str::ascii(Str::lower(trim($name)));
        $value = str_replace('&', ' and ', $value);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /* ──────────────────────────── yordamchilar ─────────────────────────── */

    /** Ortiqcha probellarni tozalaydi (NBSP ham). */
    protected function squash(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    protected function report(): void
    {
        $this->newLine();

        $this->table(['Ko\'rsatkich', 'Soni'], [
            ['Tekshirilgan yozuv', $this->scanned],
            ['Yozuv o\'zgardi', $this->updated],
            ['Jamoaga bog\'landi (home+away)', $this->linkedTeams],
            ['Yangi jamoa yaratildi', $this->createdTeams],
            ['Muqobil nom (alias) qo\'shildi', $this->addedAliases],
            ['Ligaga bog\'landi', $this->linkedLeagues],
            ['Ligasi topilmadi (yozuv)', $this->unresolvedLeagueRows],
            ['Jamoa nomi bo\'sh (o\'tkazildi)', $this->emptyNames],
            ['Xato', $this->failed],
        ]);

        if ($this->unresolvedLeagues !== []) {
            arsort($this->unresolvedLeagues);

            $this->newLine();
            $this->warn('Leagues jadvalida topilmagan liga nomlari (league_id bo\'sh qoldirildi):');

            $this->table(
                ['matches.league', 'Yozuvlar'],
                collect($this->unresolvedLeagues)->map(fn (int $count, string $name) => [$name, $count])->values()->all(),
            );

            $this->line('  Bu nomlar uchun LeaguesSeeder ga yozuv qo\'shish kerak.');
        }

        if ($this->dryRun) {
            $this->newLine();
            $this->comment('[DRY-RUN] Bazaga hech narsa yozilmadi.');
        }

        if ($this->failed > 0) {
            $this->newLine();
            $this->error("{$this->failed} ta yozuvda xato — tafsilotlar loglarda.");
        }
    }
}
