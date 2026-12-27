<?php

namespace App\Services\SportsData\Providers;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\SeasonMismatchException;
use App\Services\SportsData\Support\PoliteClient;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ESPN'ning ommaviy (kalitsiz) JSON endpointlari — loyihaning ASOSIY manbai.
 *
 * Uchta endpoint ishlatiladi (2026-12-21 da jonli tekshirilgan):
 *   1. /apis/v2/sports/{code}/standings              → turnir jadvali
 *   2. /apis/site/v2/sports/{code}/scoreboard?dates=  → fixture va jonli hisob
 *   3. /apis/site/v2/sports/{code}/summary?event=     → o'yin tafsilotlari
 *
 * `{code}` — `leagues.provider_code` ustunidagi qiymat: "soccer/eng.1",
 * "basketball/nba", "hockey/nhl" va h.k. (sport + liga birgalikda).
 *
 * MUHIM OGOHLANTIRISH: bu ESPN'ning o'z sayti ishlatadigan hujjatlashtirilmagan
 * endpoint — SLA yo'q, istalgan kuni tuzilma o'zgarishi mumkin. Shuning uchun
 * bu klass tuzilma kutilganidan farq qilsa JIM QOLMAYDI: ProviderException
 * otadi, toki sinxron komandasi bazadagi haqiqiy ma'lumotni "eskirgan" deb
 * o'chirib yubormasin.
 *
 * ESPN javobining ikkita tuzoq joyi bor, ikkalasi ham shu yerda hal qilinadi:
 *   - `standings` javobi ba'zi ligalarda bitta ro'yxat, ba'zilarida guruhlarga
 *     (`children[]`) bo'lingan — NBA/NFL/NHL/MLB konferensiyalari, UCL.
 *   - `scoreboard` SANA ORALIG'INI QO'LLAMAYDI (`dates=A-B` → 0 natija,
 *     tekshirilgan), shuning uchun fixtures() kun-ma-kun aylanadi.
 */
class EspnProvider implements SportsDataProvider
{
    /**
     * Jadval endpointi (`apis/v2`) — config'dagi `core_url` bilan almashtiriladi.
     * `site.api` va `site.web.api` hostlarining ikkalasi ham bir xil javob
     * qaytaradi (2026-12-21 da tekshirilgan).
     */
    public const BASE_V2 = 'https://site.api.espn.com/apis/v2/sports';

    /** Scoreboard va summary endpointlari (`apis/site/v2`) — config: `base_url`. */
    public const BASE_SITE = 'https://site.api.espn.com/apis/site/v2/sports';

    /** `teams.external_id` / `matches.external_id` uchun old qo'shimcha. */
    public const ID_PREFIX = 'espn:';

    /** Jadval soatiga bir marta o'zgaradi — 10 daqiqa kesh yetarli. */
    protected const TTL_STANDINGS = 600;

    /** Fixture (kelajak va o'tmish) — 5 daqiqa. */
    protected const TTL_FIXTURES = 300;

    /** Jonli hisob — 30 sekund (undan qisqasi manbani bezovta qiladi). */
    protected const TTL_LIVE = 30;

    /** O'yin tafsiloti (sostav, translyatsiya) — 5 daqiqa. */
    protected const TTL_DETAIL = 300;

    /**
     * fixtures() uchun eng katta oraliq (kun).
     *
     * Har bir kun = alohida HTTP so'rov, PoliteClient esa daqiqasiga ~20 ta
     * so'rovga ruxsat beradi. Undan kengi RateLimitedException bilan yarim
     * yo'lda uzilib qoladi — shuning uchun oldindan aniq xato beramiz.
     */
    protected const MAX_FIXTURE_DAYS = 60;

    /**
     * `children` daraxtining maksimal chuqurligi (NFL: konferensiya → divizion).
     * Cheksiz rekursiyadan himoya.
     */
    protected const MAX_GROUP_DEPTH = 4;

    /**
     * ESPN mavsum yilini QAYSI chetiga qarab beradigan sportlar.
     *
     * Jonli tekshiruv (2026-12-21):
     *   basketball/nba → season.year = 2027  (2026-27 mavsumi, OXIRGI yil)
     *   hockey/nhl     → season.year = 2027  (OXIRGI yil)
     *   soccer/eng.1   → season.year = 2026  (BIRINCHI yil)
     *   football/nfl   → season.year = 2026  (BIRINCHI yil)
     *
     * Ya'ni bitta "season.year" ni hamma joyda boshlanish yili deb olish
     * NBA/NHL uchun mavsumni bir yilga oldinga surib yuboradi.
     *
     * @var list<string>
     */
    protected const END_YEAR_SPORTS = ['basketball', 'hockey'];

    protected PoliteClient $client;

    /** Scoreboard/summary ildizi — config `base_url`. */
    protected string $baseSite;

    /** Standings ildizi — config `core_url`. */
    protected string $baseV2;

    /**
     * Cache TTL'lari (sekund), kalitlar: standings|fixtures|live|detail.
     *
     * @var array<string, int>
     */
    protected array $ttl;

