<?php

namespace App\Services\SportsData\Providers;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * ZAXIRA DRIVER — turnir jadvalini TASHQI MANBASIZ, loyihaning o'z `matches`
 * jadvalidan hisoblaydi.
 *
 * Qimmati shunda: ESPN format o'zgartirsa, Wikipedia sahifani qayta tuzsa yoki
 * tarmoq uzilsa ham jadval ishlashda davom etadi. Hech qanday HTTP so'rov
 * yubormaydi — demak rate limit, timeout va parse xatosi ham yo'q.
 *
 * MANBA: faqat `status = 'finished'` va hisobi bor o'yinlar. Jamoalar FAQAT
 * `home_team_id` / `away_team_id` FK'lari orqali olinadi — eski matn ustunlar
 * ("Arsenal" vs "Arsenal FC" muammosi) ishlatilmaydi. Demak `teams:backfill`
 * bajarilmagan bo'lsa jadval bo'sh chiqadi, bu kutilgan holat.
 *
 * MAVSUM: `matches.season` ustuni bo'yicha qat'iy filtrlanadi. Mavsumi
 * to'ldirilmagan eski qatorlar hisobga OLINMAYDI — aks holda bir necha mavsum
 * bitta jadvalga qo'shilib ketardi.
 *
 * TESTLASH: hisoblash mantiqi DB'dan ajratilgan. `aggregate()`, `sortRows()`,
 * `pointsRules()` va `tiebreakers()` — public, ya'ni testda to'g'ridan-to'g'ri
 * massiv/soxta model berib chaqirsa bo'ladi.
 */
class ComputedProvider implements SportsDataProvider
{
    /** `leagues.provider` va `standings.source` ustunlariga yoziladigan kod. */
    public const NAME = 'computed';

    /** Forma ustuni uzunligi — `standings.form` ustuni maks. 10 belgi. */
    public const FORM_LENGTH = 5;

    /**
     * Sukut bo'yicha ochko qoidasi (futbol).
     *
     * @var array{win: int|float, draw: int|float, loss: int|float}
     */
    public const DEFAULT_POINTS = ['win' => 3, 'draw' => 1, 'loss' => 0];

    /**
     * Sukut bo'yicha tenglikni buzish tartibi.
     *
     * Format `config/sports_data.php` dagi bilan BIR XIL: "maydon:yo'nalish".
     *
     * @var list<string>
     */
    public const DEFAULT_TIEBREAKERS = [
        'points:desc',
        'goal_diff:desc',
        'goals_for:desc',
        'team_name:asc',
    ];

    /**
     * Saralash mumkin bo'lgan maydonlar va ularning TABIIY yo'nalishi.
     * Yo'nalish ko'rsatilmasa (masalan "points") shu qiymat olinadi.
     *
     * `win_pct` — DB ustuni emas, qator ichida hisoblanadi (NBA/NFL/MLB uchun
     * asosiy mezon, chunki u yerda jamoalar turlicha sonda o'yin o'ynaydi).
     *
     * @var array<string, string>
     */
    public const SORT_DIRECTIONS = [
        'points' => 'desc',
        'win_pct' => 'desc',
        'goal_diff' => 'desc',
        'goals_for' => 'desc',
        'goals_against' => 'asc',
        'won' => 'desc',
        'drawn' => 'desc',
        'lost' => 'asc',
        'played' => 'asc',
        'team_name' => 'asc',
    ];

    /**
     * Tiebreaker nomining qisqa taxalluslari — konfiguratsiyada "name" deb
     * yozish qulayroq, qator ichida esa ustun nomi `team_name`.
     *
     * @var array<string, string>
     */
    private const SORT_ALIASES = [
        'name' => 'team_name',
        'team' => 'team_name',
        'goals' => 'goals_for',
        'gd' => 'goal_diff',
        'diff' => 'goal_diff',
        'wins' => 'won',
        'draws' => 'drawn',
        'losses' => 'lost',
        'pct' => 'win_pct',
        'win_percentage' => 'win_pct',
        'winpct' => 'win_pct',
    ];

    /** Bir so'rovda o'qiladigan o'yinlar soni — xotirani portlatmaslik uchun. */
    private const CHUNK_SIZE = 500;

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * UNIVERSAL ZAXIRA — har qanday liga bilan ishlaydi, chunki tashqi manbaga
     * umuman bog'liq emas (provider_code ham shart emas).
     */
    public function supports(League $league): bool
    {
        return true;
    }

    /* ──────────────────────────────── standings ─────────────────────────── */