    /**
     * $client berilmasa ESPN uchun moslangan sukut klient yasaladi.
     * (Konteyner ham, test ham `new EspnProvider()` deya oladi.)
     *
     * $config — `config('sports_data.providers.espn')`. SportsDataManager uni
     * nomli parametr sifatida uzatadi; bo'sh bo'lsa shu klassdagi konstantalar
     * ishlatiladi, ya'ni provider config'siz ham ishlaydi.
     *
     * @param  array<string, mixed>  $config
     */
    public function __construct(?PoliteClient $client = null, array $config = [])
    {
        $this->client = $client ?? new PoliteClient(
            perMinute: 20,
            defaultTtl: self::TTL_FIXTURES,
        );

        $this->baseSite = $this->baseUrl($config, 'base_url', self::BASE_SITE);
        $this->baseV2 = $this->baseUrl($config, 'core_url', self::BASE_V2);

        $cache = (array) ($config['cache'] ?? []);

        $this->ttl = [
            'standings' => $this->ttlFrom($cache, 'standings', self::TTL_STANDINGS),
            'fixtures' => $this->ttlFrom($cache, 'fixtures', self::TTL_FIXTURES),
            'live' => $this->ttlFrom($cache, 'live', self::TTL_LIVE),
            'detail' => $this->ttlFrom($cache, 'detail', self::TTL_DETAIL),
        ];
    }

    /**
     * Config'dagi ildiz URL — bo'sh yoki noto'g'ri tipda bo'lsa sukut qiymat.
     *
     * @param  array<string, mixed>  $config
     */
    protected function baseUrl(array $config, string $key, string $default): string
    {
        $value = $config[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            return $default;
        }

        return rtrim(trim($value), '/');
    }

    /**
     * @param  array<string, mixed>  $cache
     */
    protected function ttlFrom(array $cache, string $key, int $default): int
    {
        $value = $cache[$key] ?? null;

        // 0 yoki manfiy TTL — kesh butunlay o'chadi, bu manbani bombardimon
        // qilishga olib keladi; shuning uchun eng kamida 5 sekund
        return is_numeric($value) ? max(5, (int) $value) : $default;
    }

    public function name(): string
    {
        return 'espn';
    }

    /**
     * Faqat konfiguratsiya tekshiruvi — tarmoqqa chiqmaydi.
     */
    public function supports(League $league): bool
    {
        return Str::lower((string) $league->provider) === $this->name()
            && filled($league->provider_code);
    }

    /* ─────────────────────────────────────────────────────
     * 1. Turnir jadvali
     * ───────────────────────────────────────────────────── */

    /**
     * @return Collection<int, StandingRow>
     *
     * @throws ProviderException
     */
    public function standings(League $league, string $season): Collection
    {
        $this->assertSupported($league, 'standings');

        // Kubok/pley-off — jadval tushunchasi yo'q, bu xato emas
        if ($league->has_standings === false) {
            return collect();
        }

        $url = $this->endpoint($this->baseV2, $league, 'standings');
        $payload = $this->client->get($url, $this->standingsQuery($league, $season), $this->ttl['standings']);

        // Bo'sh javob = tuzilma o'zgargan yoki liga o'chirilgan. Bo'sh Collection
        // QAYTARMAYMIZ: sinxron komandasi uni "jadval tugadi" deb tushunib,
        // bazadagi 20 qatorni o'chirib yuborishi mumkin.
        if ($payload === []) {
            throw $this->structureException($url, 'standings_empty_payload', [
                'league' => $league->slug,
                'season' => $season,
            ]);
        }

        $this->assertSeason($league, $season, $payload, $url);

        $groups = $this->standingGroups($payload);

        // MUHIM (jonli tekshirilgan): EPL va La Liga javobida ham entries
        // ildizda emas, `children[0]` ichida keladi — lekin u GURUH EMAS,
        // mavsum tugunining nomi ("2026-27 English Premier League"). Uni guruh
        // deb yozsak, mavsum nomi o'zgarishi bilan unique kalit ham o'zgarib,
        // har safar dublikat jadval paydo bo'ladi.
        // Shuning uchun: guruh bitta bo'lsa — nomi BO'SH SATR.
        if (count($groups) === 1) {
            $groups[0]['name'] = '';
        }

        $rows = collect();

        foreach ($groups as $group) {
            foreach (array_values($group['entries']) as $index => $entry) {
                $row = $this->mapStandingEntry((array) $entry, $group['name'], $index, $this->teamIdPrefix($league));

                if ($row !== null) {
                    $rows->push($row);
                }
            }
        }

        // Javob keldi, lekin birorta ham qator ajratib bo'lmadi — ESPN tuzilmani
        // o'zgartirgan. Jim qolish = jadval sahifasining jimgina o'lishi.
        if ($rows->isEmpty()) {
            throw $this->structureException($url, 'standings_entries_not_found', [
                'league' => $league->slug,
                'season' => $season,
                'keys' => array_slice(array_keys($payload), 0, 10),
            ]);
        }

        // ESPN ba'zan bir jamoani ikki guruhda qaytaradi — DB'dagi
        // unique(league_id, season, group, team_id) indeksining DTO analogi
        return $rows->keyBy(fn (StandingRow $row) => $row->uniqueKey())->values();
    }

    /**
     * Jadval so'rovining query parametrlari.
     *
     * Joriy mavsum uchun ATAYIN bo'sh: aynan parametrsiz URL jonli tekshirilgan
     * (20 ta to'liq qator). `season` parametri faqat ARXIV mavsum so'ralganda
     * qo'shiladi — u holda parametrsiz so'rov baribir noto'g'ri (joriy) jadval
     * qaytarardi, shuning uchun urinib ko'rgan afzal.
     *
     * @return array<string, mixed>
     */
    protected function standingsQuery(League $league, string $season): array
    {
        $current = (string) $league->current_season;

        if ($season === '' || $season === $current) {
            return [];
        }

        $year = $this->seasonStartYear($season);

        if ($year === null) {
            return [];
        }

        // ESPN `season` parametri sport konvensiyasiga bo'ysunadi: NBA/NHL uchun
        // 2026-27 mavsumi "2027" deb so'raladi (season() izohiga qarang)
        return ['season' => $this->usesEndYear($league) ? $year + 1 : $year];
    }

    /**
     * Javob aynan so'ralgan mavsumniki ekanini tekshiradi.
     *
     * Yil jadval TUGUNIDAN (`standings.season`) olinadi, ildizdagi
     * `season.year` dan EMAS. Jonli tekshirilgan (2026-12-27): MLB ildizda
     * "2027" deydi, qatorlar esa tugagan 2026-mavsumniki.
     *
     * @param  array<mixed>  $payload
     *
     * @throws SeasonMismatchException
     */
    protected function assertSeason(League $league, string $season, array $payload, string $url): void
    {
        $expected = $this->seasonStartYear($season);
        $year = $this->standingsSeasonYear($payload);

        if ($expected === null) {
            return;
        }

        if ($year === null) {
            // Jim o'tkazmaymiz: maydon yo'qolsa mavsum himoyasi ham yo'qoladi
            Log::warning('EspnProvider: jadval javobida mavsum yili yo\'q, tekshirib bo\'lmadi', [
                'league' => $league->slug,
                'season' => $season,
                'url' => $url,
            ]);

            return;
        }

        $actual = $this->usesEndYear($league) ? $year - 1 : $year;

        if ($actual !== $expected) {
            throw SeasonMismatchException::make(
                $season,
                Str::contains($season, '-') ? $actual.'-'.($actual + 1) : (string) $actual,
                $url,
            );
        }
    }

    /**
     * Qatorlari bor birinchi jadval tugunining mavsum yili.
     *
     * @param  array<mixed>  $node
     */
    protected function standingsSeasonYear(array $node, int $depth = 0): ?int
    {
        if (data_get($node, 'standings.entries')) {
            $year = $this->toInt(data_get($node, 'standings.season'));

            if ($year > 0) {
                return $year;
            }
        }

        if ($depth >= self::MAX_GROUP_DEPTH) {
            return null;
        }

        foreach ((array) ($node['children'] ?? []) as $child) {
            $year = is_array($child) ? $this->standingsSeasonYear($child, $depth + 1) : null;

            if ($year !== null) {
                return $year;
            }
        }

        return null;
    }

    /**
     * Javobdagi guruhlarni yagona ko'rinishga keltiradi.
     *
     * Ikki format ham qo'llab-quvvatlanadi:
     *   (a) $payload['standings']['entries']            — bitta guruh (EPL, La Liga)
     *   (b) $payload['children'][i]['standings']['entries'] — guruhlarga bo'lingan
     *       (NBA/NFL/NHL/MLB konferensiyalari, UCL). Ichma-ich ham bo'lishi
     *       mumkin (konferensiya → divizion), shuning uchun rekursiya.
     *
     * @param  array<mixed>  $node
     * @return list<array{name: string, entries: array<mixed>}>
     */
    protected function standingGroups(array $node, string $inheritedName = '', int $depth = 0): array
    {
        $groups = [];

        $entries = data_get($node, 'standings.entries');

        if (is_array($entries) && $entries !== []) {
            $groups[] = [
                // Ildizdagi bitta guruh uchun nom BO'SH SATR bo'lishi shart —
                // NULL emas (StandingRow::$group izohiga qarang)
                'name' => $this->groupName($depth === 0 ? '' : ($node['name'] ?? $inheritedName)),
                'entries' => $entries,
            ];
        }

        $children = data_get($node, 'children');

        if (is_array($children) && $depth < self::MAX_GROUP_DEPTH) {
            foreach ($children as $child) {
                if (! is_array($child)) {
                    continue;
                }

                $name = (string) ($child['name'] ?? $child['abbreviation'] ?? $inheritedName);

                $groups = array_merge(
                    $groups,
                    $this->standingGroups($child, $name, $depth + 1),
                );
            }
        }

        return $groups;
    }

    /** `standings.group` ustuni 50 belgi — uzunini kesamiz. */
    protected function groupName(mixed $name): string
    {
        $clean = trim((string) $name);

        return $clean === '' ? '' : Str::limit($clean, 50, '');
    }