    /**
     * Turnir jadvalini liganing tugagan o'yinlaridan hisoblaydi.
     *
     * `group` har doim '' (bo'sh satr) — bu driver guruh/konferensiya bo'linishini
     * bilmaydi, chunki `matches` jadvalida bunday ustun yo'q. NULL emasligi muhim:
     * Postgres'da NULL != NULL bo'lgani uchun `unique(league_id, season, group,
     * team_id)` indeksi ishlamay qolardi.
     *
     * `note` doim null — promotion/relegation zonalarini faqat tashqi manba biladi.
     *
     * @return Collection<int, StandingRow>
     */
    public function standings(League $league, string $season): Collection
    {
        // Kubok/pley-off — jadvalsiz liga
        if ($league->has_standings === false) {
            return collect();
        }

        $rows = $this->aggregate(
            $this->finishedMatchesQuery($league, $season)
                ->with(['homeTeam', 'awayTeam'])
                ->lazyById(self::CHUNK_SIZE),
            $this->pointsRules($league),
        );

        return $this->toStandingRows(
            $this->sortRows($rows, $this->tiebreakers($league))
        );
    }

    /**
     * Hisoblashga kiradigan o'yinlar: shu liga, shu mavsum, tugagan,
     * ikkala jamoasi FK orqali bog'langan va hisobi bor.
     *
     * Hisob ikki joyda bo'lishi mumkin: yangi `home_score`/`away_score`
     * ustunlari yoki eski `score` matni ("2-1"). Ikkalasini ham qabul qilamiz,
     * o'qishda esa `home_score_display` accessor'i farqni yashiradi.
     */
    protected function finishedMatchesQuery(League $league, string $season): Builder
    {
        return SportMatch::query()
            ->where('league_id', $league->getKey())
            ->where('season', $season)
            ->where('status', FixtureData::STATUS_FINISHED)
            ->whereNotNull('home_team_id')
            ->whereNotNull('away_team_id')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $scored) => $scored
                    ->whereNotNull('home_score')
                    ->whereNotNull('away_score'))
                ->orWhere(fn (Builder $legacy) => $legacy
                    ->whereNotNull('score')
                    ->where('score', '!=', ''))
            );
    }

    /**
     * O'yinlar oqimidan jadval qatorlarini yig'adi.
     *
     * Xotira: natija o'yinlar soniga EMAS, jamoalar soniga proporsional —
     * har bir jamoa uchun bitta qator + maksimum 5 ta forma yozuvi saqlanadi.
     * Shuning uchun `$matches` ga LazyCollection (`lazyById()`) berish xavfsiz.
     *
     * @param  iterable<SportMatch>  $matches  homeTeam/awayTeam EAGER LOAD qilingan bo'lsin
     * @param  array{win: int|float, draw: int|float, loss: int|float}  $points
     * @return array<string, array<string, mixed>> kalit — jamoa kaliti, qiymat — xom qator
     */
    public function aggregate(iterable $matches, array $points): array
    {
        $points = self::normalizePoints($points);
        $rows = [];

        foreach ($matches as $match) {
            $home = $match->homeTeam;
            $away = $match->awayTeam;

            // Jamoa o'chirilgan (nullOnDelete) yoki o'zi bilan o'zi o'ynagan — ma'lumot xatosi
            if (! $home || ! $away || $home->getKey() === $away->getKey()) {
                continue;
            }

            $homeScore = $match->home_score_display;
            $awayScore = $match->away_score_display;

            if ($homeScore === null || $awayScore === null) {
                continue;
            }

            // Forma tartibi uchun vaqt belgisi; kickoff yo'q bo'lsa eng eski deb olamiz
            $at = $match->kickoff_at?->getTimestamp() ?? 0;

            $this->applyResult($rows, $home, $homeScore, $awayScore, $points, $at);
            $this->applyResult($rows, $away, $awayScore, $homeScore, $points, $at);
        }

        return $rows;
    }

    /**
     * Qatorlarni tartiblaydi va `position` ni 1 dan boshlab qo'yadi.
     *
     * Tartib: avval `group` (alifbo bo'yicha, shunda bir guruh qatorlari yonma-yon
     * turadi), keyin tiebreaker ro'yxati. Sukut: ochko ↓, gol farqi ↓,
     * urilgan gol ↓, jamoa nomi ↑.
     *
     * `position` har bir guruh ichida alohida 1 dan boshlanadi.
     *
     * @param  array<string|int, array<string, mixed>>  $rows
     * @param  list<string>  $tiebreakers  bo'sh bo'lsa DEFAULT_TIEBREAKERS
     * @return list<array<string, mixed>>
     */
    public function sortRows(array $rows, array $tiebreakers = []): array
    {
        $order = self::normalizeTiebreakers($tiebreakers);
        $rows = array_values($rows);

        usort($rows, function (array $a, array $b) use ($order): int {
            $group = strcmp((string) ($a['group'] ?? ''), (string) ($b['group'] ?? ''));
            if ($group !== 0) {
                return $group;
            }

            foreach ($order as $field) {
                $cmp = self::compareField($a, $b, $field);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            return 0;
        });

        $counters = [];

        foreach ($rows as $i => $row) {
            $group = (string) ($row['group'] ?? '');
            $counters[$group] = ($counters[$group] ?? 0) + 1;
            $rows[$i]['position'] = $counters[$group];
        }

        return $rows;
    }

    /**
     * Tartiblangan xom qatorlarni DTO'ga aylantiradi.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, StandingRow>
     */
    public function toStandingRows(array $rows): Collection
    {
        return collect($rows)->map(fn (array $row, int $i) => new StandingRow(
            externalTeamId: (string) $row['external_team_id'],
            teamName: (string) $row['team_name'],
            teamLogo: $row['team_logo'] ?? null,
            position: (int) ($row['position'] ?? $i + 1),
            played: (int) $row['played'],
            won: (int) $row['won'],
            drawn: (int) $row['drawn'],
            lost: (int) $row['lost'],
            goalsFor: (int) $row['goals_for'],
            goalsAgainst: (int) $row['goals_against'],
            goalDiff: (int) $row['goal_diff'],
            // Kasr ochko (NFL durrangi 0.5) — ustun smallInteger, yaxlitlaymiz
            points: (int) round((float) $row['points']),
            form: self::formString($row['_form'] ?? []),
            note: null,
            group: (string) ($row['group'] ?? ''),
        ))->values();
    }

    /* ─────────────────────────── ochko / tartib qoidasi ──────────────────── */

    /**
     * Liga uchun ochko qoidasi. Sportga qarab farq qiladi va SOZLANADIGAN:
     *
     *   1) `leagues.tiebreakers` JSON ichidagi `points` kaliti — liga darajasidagi
     *      ustunlik (masalan NHL: `{"points":{"win":2,"draw":1,"loss":0}}`);
     *   2) `config('sports_data.points.{sport_slug}')` — sport darajasida;
     *   3) `config('sports_data.points.default')`;
     *   4) DEFAULT_POINTS (futbol 3/1/0).
     *
     * ESLATMA (xokkey): NHL'da qo'shimcha vaqtda yutqazgan jamoa 1 ochko oladi.
     * `matches` jadvalida "qo'shimcha vaqt" belgisi yo'q, shuning uchun bu driver
     * uni durrang bilan BIR XIL hisoblaydi — jadval NHL'nikidan biroz farq
     * qilishi mumkin. Aniq jadval kerak bo'lsa ESPN driver ishlatilsin.
     *
     * @return array{win: int|float, draw: int|float, loss: int|float}
     */
    public function pointsRules(League $league): array
    {
        $fallback = self::DEFAULT_POINTS;
        $sport = $this->sportKey($league);

        $default = (array) (config('sports_data.points.default') ?? $fallback);
        $config = $sport
            ? (array) (config("sports_data.points.{$sport}") ?? $default)
            : $default;

        $override = is_array($league->tiebreakers)
            ? ($league->tiebreakers['points'] ?? null)
            : null;

        // Liga ustunligi qisman bo'lishi mumkin: {"points":{"win":2}}
        return self::normalizePoints(
            is_array($override) ? $override + $config : $config
        );
    }

    /**
     * Liga uchun tenglikni buzish tartibi.
     *
     * `leagues.tiebreakers` ikki shaklda bo'lishi mumkin:
     *   - oddiy ro'yxat:  `["points","goal_diff","goals_for","name"]`
     *   - assotsiativ:    `{"order":["points","won"],"points":{"win":3}}`
     *
     * Keyin `config('sports_data.tiebreakers.{sport}')`, so'ng
     * `config('sports_data.tiebreakers.default')`, oxirida DEFAULT_TIEBREAKERS.
     *
     * @return list<string>
     */
    public function tiebreakers(League $league): array
    {
        $raw = $league->tiebreakers;
        $order = null;

        if (is_array($raw) && $raw !== []) {
            if (isset($raw['order']) && is_array($raw['order'])) {
                $order = $raw['order'];
            } elseif (array_is_list($raw)) {
                $order = $raw;
            }
        }

        if ($order === null) {
            $sport = $this->sportKey($league);
            $default = config('sports_data.tiebreakers.default') ?? self::DEFAULT_TIEBREAKERS;
            $order = $sport
                ? (config("sports_data.tiebreakers.{$sport}") ?? $default)
                : $default;
        }

        return self::normalizeTiebreakers((array) $order);
    }

    /* ──────────────────────────────── fixtures ──────────────────────────── */

    /**
     * O'z DB'sidagi o'yinlar — tashqi manba o'rniga.
     *
     * Oraliq ochiq bo'lsa (CarbonPeriod oxiri yo'q) yuqori chegara qo'yilmaydi.
     * Surilgan/bekor qilingan o'yinlar ham qaytadi — chaqiruvchi
     * `FixtureData::isOff()` bilan filtrlashi mumkin.
     *
     * @return Collection<int, FixtureData>
     */
    public function fixtures(League $league, CarbonPeriod $period): Collection
    {
        $start = $period->getStartDate();
        $end = $period->getEndDate();

        $query = SportMatch::query()
            ->where('league_id', $league->getKey())
            ->with(['homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at');

        if ($start) {
            $query->where('kickoff_at', '>=', $start->copy()->utc());
        }

        if ($end) {
            $query->where('kickoff_at', '<=', $end->copy()->utc());
        }

        return $query->get()->map(fn (SportMatch $m) => $this->toFixture($m, $league))->values();
    }

    /**
     * Ayni damda jonli deb belgilangan o'yinlar.
     *
     * DIQQAT: bu driver hisobni O'ZI yangilamaydi — faqat DB'da nima bo'lsa shuni
     * qaytaradi. Jonli hisobni ESPN driver yoki admin paneli yozadi.
     *
     * @return Collection<int, FixtureData>
     */
    public function liveScores(League $league): Collection
    {
        return SportMatch::query()
            ->where('league_id', $league->getKey())
            ->live()
            ->with(['homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at')
            ->get()
            ->map(fn (SportMatch $m) => $this->toFixture($m, $league))
            ->values();
    }

    /**
     * Batafsil ma'lumot (sostav, voqealar) — DB'da bunday ma'lumot yo'q,
     * shuning uchun doim null. Bu "topilmadi" degani, xato emas.
     */
    public function matchDetail(SportMatch $match): ?MatchDetailData
    {
        return null;
    }

    /* ──────────────────────────── yordamchi metodlar ─────────────────────── */

    /**
     * Jamoa kaliti — StandingRow::$externalTeamId ga tushadi.
     *
     * Tashqi id bo'lmasa `local:{id}` ishlatiladi: sinxron komandasi external_id
     * bo'yicha topa olmasa ham `teamName` orqali Team::matchByName() bilan
     * moslashtira oladi, shu sabab bu qiymat hech qachon bo'sh qolmaydi.
     */
    public static function teamKey(Team $team): string
    {
        return $team->external_id ?: 'local:'.$team->getKey();
    }

    /**
     * Forma satri: oxirgi 5 o'yin natijasi, ENG YANGISI BIRINCHI — ESPN
     * konvensiyasi bilan bir xil ("WWDDD" da birinchi W = eng oxirgi o'yin).
     *
     * @param  list<array{at: int, r: string}>  $entries
     */
    public static function formString(array $entries): ?string
    {
        if ($entries === []) {
            return null;
        }

        // Eng yangisi birinchi
        usort($entries, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return implode('', array_column(
            array_slice($entries, 0, self::FORM_LENGTH),
            'r'
        ));
    }

    /**
     * Ochko qoidasini to'liq va sonli ko'rinishga keltiradi.
     *
     * KASR SONGA RUXSAT: amerikan futbolida durrang 0.5 ochko beradi
     * (config/sports_data.php ga qarang). Hisoblash float'da boradi,
     * `standings.points` esa smallInteger — shuning uchun DTO'ga o'tishda
     * yaxlitlanadi (toStandingRows), saralash esa YAXLITLANMAGAN qiymat
     * bo'yicha bajariladi.
     *
     * Ortiqcha kalitlar (hokkeydagi 'otw'/'otl') e'tiborsiz qoldiriladi:
     * `matches` jadvalida qo'shimcha vaqt belgisi yo'q.
     *
     * @param  array<string, mixed>  $points
     * @return array{win: int|float, draw: int|float, loss: int|float}
     */
    public static function normalizePoints(array $points): array
    {
        return [
            'win' => self::numeric($points['win'] ?? null, self::DEFAULT_POINTS['win']),
            'draw' => self::numeric($points['draw'] ?? null, self::DEFAULT_POINTS['draw']),
            'loss' => self::numeric($points['loss'] ?? null, self::DEFAULT_POINTS['loss']),
        ];
    }

    /** Qiymatni int/float'ga keltiradi; son bo'lmasa sukut qiymati. */
    private static function numeric(mixed $value, int|float $fallback): int|float
    {
        return is_numeric($value) ? $value + 0 : $fallback;
    }

    /**
     * Tiebreaker ro'yxatini KANONIK "maydon:yo'nalish" ko'rinishiga keltiradi.
     *
     * Qabul qilinadigan yozuvlar (hammasi bir xil natija beradi):
     *   "goals_for:desc"  — config/sports_data.php dagi asosiy format
     *   "-goals_for"      — qisqa yozuv, tabiiy yo'nalishni teskari aylantiradi
     *   "goals"           — taxallus, tabiiy yo'nalish bilan
     *
     * Noma'lum maydon JIMGINA tashlab yuboriladi (config'da xato yozuv butun
     * jadvalni buzmasligi uchun), hammasi tashlansa — sukut tartibi.
     *
     * @param  array<int|string, mixed>  $tiebreakers
     * @return list<string> "maydon:asc|desc"
     */
    public static function normalizeTiebreakers(array $tiebreakers): array
    {
        $order = [];

        foreach ($tiebreakers as $raw) {
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }

            $raw = trim($raw);

            // "-field" — tabiiy yo'nalishni teskari aylantirish belgisi
            $flip = str_starts_with($raw, '-');
            $raw = ltrim($raw, '-');

            // "field:dir"
            [$name, $dir] = array_pad(explode(':', $raw, 2), 2, null);

            $field = self::canonicalField(strtolower(trim((string) $name)));
            if ($field === null) {
                continue;
            }

            $dir = strtolower(trim((string) $dir));
            $direction = in_array($dir, ['asc', 'desc'], true)
                ? $dir
                : self::SORT_DIRECTIONS[$field];

            if ($flip) {
                $direction = $direction === 'desc' ? 'asc' : 'desc';
            }

            $order[] = $field.':'.$direction;
        }

        return $order !== [] ? $order : self::DEFAULT_TIEBREAKERS;
    }

    /** Taxallusni haqiqiy qator maydoniga aylantiradi; noma'lum bo'lsa null. */
    private static function canonicalField(string $field): ?string
    {
        $field = self::SORT_ALIASES[$field] ?? $field;

        return isset(self::SORT_DIRECTIONS[$field]) ? $field : null;
    }

    /**
     * Bitta tiebreaker bo'yicha ikki qatorni solishtiradi.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @param  string  $field  normalizeTiebreakers() bergan "maydon:yo'nalish"
     */
    private static function compareField(array $a, array $b, string $field): int
    {
        [$key, $dir] = array_pad(explode(':', $field, 2), 2, null);
        $key = self::canonicalField((string) $key);

        if ($key === null) {
            return 0;
        }

        $direction = in_array($dir, ['asc', 'desc'], true)
            ? $dir
            : self::SORT_DIRECTIONS[$key];

        $left = $a[$key] ?? null;
        $right = $b[$key] ?? null;

        $cmp = is_string($left) || is_string($right)
            ? strcasecmp((string) $left, (string) $right)
            : ($left <=> $right);

        if ($cmp === 0) {
            return 0;
        }

        return $direction === 'desc' ? -$cmp : $cmp;
    }

    /**
     * Bitta o'yin natijasini jamoaning qatoriga qo'shadi.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array{win: int|float, draw: int|float, loss: int|float}  $points
     */
    private function applyResult(
        array &$rows,
        Team $team,
        int $for,
        int $against,
        array $points,
        int $at,
    ): void {
        $key = self::teamKey($team);
        $row = $rows[$key] ?? self::emptyRow($team);

        $row['played']++;
        $row['goals_for'] += $for;
        $row['goals_against'] += $against;

        if ($for > $against) {
            $row['won']++;
            $row['points'] += $points['win'];
            $result = 'W';
        } elseif ($for === $against) {
            $row['drawn']++;
            $row['points'] += $points['draw'];
            $result = 'D';
        } else {
            $row['lost']++;
            $row['points'] += $points['loss'];
            $result = 'L';
        }

        $row['goal_diff'] = $row['goals_for'] - $row['goals_against'];

        // G'alaba foizi — NBA/NFL/MLB tiebreaker'i. Durrang yarim g'alaba deb
        // sanaladi (AQSh ligalaridagi standart konvensiya).
        $row['win_pct'] = $row['played'] > 0
            ? ($row['won'] + $row['drawn'] / 2) / $row['played']
            : 0.0;

        self::pushForm($row['_form'], $at, $result);

        $rows[$key] = $row;
    }

    /**
     * Forma ro'yxatiga natija qo'shadi va uni 5 ta eng yangisi bilan cheklaydi —
     * shunda mavsum davomida xotira o'smaydi.
     *
     * @param  list<array{at: int, r: string}>  $form
     */
    private static function pushForm(array &$form, int $at, string $result): void
    {
        $form[] = ['at' => $at, 'r' => $result];

        if (count($form) > self::FORM_LENGTH) {
            usort($form, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);
            $form = array_slice($form, 0, self::FORM_LENGTH);
        }
    }

    /**
     * Jamoa uchun bo'sh qator.
     *
     * `team_logo` da ataylab XOM `logo` qiymati turadi (accessor emas) — qiymat
     * shu ko'rinishda `teams` jadvaliga qaytib yozilishi mumkin, URL'ga
     * aylantirsak keyingi sinxronda storage yo'li buziladi.
     *
     * @return array<string, mixed>
     */
    private static function emptyRow(Team $team): array
    {
        return [
            'external_team_id' => self::teamKey($team),
            'team_name' => $team->name,
            'team_logo' => $team->logo,
            'group' => '',
            'played' => 0,
            'won' => 0,
            'drawn' => 0,
            'lost' => 0,
            'goals_for' => 0,
            'goals_against' => 0,
            'goal_diff' => 0,
            'points' => 0,
            'win_pct' => 0.0,
            '_form' => [],
        ];
    }

    /**
     * Sport kaliti — `config('sports_data.points.*')` va `.tiebreakers.*`
     * uchun ("soccer", "hockey", "american_football").
     *
     * ID BO'YICHA olinadi (`sport_keys` xaritasi): League'da
     * `sports_category_id` allaqachon bor, demak qo'shimcha SO'ROV ham,
     * preventLazyLoading muammosi ham yo'q. Nom bo'yicha moslashtirish
     * mumkin emas edi — SportsCategory::$name accessor'i __() orqali
     * tarjima qiladi va kalit joriy tilga bog'lanib qolardi.
     *
     * Xaritada ID topilmasa — relation ALLAQACHON yuklangan bo'lsa slug'ga
     * tushamiz, aks holda null (chaqiruvchi `default` qoidasini oladi).
     */
    public function sportKey(League $league): ?string
    {
        $id = $league->sports_category_id;

        if ($id && ($key = config("sports_data.sport_keys.{$id}"))) {
            return (string) $key;
        }

        if ($league->relationLoaded('sport')) {
            return $league->getRelation('sport')?->slug;
        }

        return null;
    }

    /** SportMatch → FixtureData. Jamoa nomlari FK'dan, bo'lmasa eski matndan. */
    private function toFixture(SportMatch $match, League $league): FixtureData
    {
        $home = $match->relationLoaded('homeTeam') ? $match->getRelation('homeTeam') : null;
        $away = $match->relationLoaded('awayTeam') ? $match->getRelation('awayTeam') : null;

        $status = FixtureData::isValidStatus((string) $match->status)
            ? (string) $match->status
            : FixtureData::normalizeStatus($match->status, null, $match->kickoff_at);

        return new FixtureData(
            externalId: $match->external_id ?: 'local:'.$match->getKey(),
            homeTeamName: (string) ($match->displayHomeTeam() ?? ''),
            awayTeamName: (string) ($match->displayAwayTeam() ?? ''),
            homeTeamLogo: $match->home_team_logo ?: $home?->logo,
            awayTeamLogo: $match->away_team_logo ?: $away?->logo,
            kickoffAt: ($match->kickoff_at ?? now())->copy()->utc(),
            status: $status,
            homeScore: $match->home_score_display,
            awayScore: $match->away_score_display,
            minute: $match->minute,
            league: $match->displayLeague() ?? $league->name,
            round: $match->round,
            venue: $match->venue,
            season: $match->season ?? $league->current_season,
        );
    }
}