    /**
     * Bitta `entry` → StandingRow. Jamoa aniqlanmasa null (qator tashlab ketiladi).
     *
     * @param  array<mixed>  $entry
     */
    protected function mapStandingEntry(array $entry, string $group, int $index, string $idPrefix = self::ID_PREFIX): ?StandingRow
    {
        $team = (array) data_get($entry, 'team', []);

        $teamId = trim((string) data_get($team, 'id', ''));
        $teamName = trim((string) (data_get($team, 'displayName')
            ?? data_get($team, 'name')
            ?? data_get($team, 'shortDisplayName')
            ?? ''));

        // Id yoki nomsiz qator bilan jamoani bog'lab bo'lmaydi
        if ($teamId === '' || $teamName === '') {
            return null;
        }

        $stats = $this->statMap((array) data_get($entry, 'stats', []));

        $goalsFor = $this->statInt($stats, 'pointsFor');
        $goalsAgainst = $this->statInt($stats, 'pointsAgainst');

        $won = $this->statInt($stats, 'wins');
        $drawn = $this->statInt($stats, 'ties', 'draws');
        $lost = $this->statInt($stats, 'losses');

        $played = $this->statInt($stats, 'gamesPlayed') ?: $won + $drawn + $lost;

        return new StandingRow(
            externalTeamId: $idPrefix.$teamId,
            teamName: $teamName,
            teamLogo: $this->teamLogo($team),
            // `rank` faqat futbolda bor; NBA/NFL'da uning o'rniga `playoffSeed`.
            // Ikkalasi ham yo'q bo'lsa javobdagi tartibga tayanamiz (1 dan boshlab).
            position: $this->statInt($stats, 'rank', 'playoffSeed') ?: $index + 1,
            // NBA javobida `gamesPlayed` YO'Q (jonli tekshirilgan) — o'yinlar
            // sonini g'alaba/durang/mag'lubiyatdan hisoblaymiz
            played: $played,
            won: $won,
            // Futbolda durang; NBA'da bunday stat yo'q — 0 bo'lib qoladi
            drawn: $drawn,
            lost: $lost,
            goalsFor: $goalsFor,
            goalsAgainst: $goalsAgainst,
            // "+14" / "-3" ko'rinishida keladi; umuman yo'q bo'lsa o'zimiz hisoblaymiz
            goalDiff: isset($stats['pointDifferential'])
                ? $this->statInt($stats, 'pointDifferential')
                : $goalsFor - $goalsAgainst,
            points: $this->tournamentPoints($stats),
            form: $this->normalizeForm($stats['form'] ?? null),
            note: $this->standingNote($entry, $stats),
            group: $group,
            // Faqat o'yinlar soniga sig'gani: beysbolda qo'shimcha inning
            // mag'lubiyati `losses` ichida, uni ikkinchi marta sanamaymiz
            otLost: max(0, min($this->statInt($stats, 'otLosses', 'OTLosses'), $played - $won - $drawn - $lost)),
        );
    }

    /**
     * `stats` NOM-QIYMAT massivi: [{'name':'rank','displayValue':'1'}, ...].
     * Avval name => displayValue xaritasiga aylantiramiz, keyin o'qiymiz.
     *
     * @param  array<mixed>  $stats
     * @return array<string, string>
     */
    protected function statMap(array $stats): array
    {
        $map = [];

        foreach ($stats as $stat) {
            $name = trim((string) data_get($stat, 'name', ''));

            if ($name === '') {
                continue;
            }

            $value = data_get($stat, 'displayValue') ?? data_get($stat, 'value');

            if (is_array($value) || is_object($value)) {
                continue;
            }

            $map[$name] = (string) $value;
        }

        return $map;
    }

    /**
     * Birinchi mavjud statni int qilib qaytaradi; hech biri yo'q bo'lsa 0.
     *
     * @param  array<string, string>  $stats
     */
    protected function statInt(array $stats, string ...$names): int
    {
        foreach ($names as $name) {
            if (isset($stats[$name])) {
                return $this->toInt($stats[$name]);
            }
        }

        return 0;
    }

    /**
     * "+14", "-3", "1,234", "12.0" → int. Aylantirib bo'lmasa 0.
     */
    protected function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (! is_string($value)) {
            return 0;
        }

        $clean = str_replace([',', ' ', '+'], '', trim($value));

        return preg_match('/^-?\d+/', $clean, $m) === 1 ? (int) $m[0] : 0;
    }

    /**
     * Turnir ochkosi.
     *
     * TUZOQ (jonli tekshirilgan): `points` stat'i hamma sportda ochkoni
     * anglatmaydi. Futbolda u haqiqiy ochko ("37"), NBA'da esa o'yin boshiga
     * o'rtacha farq ("-10.0") — uni ochko deb yozsak, jadvalda manfiy ochkoli
     * jamoalar paydo bo'ladi.
     *
     * Shuning uchun faqat BUTUN son ko'rinishidagi qiymat qabul qilinadi:
     * kasr nuqtasi bo'lsa — bu ochko emas, o'rtacha ko'rsatkich.
     * (NFL/NBA jadvalida ochko tushunchasi yo'q — u yerda 0 to'g'ri qiymat.)
     *
     * @param  array<string, string>  $stats
     */
    protected function tournamentPoints(array $stats): int
    {
        $raw = trim((string) ($stats['points'] ?? ''));

        if ($raw === '' || str_contains($raw, '.')) {
            return 0;
        }

        return $this->toInt($raw);
    }

    /**
     * "WWDLW" — faqat W/D/L harflari, maks. 10 belgi (ustun chegarasi).
     * ESPN hamma ligada bermaydi, shuning uchun yo'q bo'lsa null.
     */
    protected function normalizeForm(mixed $form): ?string
    {
        $clean = strtoupper(preg_replace('/[^WDLTwdlt]/', '', (string) $form) ?? '');

        if ($clean === '') {
            return null;
        }

        // ESPN ba'zan durangni "T" (tie) deb beradi — loyihada "D" (draw)
        return substr(str_replace('T', 'D', $clean), 0, 10);
    }

    /**
     * Zona izohi: "Champions League", "Relegation".
     *
     * @param  array<mixed>  $entry
     * @param  array<string, string>  $stats
     */
    protected function standingNote(array $entry, array $stats): ?string
    {
        $note = trim((string) (data_get($entry, 'note.description') ?? $stats['note'] ?? ''));

        return $note === '' ? null : $note;
    }

    /**
     * Jamoa id'sining old qo'shimchasi: futbolda "espn:", boshqalarda "espn:nba:".
     *
     * NEGA: ESPN jamoa raqami faqat futbol ichida yagona. NBA, NFL, NHL va MLB
     * har biri 1 dan sanaydi — bitta "espn:15" ga Milwaukee Bucks, Atlanta
     * Braves va yana ikki jamoa tushib, bazada bitta jamoaga aylanib qolgan edi.
     */
    protected function teamIdPrefix(League $league): string
    {
        [$sport, $code] = array_pad(explode('/', Str::lower(trim((string) $league->provider_code, '/')), 2), 2, '');

        return $sport === 'soccer' || $code === '' ? self::ID_PREFIX : self::ID_PREFIX.$code.':';
    }

    /**
     * @param  array<mixed>  $team
     */
    protected function teamLogo(array $team): ?string
    {
        $logo = data_get($team, 'logos.0.href') ?? data_get($team, 'logo');

        $logo = trim((string) (is_string($logo) ? $logo : ''));

        return $logo === '' ? null : $logo;
    }

    /* ─────────────────────────────────────────────────────
     * 2. Fixture — kun-ma-kun
     * ───────────────────────────────────────────────────── */

    /**
     * @return Collection<int, FixtureData>
     *
     * @throws ProviderException
     */
    public function fixtures(League $league, CarbonPeriod $period): Collection
    {
        $this->assertSupported($league, 'fixtures');

        $days = [];

        foreach ($period as $date) {
            $days[] = Carbon::parse($date)->format('Ymd');

            if (count($days) > self::MAX_FIXTURE_DAYS) {
                throw new ProviderException(
                    'ESPN scoreboard sana oralig\'ini qo\'llamaydi, har bir kun alohida so\'rov: '
                    .self::MAX_FIXTURE_DAYS.' kundan uzun oraliq berilmasin',
                    [
                        'league' => $league->slug,
                        'reason' => 'period_too_wide',
                        'max_days' => self::MAX_FIXTURE_DAYS,
                    ],
                );
            }
        }

        $fixtures = collect();

        // DIQQAT: `dates=A-B` oralig'i 0 natija qaytaradi (tekshirilgan),
        // shuning uchun har bir kun uchun alohida so'rov
        foreach (array_unique($days) as $day) {
            foreach ($this->scoreboard($league, $day, $this->ttl['fixtures']) as $fixture) {
                $fixtures->push($fixture);
            }
        }

        // Chegaradosh kunlar bir o'yinni ikki marta qaytarishi mumkin
        // (ESPN kunni AQSh vaqti bo'yicha kesadi) — dublikatni olib tashlaymiz
        return $fixtures->keyBy(fn (FixtureData $fixture) => $fixture->externalId)->values();
    }

    /* ─────────────────────────────────────────────────────
     * 3. Jonli hisob
     * ───────────────────────────────────────────────────── */

    /**
     * @return Collection<int, FixtureData>
     *
     * @throws ProviderException
     */
    public function liveScores(League $league): Collection
    {
        $this->assertSupported($league, 'liveScores');

        $now = Carbon::now('UTC');
        $days = [$now->format('Ymd')];

        // ESPN kunni AQSh vaqti bo'yicha kesadi: NBA/NFL o'yinlari UTC bo'yicha
        // ertalab tugaydi va "kechagi" kunga tegishli bo'ladi. Shuning uchun
        // UTC tush yarmigacha kechagi kun ham so'raladi (maksimum 2 so'rov).
        if ($now->hour < 12) {
            $days[] = $now->copy()->subDay()->format('Ymd');
        }

        $live = collect();

        foreach ($days as $day) {
            foreach ($this->scoreboard($league, $day, $this->ttl['live']) as $fixture) {
                // Shartnoma talabi: natijadagi HAMMA element 'live' bo'lsin.
                // Yangi tugagan o'yinlarni fixtures() sinxroni yopadi.
                if ($fixture->isLive()) {
                    $live->push($fixture);
                }
            }
        }

        return $live->keyBy(fn (FixtureData $fixture) => $fixture->externalId)->values();
    }

    /**
     * Bitta kunning scoreboard'i → FixtureData ro'yxati.
     *
     * Bo'sh javob bu yerda XATO EMAS: o'sha kuni o'yin bo'lmagan bo'lishi
     * mumkin (chempionat tanaffusi, dam olish kuni).
     *
     * @return list<FixtureData>
     *
     * @throws ProviderException
     */
    protected function scoreboard(League $league, string $day, int $ttl): array
    {
        $url = $this->endpoint($this->baseSite, $league, 'scoreboard');
        $payload = $this->client->get($url, ['dates' => $day], $ttl);

        if ($payload === []) {
            return [];
        }

        $events = data_get($payload, 'events');

        if (! is_array($events)) {
            throw $this->structureException($url, 'scoreboard_events_not_found', [
                'league' => $league->slug,
                'dates' => $day,
                'keys' => array_slice(array_keys($payload), 0, 10),
            ]);
        }

        // Liga nomi javobda bor, lekin DB'dagi nom ustunroq (tarjima/qisqartma)
        $leagueName = $league->name ?: (string) data_get($payload, 'leagues.0.name');

        $fixtures = [];

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $fixture = $this->mapEvent($event, $league, $leagueName);

            if ($fixture !== null) {
                $fixtures[] = $fixture;
            }
        }

        return $fixtures;
    }

    /**
     * Bitta `event` → FixtureData. Jamoalar yoki id aniqlanmasa null.
     *
     * @param  array<mixed>  $event
     */
    protected function mapEvent(array $event, League $league, ?string $leagueName): ?FixtureData
    {
        $eventId = trim((string) data_get($event, 'id', ''));

        if ($eventId === '') {
            return null;
        }

        $competition = (array) data_get($event, 'competitions.0', []);

        [$home, $away] = $this->splitCompetitors((array) data_get($competition, 'competitors', []));

        if ($home === null || $away === null) {
            return null;
        }

        $homeName = $this->competitorName($home);
        $awayName = $this->competitorName($away);

        if ($homeName === '' || $awayName === '') {
            return null;
        }

        $kickoffAt = Carbon::parse(
            (string) (data_get($competition, 'date') ?? data_get($event, 'date'))
        )->utc();

        // Surish/bekor qilish FAQAT `status.type.name` da ko'rinadi, `state` da emas
        $status = FixtureData::normalizeStatus(
            data_get($competition, 'status.type.state') ?? data_get($event, 'status.type.state'),
            data_get($competition, 'status.type.name') ?? data_get($event, 'status.type.name'),
            $kickoffAt,
        );

        // Boshlanmagan/bekor qilingan o'yinda ESPN "0" yozadi — bizda null
        // bo'lishi shart, aks holda 0:0 durrang bilan aralashib ketadi
        $hasScore = in_array($status, [FixtureData::STATUS_LIVE, FixtureData::STATUS_FINISHED], true);

        return new FixtureData(
            externalId: self::ID_PREFIX.$eventId,
            homeTeamName: $homeName,
            awayTeamName: $awayName,
            homeTeamLogo: $this->teamLogo((array) data_get($home, 'team', [])),
            awayTeamLogo: $this->teamLogo((array) data_get($away, 'team', [])),
            kickoffAt: $kickoffAt,
            status: $status,
            homeScore: $hasScore ? $this->parseScore(data_get($home, 'score')) : null,
            awayScore: $hasScore ? $this->parseScore(data_get($away, 'score')) : null,
            minute: $status === FixtureData::STATUS_LIVE ? $this->parseMinute($competition, $event) : null,
            league: $leagueName,
            round: $this->round($competition, $event),
            venue: $this->venue($competition),
            season: $this->season($league, $event),
        );
    }

    /**
     * Uy egasi va mehmonni ajratadi.
     *
     * DIQQAT: competitors[0] DOIM uy egasi emas — `homeAway` maydoni hal qiladi.
     * U umuman bo'lmasa (ba'zi neytral maydon o'yinlari) tartibga tayanamiz.
     *
     * @param  array<mixed>  $competitors
     * @return array{0: array<mixed>|null, 1: array<mixed>|null}
     */
    protected function splitCompetitors(array $competitors): array
    {
        $home = null;
        $away = null;

        foreach ($competitors as $competitor) {
            if (! is_array($competitor)) {
                continue;
            }

            $side = Str::lower((string) data_get($competitor, 'homeAway', ''));

            if ($side === 'home' && $home === null) {
                $home = $competitor;
            } elseif ($side === 'away' && $away === null) {
                $away = $competitor;
            }
        }

        if ($home !== null && $away !== null) {
            return [$home, $away];
        }

        $ordered = array_values(array_filter($competitors, 'is_array'));

        return [
            $home ?? ($ordered[0] ?? null),
            $away ?? ($ordered[1] ?? null),
        ];
    }

    /**
     * @param  array<mixed>  $competitor
     */
    protected function competitorName(array $competitor): string
    {
        return trim((string) (data_get($competitor, 'team.displayName')
            ?? data_get($competitor, 'team.name')
            ?? data_get($competitor, 'team.shortDisplayName')
            ?? ''));
    }

    /**
     * Hisob "2" matn, ba'zan {value: 2, displayValue: "2"} obyekt ko'rinishida keladi.
     */
    protected function parseScore(mixed $raw): ?int
    {
        if (is_array($raw)) {
            $raw = $raw['value'] ?? $raw['displayValue'] ?? null;
        }

        if (is_int($raw)) {
            return $raw;
        }

        if (is_float($raw)) {
            return (int) $raw;
        }

        if (! is_string($raw)) {
            return null;
        }

        $clean = trim($raw);

        return preg_match('/^\d+$/', $clean) === 1 ? (int) $clean : null;
    }

    /**
     * Jonli o'yin daqiqasi.
     *
     * Futbolda `displayClock` = "67'" yoki "45'+2" — daqiqani shundan olamiz.
     * NBA/NHL'da esa u chorak ichidagi teskari sanoq ("10:30") — bunda daqiqa
     * tushunchasi yo'q, null qaytaramiz (aks holda 10-daqiqa deb yozilardi).
     *
     * @param  array<mixed>  $competition
     * @param  array<mixed>  $event
     */
    protected function parseMinute(array $competition, array $event): ?int
    {
        $clock = trim((string) (data_get($competition, 'status.displayClock')
            ?? data_get($event, 'status.displayClock')
            ?? ''));

        if ($clock === '' || str_contains($clock, ':')) {
            return null;
        }

        if (preg_match('/(\d+)/', $clock, $m) !== 1) {
            return null;
        }

        $minute = (int) $m[1];

        // `minute` ustuni unsignedSmallInteger; 200 dan katta qiymat — parse xatosi
        return $minute > 0 && $minute <= 200 ? $minute : null;
    }

    /**
     * Tur: futbolda "Matchday 17" (`notes[0].headline`), NFL'da hafta raqami.
     * Ustun maks. 50 belgi.
     *
     * @param  array<mixed>  $competition
     * @param  array<mixed>  $event
     */
    protected function round(array $competition, array $event): ?string
    {
        $round = trim((string) (data_get($competition, 'notes.0.headline')
            ?? data_get($event, 'notes.0.headline')
            ?? ''));

        if ($round === '') {
            $week = $this->toInt(data_get($event, 'week.number') ?? data_get($competition, 'week.number'));
            $round = $week > 0 ? "Week {$week}" : '';
        }

        return $round === '' ? null : Str::limit($round, 50, '');
    }

    /**
     * @param  array<mixed>  $competition
     */
    protected function venue(array $competition): ?string
    {
        $venue = trim((string) (data_get($competition, 'venue.fullName')
            ?? data_get($competition, 'venue.shortName')
            ?? ''));

        return $venue === '' ? null : $venue;
    }

    /**
     * Mavsumni League::$current_season FORMATIDA qaytaradi.
     *
     * ESPN faqat boshlanish yilini beradi (`season.year`), loyihada esa liga
     * ikki xil formatda bo'lishi mumkin: "2026-2027" (futbol) yoki "2026"
     * (NFL/MLB). Formatni liganing o'z qiymatidan nusxa olamiz.
     *
     * @param  array<mixed>  $event
     */
    protected function season(League $league, array $event): ?string
    {
        $splitFormat = Str::contains((string) $league->current_season, '-');

        // 1. Eng ishonchli manba — `season.slug`: futbolda u mavsumni o'zi
        // yozib beradi ("2026-27-english-premier-league"). NBA/NHL'da esa
        // slug faqat "regular-season" bo'ladi, ya'ni bu yo'l ishlamaydi.
        $slugYear = $this->slugSeasonYear((string) data_get($event, 'season.slug', ''));

        if ($slugYear !== null) {
            return $splitFormat ? $slugYear.'-'.($slugYear + 1) : (string) $slugYear;
        }

        $year = $this->toInt(data_get($event, 'season.year'));

        if ($year <= 0) {
            return $league->current_season;
        }

        if (! $splitFormat) {
            return (string) $year;
        }

        // 2. Slug yordam bermadi — sport bo'yicha konvensiya.
        // NBA/NHL `season.year` da mavsumning OXIRGI yilini beradi
        // (2026-27 → 2027), futbol/NFL esa birinchi yilini (2026-27 → 2026).
        $startYear = $this->usesEndYear($league) ? $year - 1 : $year;

        return $startYear.'-'.($startYear + 1);
    }

    /**
     * "2026-27-english-premier-league" → 2026. Yil oralig'i yo'q bo'lsa null.
     *
     * Faqat ANIQ oraliq ("YYYY-YY" yoki "YYYY-YYYY") qabul qilinadi: shunchaki
     * bitta yil ("2026-playoffs") boshlanish yilimi yoki tugash yilimi —
     * noma'lum, shuning uchun u holda sport konvensiyasiga tushamiz.
     */
    protected function slugSeasonYear(string $slug): ?int
    {
        return preg_match('/(\d{4})-(\d{2}|\d{4})(?!\d)/', $slug, $m) === 1
            ? (int) $m[1]
            : null;
    }

    /**
     * Shu liga sportida ESPN mavsumning OXIRGI yilini beradimi?
     * `provider_code` ning sport qismiga qarab aniqlanadi: "basketball/nba".
     */
    protected function usesEndYear(League $league): bool
    {
        $sport = Str::lower(Str::before(trim((string) $league->provider_code, '/'), '/'));

        return in_array($sport, self::END_YEAR_SPORTS, true);
    }

    /**
     * "2026-2027" yoki "2026" → 2026. Aniqlanmasa null.
     */
    protected function seasonStartYear(string $season): ?int
    {
        return preg_match('/(\d{4})/', $season, $m) === 1 ? (int) $m[1] : null;
    }

    /* ─────────────────────────────────────────────────────
     * 4. O'yin tafsiloti
     * ───────────────────────────────────────────────────── */

    /**
     * @throws ProviderException
     */
    public function matchDetail(SportMatch $match): ?MatchDetailData
    {
        // Boshqa provider'dan kelgan o'yin — bizning ishimiz emas
        if (filled($match->external_source) && Str::lower((string) $match->external_source) !== $this->name()) {
            return null;
        }

        $league = $this->leagueOf($match);

        if ($league === null || ! $this->supports($league)) {
            return null;
        }

        $eventId = $this->eventId($match);

        if ($eventId === null) {
            return null;
        }

        $url = $this->endpoint($this->baseSite, $league, 'summary');
        $ttl = $match->status === FixtureData::STATUS_LIVE ? $this->ttl['live'] : $this->ttl['detail'];

        try {
            $payload = $this->client->get($url, ['event' => $eventId], $ttl);
        } catch (ProviderException $e) {
            // 404 = manbada bunday o'yin yo'q. Shartnoma bo'yicha bu null,
            // qolgan hamma xato (5xx, JSON emas, 429) yuqoriga uchadi.
            if (($e->context()['status'] ?? null) === 404) {
                return null;
            }

            throw $e;
        }

        if ($payload === []) {
            return null;
        }

        // Bloklar bo'sh bo'lishi XATO EMAS: ESPN sostavni o'yindan ~1 soat
        // oldin beradi, keyEvents esa faqat o'yin boshlangach paydo bo'ladi
        return new MatchDetailData(
            lineups: (array) (data_get($payload, 'rosters') ?? []),
            lastFiveGames: (array) (data_get($payload, 'lastFiveGames') ?? []),
            broadcasts: (array) (data_get($payload, 'broadcasts') ?? data_get($payload, 'header.competitions.0.broadcasts') ?? []),
            standings: $this->detailStandings($payload),
            events: (array) (data_get($payload, 'keyEvents') ?? data_get($payload, 'commentary') ?? []),
            odds: $this->detailOdds($payload),
            // H2H — `seasonseries`. Jonli tekshirilgan (2026-12-22): har bir
            // element `summary` ("AVL leads series 3-0-2"), `seriesScore` va
            // `events[]` (ichida `competitors[]` + `score`) beradi.
            h2h: (array) (data_get($payload, 'seasonseries') ?? []),
        );
    }

    /**
     * Match sahifasidagi mini-jadval — XOM massiv (StandingRow[] emas).
     *
     * @param  array<mixed>  $payload
     * @return array<int|string, mixed>
     */
    protected function detailStandings(array $payload): array
    {
        $groups = data_get($payload, 'standings.groups');

        if (is_array($groups) && $groups !== []) {
            return $groups;
        }

        // Guruhsiz liga: `standings.entries` to'g'ridan-to'g'ri keladi —
        // view bir xil ko'rinish kutishi uchun bitta guruhga o'raymiz
        $entries = data_get($payload, 'standings.entries');

        if (is_array($entries) && $entries !== []) {
            return [(array) data_get($payload, 'standings', [])];
        }

        return [];
    }

    /**
     * Koeffitsiyentlar. null = provider bermadi (bo'sh massivdan farqli).
     *
     * @param  array<mixed>  $payload
     * @return array<int|string, mixed>|null
     */
    protected function detailOdds(array $payload): ?array
    {
        $odds = data_get($payload, 'pickcenter');

        return is_array($odds) && $odds !== [] ? $odds : null;
    }

    /**
     * O'yinning ESPN id'si: "espn:401671800" → "401671800".
     */
    protected function eventId(SportMatch $match): ?string
    {
        $externalId = trim((string) $match->external_id);

        if ($externalId === '') {
            return null;
        }

        $id = Str::after($externalId, self::ID_PREFIX);

        // ESPN id'si faqat raqamlardan iborat; boshqasi — begona manba id'si
        return preg_match('/^\d+$/', $id) === 1 ? $id : null;
    }

    /**
     * O'yinning ligasi. preventLazyLoading yoqilgani uchun yuklanmagan
     * relation'ga tegmaymiz — kerak bo'lsa aniq so'rov bilan olamiz.
     */
    protected function leagueOf(SportMatch $match): ?League
    {
        if ($match->relationLoaded('league')) {
            $league = $match->getRelation('league');

            return $league instanceof League ? $league : null;
        }

        if (! $match->league_id) {
            return null;
        }

        return League::find($match->league_id);
    }

    /* ─────────────────────────────────────────────────────
     * Umumiy yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * "https://.../sports/soccer/eng.1/standings" ko'rinishidagi URL.
     */
    protected function endpoint(string $base, League $league, string $path): string
    {
        $code = trim((string) $league->provider_code, " \t\n\r\0\x0B/");

        return "{$base}/{$code}/{$path}";
    }

    /**
     * Driver bu liga bilan ishlay olmasa — jim qolmaymiz.
     *
     * @throws ProviderException
     */
    protected function assertSupported(League $league, string $method): void
    {
        if ($this->supports($league)) {
            return;
        }

        throw new ProviderException(
            "EspnProvider::{$method}() — \"{$league->name}\" ligasi bu driver bilan ishlamaydi "
            .'(provider yoki provider_code mos emas)',
            [
                'league' => $league->slug,
                'provider' => $league->provider,
                'provider_code' => $league->provider_code,
                'reason' => 'unsupported_league',
            ],
        );
    }

    /**
     * Manba tuzilmasi kutilganidan farq qildi — bu ENG XAVFLI holat,
     * chunki HTTP 200 keladi. Shuning uchun alohida, aniq xato.
     *
     * @param  array<string, mixed>  $extra
     */
    protected function structureException(string $url, string $reason, array $extra = []): ProviderException
    {
        return new ProviderException(
            "ESPN javobining tuzilmasi kutilganidan farq qiladi ({$reason}): {$url}",
            array_merge([
                'url' => $url,
                'host' => (string) (parse_url($url, PHP_URL_HOST) ?: 'unknown'),
                'provider' => $this->name(),
                'reason' => $reason,
            ], $extra),
        );
    }
}
