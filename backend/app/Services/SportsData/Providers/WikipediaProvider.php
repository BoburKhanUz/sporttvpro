<?php

namespace App\Services\SportsData\Providers;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Support\HtmlTableParser;
use App\Services\SportsData\Support\PoliteClient;
use Carbon\CarbonPeriod;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Wikipedia driver — ESPN QOPLAMAGAN ligalar uchun turnir jadvali scraper'i.
 *
 * Birinchi navbatda O'ZBEKISTON SUPERLIGASI uchun: ESPN'da `soccer/uzb.1`
 * endpointi mavjud, lekin BO'SH javob qaytaradi (tekshirilgan), shuning uchun
 * yagona ishonchli ommaviy manba — uz.wikipedia.org maqolasi.
 *
 * Manba (tekshirilgan, kalit kerak emas):
 *   GET https://uz.wikipedia.org/w/api.php
 *       ?action=parse&page={sahifa}&prop=text&format=json
 *   Javob: `parse.text.*` — sahifaning tayyor HTML'i.
 *
 * ────────────────────────────────────────────────────────────────────────
 * ⚠ ATRIBUT MAJBURIY — LITSENZIYA TALABI
 * ────────────────────────────────────────────────────────────────────────
 * Wikipedia matni CC BY-SA litsenziyasida tarqatiladi. Sport natijalari
 * (raqamlar) — faktlar va mualliflik huquqi obyekti emas, LEKIN biz jadvalni
 * aynan Vikipediyadan olayotganimiz uchun manbani KO'RSATISHIMIZ SHART.
 *
 * Shuning uchun bu driver bergan jadval ko'rsatilgan HAR BIR sahifada
 * quyidagi matn bo'lishi SHART:
 *
 *     Manba: Vikipediya — <a href="{sourceUrl}" rel="nofollow noopener">
 *                           {maqola nomi}</a> (CC BY-SA 4.0)
 *
 * Havolani olish uchun `attribution($league, $season)` yoki `sourceUrl()`
 * metodidan foydalaning — ular tarmoqqa chiqmaydi, faqat `provider_code` dan
 * URL yasaydi, ya'ni ularni view/controller'da bemalol chaqirish mumkin.
 *
 * DIQQAT: havola ataylab `StandingRow->note` ga YOZILMAYDI — `note` ni
 * `Standing::$zone` accessor'i zona rangini aniqlashda o'qiydi va u yerga URL
 * tushsa, jadvaldagi "Chempionlar ligasi / tushib ketish" belgilari buziladi.
 * Shu sabab atribut provider metadata'sida saqlanadi.
 * ────────────────────────────────────────────────────────────────────────
 *
 * CHEKLOVLAR (bu XATO EMAS, shunday mo'ljallangan):
 *   - `fixtures()` va `liveScores()` — bo'sh Collection. Vikipediyada o'yin
 *     kalendari ishonchli, mashina o'qiydigan ko'rinishda yo'q; jonli hisob
 *     esa umuman yo'q (maqola qo'lda tahrirlanadi, kechikish soatlab).
 *   - `matchDetail()` — null.
 *
 * PARSING MO'RTLIGI: maqola tuzilmasi istalgan kuni o'zgarishi mumkin
 * (redaktor jadvalni almashtirsa). Shuning uchun jadval topilmasa jim `[]`
 * EMAS, `ProviderException` otiladi — monitoring buni ko'rsin.
 */
class WikipediaProvider implements SportsDataProvider
{
    /** `leagues.provider` va `standings.source` ustunlariga yoziladigan qiymat. */
    public const NAME = 'wikipedia';

    /** Sahifa tili `provider_code` da ko'rsatilmasa shu ishlatiladi. */
    protected const DEFAULT_LANG = 'uz';

    /**
     * Cache TTL (sekund). Vikipediya jadvali kuniga bir necha marta
     * yangilanadi — soatlik kesh ham yetarli, ham manbaga hurmat.
     */
    protected const CACHE_TTL = 3600;

    /** Turnir jadvali deb qabul qilinadigan minimal qator soni. */
    protected const MIN_ROWS = 8;

    /** Maksimal qator soni — undan ko'pi natijalar matritsasi/arxiv jadvali. */
    protected const MAX_ROWS = 24;

    /** Shundan qisqa <a> matni jamoa nomi deb qabul qilinmaydi. */
    protected const MIN_TEAM_NAME = 3;

    /** `wikitable` klassli jadvallarni topadigan XPath. */
    protected const WIKITABLE_XPATH =
        "//table[contains(concat(' ', normalize-space(@class), ' '), ' wikitable ')]";

    /**
     * Sarlavha katakchalarini topadigan XPath — FAQAT bitta ham `td` si yo'q
     * qatorlar, ya'ni sof sarlavha qatorlari.
     *
     * NEGA SHUNDAY: uz.wikipedia turnir jadvalida jamoa nomi ham `<th>` ichida
     * turadi ("<td>1</td><th>Neftchi</th><td>30</td>..."). Agar hamma `th` ni
     * olsak, jamoa nomini sarlavha deb qayta yozib yuborardik.
     *
     * Yo'l BEVOSITA farzandlar orqali yurganiga e'tibor bering — shunda katak
     * ichidagi uya jadvallarning sarlavhalari tegmaydi.
     */
    protected const HEADER_CELL_XPATH =
        './tr[not(td)]/th | ./thead/tr[not(td)]/th | ./tbody/tr[not(td)]/th';

    /**
     * Kanonik ustun kaliti → HtmlTableParser ANIQ tanidigan inglizcha yorliq.
     *
     * Biz sarlavhani shu yorliqqa almashtiramiz va keyin jadvalni parser'ga
     * beramiz — ya'ni ustunlarni o'zimiz aniqlab, parser'ning HEADER_MAP'iga
     * tayyor, bir ma'noli qiymat uzatamiz.
     *
     * @var array<string, string>
     */
    protected const CANONICAL_LABELS = [
        'position' => 'Pos',
        'team' => 'Team',
        'played' => 'Pld',
        'won' => 'W',
        'drawn' => 'D',
        'lost' => 'L',
        'goals_for' => 'GF',
        'goals_against' => 'GA',
        'goal_diff' => 'GD',
        'points' => 'Pts',
        'note' => 'Note',
    ];

    /**
     * Normallashtirilgan sarlavha matni → kanonik ustun kaliti.
     *
     * Bu ro'yxat HtmlTableParser::HEADER_MAP ning O'RNINI BOSMAYDI, uni
     * TO'LDIRADI: uz.wikipedia o'zbekcha to'liq so'zlarni boshqacha yozadi
     * ("Gollar urilgan", "Gol farq", "Ochkolar") va parser ularni tanimaydi.
     *
     * @var array<string, string>
     */
    protected const HEADER_ALIASES = [
        // ── O'rin ──
        "o'rin" => 'position', 'orin' => 'position', 'pos' => 'position',
        'position' => 'position', 'rank' => 'position', '#' => 'position',
        '№' => 'position', 'no' => 'position', 'место' => 'position',

        // ── Jamoa ──
        'jamoa' => 'team', 'jamoalar' => 'team', 'klub' => 'team',
        'klublar' => 'team', 'klub nomi' => 'team', 'team' => 'team',
        'teams' => 'team', 'club' => 'team', 'clubs' => 'team',
        'команда' => 'team', 'клуб' => 'team',

        // ── O'yin ──
        "o'yinlar" => 'played', "o'yin" => 'played', "o'yn" => 'played',
        "o'y" => 'played', "o'" => 'played', 'oyinlar' => 'played',
        'oyin' => 'played', "o'ynalgan" => 'played', 'pld' => 'played',
        'pl' => 'played', 'p' => 'played', 'mp' => 'played', 'gp' => 'played',
        'played' => 'played', 'matches' => 'played', 'games' => 'played',
        'игры' => 'played', 'игр' => 'played', 'матчи' => 'played', 'и' => 'played',

        // ── G'alaba ──
        "g'alaba" => 'won', "g'alabalar" => 'won', "g'" => 'won',
        'galaba' => 'won', 'w' => 'won', 'won' => 'won', 'win' => 'won',
        'wins' => 'won', 'в' => 'won', 'победы' => 'won', 'выигрыши' => 'won',

        // ── Durang ──
        'durang' => 'drawn', 'duranglar' => 'drawn', 'dur' => 'drawn',
        'd' => 'drawn', 'draw' => 'drawn', 'draws' => 'drawn',
        'drawn' => 'drawn', 'tied' => 'drawn', 'ничьи' => 'drawn', 'н' => 'drawn',

        // ── Mag'lubiyat ──
        "mag'lubiyat" => 'lost', "mag'lubiyatlar" => 'lost', "mag'" => 'lost',
        'maglubiyat' => 'lost', 'm' => 'lost', 'l' => 'lost', 'lost' => 'lost',
        'loss' => 'lost', 'losses' => 'lost', 'поражения' => 'lost', 'п' => 'lost',

        // ── Urilgan gol ──
        'gollar urilgan' => 'goals_for', 'urilgan gollar' => 'goals_for',
        'urilgan gol' => 'goals_for', 'urilgan' => 'goals_for',
        "to'plar urilgan" => 'goals_for', 'gu' => 'goals_for', 'ug' => 'goals_for',
        'goals for' => 'goals_for', 'scored' => 'goals_for', 'for' => 'goals_for',
        'f' => 'goals_for', 'забитые' => 'goals_for', 'зм' => 'goals_for',
        'зг' => 'goals_for',

        // ── O'tkazilgan gol ──
        "gollar o'tkazilgan" => 'goals_against', "o'tkazilgan gollar" => 'goals_against',
        "o'tkazilgan gol" => 'goals_against', "o'tkazilgan" => 'goals_against',
        "go'" => 'goals_against', 'go' => 'goals_against', 'ga' => 'goals_against',
        'goals against' => 'goals_against', 'conceded' => 'goals_against',
        'against' => 'goals_against', 'a' => 'goals_against',
        'пропущенные' => 'goals_against', 'пм' => 'goals_against', 'пг' => 'goals_against',

        // ── Gol farqi ──
        'gol farq' => 'goal_diff', 'gol farqi' => 'goal_diff',
        'gollar farqi' => 'goal_diff', 'farq' => 'goal_diff', 'gd' => 'goal_diff',
        'dif' => 'goal_diff', 'diff' => 'goal_diff', 'difference' => 'goal_diff',
        'goal difference' => 'goal_diff', '+/-' => 'goal_diff', '±' => 'goal_diff',
        'разница' => 'goal_diff', 'рм' => 'goal_diff', 'рг' => 'goal_diff',

        // ── Ochko ──
        'ochkolar' => 'points', 'ochko' => 'points', 'ochkolari' => 'points',
        'ball' => 'points', 'ballar' => 'points', 'pts' => 'points',
        'pt' => 'points', 'points' => 'points', 'point' => 'points',
        'очки' => 'points', 'оч' => 'points', 'о' => 'points',

        // ── Zona izohi ──
        'kvalifikatsiya yoki chiqish' => 'note', 'kvalifikatsiya' => 'note',
        'izoh' => 'note', 'izohlar' => 'note', 'qayd' => 'note',
        'eslatma' => 'note', 'note' => 'note', 'notes' => 'note',
        'qualification' => 'note', 'qualification or relegation' => 'note',
        'promotion or relegation' => 'note', 'примечание' => 'note',
        'примечания' => 'note',
    ];

    /**
     * IKKI MA'NOLI qisqartmalar — chapdan o'ngga, BIRINCHI BAND BO'LMAGAN
     * nomzod tanlanadi.
     *
     * Bu eng xavfli joy, chunki bir xil harf tilga qarab teskari ma'no beradi:
     *
     *   "GF" → ingliz Vikipediyasida "goals for" (urilgan gol),
     *          o'zbek Vikipediyasida esa "Gol farq" (gol FARQI).
     *   "O"  → o'zbekchada "Ochko", lekin "Oʻ" (tutuq bilan) — "Oʻyin".
     *
     * Tartib qoidasi muammoni o'zi hal qiladi: o'zbek jadvalida GU (urilgan)
     * GF dan OLDIN turgani uchun `goals_for` band bo'lib qoladi va GF
     * `goal_diff` ga tushadi; ingliz jadvalida esa GF birinchi kelib
     * `goals_for` ni oladi, GD esa alohida ustun sifatida keladi.
     *
     * @var array<string, array<int, string>>
     */
    protected const AMBIGUOUS_ALIASES = [
        'gf' => ['goals_for', 'goal_diff'],
        'o' => ['played', 'points'],
        'g' => ['won', 'goals_for'],
    ];

    /**
     * Turnir jadvali deb tan olinishi uchun MAJBURIY ustunlar.
     * HtmlTableParser sarlavhalarni shu kalitlarga keltiradi.
     *
     * @var array<int, string>
     */
    protected const REQUIRED_COLUMNS = ['points', 'played'];

    /** Zona izohi yozilishi mumkin bo'lgan ustun kalitlari. */
    protected const NOTE_KEYS = [
        'note', 'notes', 'izoh', 'izohlar', 'qayd', 'eslatma',
        'примечание', 'примечания',
    ];

    /** Forma ("WWDLW") ustuni kalitlari. */
    protected const FORM_KEYS = ['form', 'forma', 'oxirgi_5', 'форма'];

    /** Jadval qatori emas, yakuniy/ajratgich qator ekanini bildiruvchi matnlar. */
    protected const SKIP_TEAM_NAMES = [
        'jami', 'jami:', 'total', 'итого', 'всего', 'jamoa', 'team', 'klub',
    ];

    protected PoliteClient $client;

    protected HtmlTableParser $parser;

    public function __construct(?PoliteClient $client = null, ?HtmlTableParser $parser = null)
    {
        /*
         * Vikipediyaga ESPN'dan ko'ra YUMSHOQROQ murojaat qilamiz: sahifa og'ir
         * (yuzlab KB HTML) va jadval soatiga bir marta o'zgaradi, shuning uchun
         * daqiqasiga 10 so'rov ham ortig'i bilan yetadi.
         */
        $this->client = $client ?? new PoliteClient(
            perMinute: 10,
            maxRetries: 2,
            timeout: 20,
            defaultTtl: self::CACHE_TTL,
        );

        $this->parser = $parser ?? new HtmlTableParser;
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function supports(League $league): bool
    {
        return $league->provider === self::NAME;
    }

    /* ─────────────────────────────────────────────────────
     * Turnir jadvali
     * ───────────────────────────────────────────────────── */

    /**
     * @return Collection<int, StandingRow>
     *
     * @throws ProviderException
     */
    public function standings(League $league, string $season): Collection
    {
        [$lang, $page] = $this->pageFor($league, $season);

        $html = $this->fetchPageHtml($lang, $page);
        $candidate = $this->pickStandingsTable($html);

        if ($candidate === null) {
            $exception = ProviderException::tableNotFound('table.wikitable', [
                'provider' => self::NAME,
                'league_id' => $league->id,
                'league_slug' => $league->slug,
                'season' => $season,
                'url' => $this->articleUrl($lang, $page),
                'html_length' => strlen($html),
            ]);

            Log::error(
                'WikipediaProvider: maqolada turnir jadvali topilmadi (tuzilma o\'zgargan?)',
                $exception->context(),
            );

            throw $exception;
        }

        $rows = $this->buildRows($candidate['rows'], $candidate['teams']);

        if ($rows->isEmpty()) {
            // Jadval topildi, lekin birorta ham yaroqli qator chiqmadi —
            // bu ham tuzilma o'zgarganining belgisi, jim qolmaymiz.
            $exception = new ProviderException(
                "Vikipediya jadvali o'qildi, lekin yaroqli qator chiqmadi: {$page}",
                [
                    'provider' => self::NAME,
                    'league_id' => $league->id,
                    'league_slug' => $league->slug,
                    'season' => $season,
                    'url' => $this->articleUrl($lang, $page),
                    'raw_rows' => count($candidate['rows']),
                    'reason' => 'no_valid_rows',
                ],
            );

            Log::error('WikipediaProvider: jadval qatorlari bo\'sh chiqdi', $exception->context());

            throw $exception;
        }

        Log::info('WikipediaProvider: turnir jadvali o\'qildi', [
            'league_slug' => $league->slug,
            'season' => $season,
            'rows' => $rows->count(),
            'url' => $this->articleUrl($lang, $page),
        ]);

        return $rows;
    }

    /* ─────────────────────────────────────────────────────
     * Qo'llab-quvvatlanmaydigan imkoniyatlar
     * ───────────────────────────────────────────────────── */

    /**
     * Vikipediyada o'yin kalendari mashina o'qiydigan, barqaror ko'rinishda
     * YO'Q (har maqolada boshqacha yozilgan), shuning uchun ataylab bo'sh
     * Collection qaytariladi. Bu KUTILGAN holat — exception otilmaydi.
     *
     * @return Collection<int, never>
     */
    public function fixtures(League $league, CarbonPeriod $period): Collection
    {
        Log::info('wikipedia driver fixture bermaydi', [
            'provider' => self::NAME,
            'league_slug' => $league->slug,
            'from' => $period->getStartDate()?->toDateString(),
            'to' => $period->getEndDate()?->toDateString(),
        ]);

        return collect();
    }

    /**
     * Jonli hisob — Vikipediya maqolasi qo'lda tahrirlanadi, kechikish soatlab.
     * Shu sabab hech qachon jonli ma'lumot qaytarmaymiz.
     *
     * @return Collection<int, never>
     */
    public function liveScores(League $league): Collection
    {
        Log::info('wikipedia driver fixture bermaydi', [
            'provider' => self::NAME,
            'league_slug' => $league->slug,
            'method' => 'liveScores',
        ]);

        return collect();
    }

    /**
     * Bitta o'yinning tafsilotlari (sostav, voqealar) Vikipediyada yo'q.
     */
    public function matchDetail(SportMatch $match): ?MatchDetailData
    {
        return null;
    }

    /* ─────────────────────────────────────────────────────
     * Atribut (CC BY-SA) — view shu metodlardan foydalanadi
     * ───────────────────────────────────────────────────── */

    /**
     * Jadval ostida ko'rsatiladigan manba ma'lumoti.
     * Tarmoqqa chiqmaydi — view'da bemalol chaqirish mumkin.
     *
     * @return array{source: string, page: string, url: string, license: string, license_url: string}
     */
    public function attribution(League $league, ?string $season = null): array
    {
        [$lang, $page] = $this->pageFor($league, $season);

        return [
            'source' => 'Vikipediya',
            'page' => $page,
            'url' => $this->articleUrl($lang, $page),
            'license' => 'CC BY-SA 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
        ];
    }

    /**
     * Maqolaning odam o'qiydigan havolasi — "Manba: Vikipediya" uchun.
     */
    public function sourceUrl(League $league, ?string $season = null): string
    {
        [$lang, $page] = $this->pageFor($league, $season);

        return $this->articleUrl($lang, $page);
    }

    /* ─────────────────────────────────────────────────────
     * Sahifani aniqlash va olish
     * ───────────────────────────────────────────────────── */

    /**
     * `provider_code` dan til va sahifa nomini ajratadi.
     *
     * Qabul qilinadigan ko'rinishlar:
     *   "Futbol boʻyicha 2026-yilgi Oʻzbekiston Superligasi"  → uz + sahifa
     *   "uz:Oʻzbekiston Superligasi"                          → til prefiksi
     *   "https://uz.wikipedia.org/wiki/Oʻzbekiston_Superligasi" → to'liq URL
     *
     * Sahifa nomida `{season}` / `{year}` / `{season_end}` o'rin egallari
     * ishlatilishi mumkin — har mavsum uchun alohida maqola bo'lgani uchun:
     *   "Futbol boʻyicha {year}-yilgi Oʻzbekiston Superligasi"
     *
     * `provider_code` bo'sh bo'lsa liganing nomi sahifa nomi sifatida olinadi.
     *
     * @return array{0: string, 1: string} [til, sahifa nomi]
     */
    protected function pageFor(League $league, ?string $season): array
    {
        $code = trim((string) $league->provider_code);

        if ($code === '') {
            $code = trim((string) $league->name);

            Log::info('WikipediaProvider: provider_code bo\'sh, liga nomi sahifa sifatida olindi', [
                'league_slug' => $league->slug,
                'page' => $code,
            ]);
        }

        $lang = self::DEFAULT_LANG;

        if (Str::startsWith($code, ['http://', 'https://'])) {
            [$lang, $code] = $this->parseArticleUrl($code);
        } elseif (preg_match('/^([a-z]{2,3})(?:-[a-z]{2,8})?:(.+)$/u', $code, $match) === 1) {
            $lang = $match[1];
            $code = trim($match[2]);
        }

        return [$lang, $this->applySeason($code, $season ?? $league->current_season)];
    }

    /**
     * To'liq URL'dan til va sahifa nomini ajratish.
     *
     * @return array{0: string, 1: string}
     */
    protected function parseArticleUrl(string $url): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);

        $lang = Str::before($host, '.') ?: self::DEFAULT_LANG;
        $page = rawurldecode(Str::after($path, '/wiki/'));

        return [$lang, str_replace('_', ' ', trim($page, '/'))];
    }

    /**
     * Maqolaning ommaviy havolasi — atributda ko'rsatiladi.
     */
    protected function articleUrl(string $lang, string $page): string
    {
        return "https://{$lang}.wikipedia.org/wiki/"
            .rawurlencode(str_replace(' ', '_', $page));
    }

    /**
     * Sahifa nomidagi mavsum o'rin egallarini to'ldiradi.
     *
     *   "2026-2027" → {season}=2026-2027, {year}=2026, {season_end}=2027
     *   "2026"      → {season}=2026,      {year}=2026, {season_end}=2026
     */
    protected function applySeason(string $page, ?string $season): string
    {
        $season = trim((string) $season);

        if (! str_contains($page, '{')) {
            return $page;
        }

        preg_match_all('/\d{4}/', $season, $years);

        $start = $years[0][0] ?? '';
        $end = $years[0][1] ?? $start;

        return strtr($page, [
            '{season}' => $season,
            '{year}' => $start,
            '{season_start}' => $start,
            '{season_end}' => $end,
        ]);
    }

    /**
     * MediaWiki `action=parse` orqali sahifaning HTML'ini olish.
     *
     * @throws ProviderException
     */
    protected function fetchPageHtml(string $lang, string $page): string
    {
        $endpoint = "https://{$lang}.wikipedia.org/w/api.php";

        $response = $this->client->get($endpoint, [
            'action' => 'parse',
            'page' => $page,
            'prop' => 'text',
            'format' => 'json',
            'redirects' => 1,
            // Sahifa HTML'ini yengillashtirish — parser uchun shovqin kamayadi
            'disableeditsection' => 1,
            'disablelimitreport' => 1,
            'disabletoc' => 1,
        ], self::CACHE_TTL);

        // MediaWiki xatoni 200 OK bilan qaytaradi — shuning uchun alohida tekshiramiz
        if (isset($response['error'])) {
            $exception = new ProviderException(
                "Vikipediya sahifani bermadi: \"{$page}\" — "
                    .(string) data_get($response, 'error.info', 'noma\'lum xato'),
                [
                    'provider' => self::NAME,
                    'url' => $endpoint,
                    'page' => $page,
                    'lang' => $lang,
                    'code' => (string) data_get($response, 'error.code', ''),
                    'reason' => 'wiki_api_error',
                ],
            );

            Log::error('WikipediaProvider: MediaWiki API xato qaytardi', $exception->context());

            throw $exception;
        }

        /*
         * formatversion=1 da HTML `text` ichidagi `*` KALITIDA, formatversion=2 da
         * to'g'ridan-to'g'ri `text` ning o'zida.
         *
         * DIQQAT — bu yerda `data_get($response, 'parse.text.*')` ISHLATIB BO'LMAYDI:
         * `*` Laravel'da LITERAL KALIT EMAS, WILDCARD. U massivning hamma
         * qiymatlarini yig'ib, HTML o'rniga MASSIV qaytaradi va `??` ham ishlamaydi
         * (massiv null emas). Natijada hamma so'rov "missing_html" bilan yiqilardi —
         * jonli sinovda aniqlangan. Shuning uchun kalitni qo'lda olamiz.
         */
        $text = data_get($response, 'parse.text');
        $html = is_array($text) ? ($text['*'] ?? null) : $text;

        if (! is_string($html) || ! str_contains($html, '<')) {
            $exception = new ProviderException(
                "Vikipediya javobida sahifa HTML'i yo'q: \"{$page}\"",
                [
                    'provider' => self::NAME,
                    'url' => $endpoint,
                    'page' => $page,
                    'lang' => $lang,
                    'keys' => array_keys($response),
                    'reason' => 'missing_html',
                ],
            );

            Log::error('WikipediaProvider: javobda parse.text yo\'q', $exception->context());

            throw $exception;
        }

        return $html;
    }

    /* ─────────────────────────────────────────────────────
     * Jadvalni tanlash
     * ───────────────────────────────────────────────────── */

    /**
     * Maqoladagi `wikitable` jadvallari ichidan AYNAN turnir jadvalini tanlaydi.
     *
     * Maqolada bir nechta wikitable bo'ladi: natijalar matritsasi (jamoa × jamoa),
     * stadionlar ro'yxati, murabbiylar, to'p urish reytingi. Evristika:
     *   1. `points` VA `played` ustunlari bo'lsin (sarlavhalar normallashtirilgan),
     *   2. qator soni 8-24 oralig'ida bo'lsin,
     *   3. bir nechta nomzod chiqsa — tanish raqamli ustuni KO'PROQ bo'lgani.
     *
     * @return array{rows: array<int, array<string, int|string>>, teams: array<int, string>}|null
     */
    protected function pickStandingsTable(string $html): ?array
    {
        $best = null;
        $bestScore = -1;

        foreach ($this->wikitables($html) as $table) {
            $rows = $this->parser->tryParse($table['html'], 'table');
            $count = count($rows);

            if ($count < self::MIN_ROWS || $count > self::MAX_ROWS) {
                continue;
            }

            $keys = array_keys($rows[0]);

            foreach (self::REQUIRED_COLUMNS as $required) {
                if (! in_array($required, $keys, true)) {
                    continue 2;
                }
            }

            // Tanish raqamli ustunlar soni — jadval qanchalik "turnir jadvali"ligi o'lchovi
            $score = count(array_intersect(
                $keys,
                ['position', 'played', 'won', 'drawn', 'lost', 'goals_for', 'goals_against', 'goal_diff', 'points'],
            ));

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = ['rows' => $rows, 'teams' => $table['teams']];
            }
        }

        return $best;
    }

    /**
     * Maqola HTML'idagi har bir `wikitable` uchun: jadvalning o'z HTML'i va
     * ichidagi maqola havolalari matni (jamoa nomlari uchun nomzodlar).
     *
     * Jadval alohida-alohida ajratilishining sababi — HtmlTableParser faqat
     * MATN qaytaradi, jamoa nomini esa <a> teg matnidan olishimiz kerak
     * (title atributi emas: unda ko'pincha "Navbahor (futbol klubi)" kabi
     * ajratuvchi qavslar bo'ladi).
     *
     * @return array<int, array{html: string, teams: array<int, string>}>
     */
    protected function wikitables(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument;
        $document->loadHTML(
            '<?xml encoding="UTF-8" ?>'.$html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $nodes = @$xpath->query(self::WIKITABLE_XPATH);

        if ($nodes === false || $nodes === null) {
            return [];
        }

        $tables = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            // Sarlavhalarni parser'ga uzatishdan OLDIN bir ma'noli qilib
            // qayta yozamiz (pastdagi normalizeHeaders() izohiga qarang)
            $this->normalizeHeaders($node, $xpath);

            $markup = $document->saveHTML($node);

            if (! is_string($markup) || $markup === '') {
                continue;
            }

            $tables[] = [
                'html' => $markup,
                'teams' => $this->linkTexts($node, $xpath),
            ];
        }

        return $tables;
    }

    /* ─────────────────────────────────────────────────────
     * Sarlavhalarni bir ma'noli qilish
     * ───────────────────────────────────────────────────── */

    /**
     * Jadval sarlavhalarini parser TUSHUNADIGAN yorliqlarga almashtiradi.
     *
     * NEGA KERAK — uz.wikipedia turnir jadvali sarlavhalarni qisqartma qilib
     * yozadi va to'liq so'zni `<abbr title>` atributiga yashiradi:
     *
     *     <th><abbr title="Oʻyinlar">Oʻyn</abbr></th>
     *     <th><abbr title="Ochkolar">O</abbr></th>
     *     <th><abbr title="Gol farq">GF</abbr></th>
     *
     * HtmlTableParser esa faqat KO'RINADIGAN matnni o'qiydi, natijada
     * (2026-yilgi Superliga maqolasida jonli tekshirilgan):
     *   "Oʻyn" → noma'lum ustun,  "O" → `played` (aslida OCHKO!),
     *   "GF"  → `goals_for` (aslida gol FARQI!),  `points` esa umuman yo'q.
     * Ya'ni jadval ham rad etilardi, ham ustunlar o'rni almashib ketardi.
     *
     * Yechim: `abbr@title` dagi TO'LIQ so'zni olib, uni o'z lug'atimiz orqali
     * kanonik yorliqqa ("Pld", "Pts", "GD") aylantiramiz va `<th>` matnini
     * o'shanga almashtiramiz. Keyin parser hamma ishni odatdagidek bajaradi.
     *
     * Jadval DOM'da JOYIDA o'zgaradi — chaqiruvchi shundan keyin saveHTML()
     * qiladi. Bu nusxa ustida ishlanayotgani uchun manbaga ta'sir qilmaydi.
     */
    protected function normalizeHeaders(DOMElement $table, DOMXPath $xpath): void
    {
        $nodes = @$xpath->query(self::HEADER_CELL_XPATH, $table);

        if ($nodes === false || $nodes === null) {
            return;
        }

        // Band qilingan kanonik kalitlar — ikki ma'noli qisqartmalarni
        // (GF, O, G) chapdan o'ngga hal qilish uchun
        $taken = [];

        foreach ($nodes as $cell) {
            if (! $cell instanceof DOMElement) {
                continue;
            }

            $label = $this->headerLabel($cell);

            if ($label === '') {
                continue;
            }

            $key = $this->canonicalKey($label, $taken);

            if ($key !== null) {
                $taken[$key] = true;

                $this->replaceCellText($cell, self::CANONICAL_LABELS[$key]);

                continue;
            }

            // Tanimadik — lekin `abbr@title` ko'rinadigan qisqartmadan
            // ma'noliroq bo'lsa, o'shani qoldiramiz: parser'ning o'z
            // HEADER_MAP'i to'liq so'zni tanib qolishi mumkin
            if ($label !== $this->clean($cell->textContent)) {
                $this->replaceCellText($cell, $label);
            }
        }
    }

    /**
     * Sarlavha katagining MA'NOLI matni: avval `<abbr title>` (to'liq so'z),
     * u bo'lmasa katakning o'z matni.
     */
    protected function headerLabel(DOMElement $cell): string
    {
        foreach ($cell->getElementsByTagName('abbr') as $abbr) {
            $title = $this->clean($abbr->getAttribute('title'));

            if ($title !== '') {
                return $title;
            }
        }

        return $this->clean($cell->textContent);
    }

    /**
     * Sarlavha matni → kanonik ustun kaliti. Tanilmasa yoki o'sha kalit
     * allaqachon band bo'lsa null (katak tegilmay qoladi).
     *
     * @param  array<string, bool>  $taken
     */
    protected function canonicalKey(string $label, array $taken): ?string
    {
        $key = $this->headerKey($label);

        if ($key === '') {
            return null;
        }

        // Ikki ma'noli qisqartma: birinchi bo'sh nomzodni olamiz
        if (isset(self::AMBIGUOUS_ALIASES[$key])) {
            foreach (self::AMBIGUOUS_ALIASES[$key] as $candidate) {
                if (! isset($taken[$candidate])) {
                    return $candidate;
                }
            }

            return null;
        }

        $canonical = self::HEADER_ALIASES[$key] ?? null;

        return $canonical !== null && ! isset($taken[$canonical]) ? $canonical : null;
    }

    /**
     * Sarlavhani lug'at kalitiga keltirish — HtmlTableParser bilan BIR XIL
     * tartibda: tutuq belgilari birxillashtiriladi, qavs ichidagi izoh va
     * oxirgi tinish belgilari olib tashlanadi ("Oʻyn." → "o'yn").
     */
    protected function headerKey(string $label): string
    {
        $key = mb_strtolower($this->clean($label), 'UTF-8');

        // "Pts (ochko)" → "pts"
        $key = trim((string) preg_replace('/\s*\([^)]*\)/u', '', $key));

        return trim($key, ' .:,;·-');
    }

    /**
     * Katakning butun ichini bitta matn tuguniga almashtiradi.
     */
    protected function replaceCellText(DOMElement $cell, string $text): void
    {
        $document = $cell->ownerDocument;

        if (! $document instanceof DOMDocument) {
            return;
        }

        while ($cell->firstChild !== null) {
            $cell->removeChild($cell->firstChild);
        }

        $cell->appendChild($document->createTextNode($text));
    }

    /**
     * Jadval ichidagi maqola havolalarining MATNI.
     *
     * Bayroq rasmlari ham <a> bilan o'ralgan, lekin ularning href'i nom fazosiga
     * tegishli ("/wiki/Fayl:...") va matni bo'sh — shuning uchun filtrlanadi.
     *
     * @return array<int, string>
     */
    protected function linkTexts(DOMElement $table, DOMXPath $xpath): array
    {
        $nodes = @$xpath->query('.//a[starts-with(@href, "/wiki/")]', $table);

        if ($nodes === false || $nodes === null) {
            return [];
        }

        $texts = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            // "/wiki/Fayl:Flag.svg", "/wiki/Turkum:..." — maqola emas
            if (str_contains(rawurldecode(Str::after($node->getAttribute('href'), '/wiki/')), ':')) {
                continue;
            }

            $text = $this->clean($node->textContent);

            if (mb_strlen($text) < self::MIN_TEAM_NAME || preg_match('/^[\d\s.,:-]+$/u', $text) === 1) {
                continue;
            }

            $texts[$text] = true;
        }

        return array_keys($texts);
    }

    /* ─────────────────────────────────────────────────────
     * Qatorlarni DTO'ga aylantirish
     * ───────────────────────────────────────────────────── */

    /**
     * @param  array<int, array<string, int|string>>  $rows
     * @param  array<int, string>  $teams  Jadvaldagi <a> matnlari
     * @return Collection<int, StandingRow>
     */
    protected function buildRows(array $rows, array $teams): Collection
    {
        $result = collect();
        $position = 0;

        foreach ($rows as $row) {
            $rawTeam = $this->teamCell($row);

            if ($rawTeam === null) {
                continue;
            }

            $name = $this->resolveTeamName($rawTeam, $teams);

            if ($name === '' || in_array(mb_strtolower($name, 'UTF-8'), self::SKIP_TEAM_NAMES, true)) {
                continue;
            }

            $position++;

            [$goalsFor, $goalsAgainst] = $this->goals($row);

            $played = $this->intOf($row, 'played');
            $won = $this->intOf($row, 'won');
            $drawn = $this->intOf($row, 'drawn');
            $lost = $this->intOf($row, 'lost');

            $standing = new StandingRow(
                // Vikipediyada jamoa id'si yo'q — nomdan barqaror kalit yasaymiz.
                // Prefiks majburiy: ESPN'dan kelgan "espn:359" bilan to'qnashmasin.
                externalTeamId: self::NAME.':'.Str::slug($name),
                teamName: $name,
                // Maqoladagi logotiplar — mualliflik huquqi himoyasidagi gerblar,
                // shuning uchun ataylab olinmaydi.
                teamLogo: null,
                position: $this->intOf($row, 'position') ?: $position,
                played: $played ?: ($won + $drawn + $lost),
                won: $won,
                drawn: $drawn,
                lost: $lost,
                goalsFor: $goalsFor,
                goalsAgainst: $goalsAgainst,
                goalDiff: array_key_exists('goal_diff', $row)
                    ? $this->intOf($row, 'goal_diff')
                    : $goalsFor - $goalsAgainst,
                points: $this->intOf($row, 'points'),
                form: $this->form($row),
                note: $this->note($row),
            );

            $result->put($standing->uniqueKey(), $standing);
        }

        return $result->values();
    }

    /**
     * Qatordagi jamoa katagi. Sarlavha tanish bo'lsa `team` kaliti bo'ladi,
     * aks holda (sarlavhasiz ustun) birinchi matnli ustun olinadi — turnir
     * jadvalida jamoa doim chapda, o'rindan keyin turadi.
     *
     * @param  array<string, int|string>  $row
     */
    protected function teamCell(array $row): ?string
    {
        if (isset($row['team']) && is_string($row['team']) && trim($row['team']) !== '') {
            return $row['team'];
        }

        foreach ($row as $key => $value) {
            if (! is_string($value) || in_array($key, self::NOTE_KEYS, true)) {
                continue;
            }

            $value = trim($value);

            // Kamida bitta harf bo'lsin — "12" yoki "+3" jamoa nomi emas
            if ($value !== '' && preg_match('/\p{L}/u', $value) === 1) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Katak matnidan HAQIQIY jamoa nomini ajratish.
     *
     * Katakda bayroq nomi, "(C)" kabi belgilar va izohlar qo'shilib ketadi
     * ("O'zbekiston Navbahor (C)"), shuning uchun avval o'sha katakda uchragan
     * <a> matnlaridan ENG UZUNINI tanlaymiz — u aynan maqola sarlavhasi emas,
     * havolada KO'RSATILGAN nom bo'ladi.
     *
     * @param  array<int, string>  $teams
     */
    protected function resolveTeamName(string $raw, array $teams): string
    {
        $clean = $this->clean($raw);

        // Boshidagi o'rin raqami: "1. Navbahor" / "1 Navbahor"
        $clean = (string) preg_replace('/^\d{1,2}\s*[.)]?\s*/u', '', $clean);

        $best = '';

        foreach ($teams as $team) {
            if (mb_strlen($team) > mb_strlen($best) && mb_stripos($clean, $team) !== false) {
                $best = $team;
            }
        }

        if ($best !== '') {
            return $best;
        }

        // Havola topilmadi — katak matnini tozalab ishlatamiz (oxirgi chora):
        // oxiridagi qisqa qavs izohi ("(C)", "(chempion)") olib tashlanadi
        return trim((string) preg_replace('/\s*\([^)]{1,20}\)\s*$/u', '', $clean));
    }

    /**
     * Urilgan/o'tkazilgan gollar. Ba'zi maqolalarda ular bitta ustunda
     * birlashtirilgan bo'ladi ("24:10") — shuni ham o'qiymiz.
     *
     * @param  array<string, int|string>  $row
     * @return array{0: int, 1: int}
     */
    protected function goals(array $row): array
    {
        $hasFor = array_key_exists('goals_for', $row);
        $hasAgainst = array_key_exists('goals_against', $row);

        if ($hasFor && $hasAgainst) {
            return [$this->intOf($row, 'goals_for'), $this->intOf($row, 'goals_against')];
        }

        foreach ($row as $value) {
            if (is_string($value) && preg_match('/^\s*(\d{1,3})\s*[:\-–−]\s*(\d{1,3})\s*$/u', $value, $match) === 1) {
                return [(int) $match[1], (int) $match[2]];
            }
        }

        return [
            $hasFor ? $this->intOf($row, 'goals_for') : 0,
            $hasAgainst ? $this->intOf($row, 'goals_against') : 0,
        ];
    }

    /**
     * Forma ustuni — faqat W/D/L harflari, `standings.form` ustuni 10 belgi.
     *
     * @param  array<string, int|string>  $row
     */
    protected function form(array $row): ?string
    {
        foreach (self::FORM_KEYS as $key) {
            if (! isset($row[$key]) || ! is_string($row[$key])) {
                continue;
            }

            $form = (string) preg_replace('/[^WDL]/u', '', Str::upper($row[$key]));

            if ($form !== '') {
                return Str::substr($form, -10);
            }
        }

        return null;
    }

    /**
     * Zona izohi ("Chempionlar ligasi", "Relegation") — `Standing::$zone`
     * accessor'i shundan rang aniqlaydi.
     *
     * DIQQAT: bu yerga manba havolasi YOZILMAYDI — atribut uchun
     * `attribution()` metodi bor (klass docblock'iga qarang).
     *
     * @param  array<string, int|string>  $row
     */
    protected function note(array $row): ?string
    {
        foreach (self::NOTE_KEYS as $key) {
            if (isset($row[$key]) && is_string($row[$key]) && trim($row[$key]) !== '') {
                return Str::limit($this->clean($row[$key]), 250, '');
            }
        }

        return null;
    }

    /**
     * @param  array<string, int|string>  $row
     */
    protected function intOf(array $row, string $key): int
    {
        return $this->parser->toInt($row[$key] ?? 0);
    }

    /**
     * Matnni HtmlTableParser bilan BIR XIL normallashtirish.
     *
     * Bu AYNI tozalash bo'lishi SHART: parser katak matnidagi "Oʻzbekiston" ni
     * (U+02BB tutuq belgisi bilan) "O'zbekiston" ga keltiradi. Agar <a> matnini
     * boshqacha tozalasak, nomlar hech qachon mos kelmaydi va har bir jamoa
     * uchun zaxira (xom katak matni) ishlatilib ketadi.
     */
    protected function clean(string $text): string
    {
        $text = str_replace(
            [
                "\u{00A0}", "\u{202F}", "\u{2009}", "\u{2007}",  // har xil bo'shliqlar
                "\u{200B}", "\u{200E}", "\u{200F}", "\u{FEFF}", "\u{00AD}", // ko'rinmas belgilar
                "\u{02BB}", "\u{02BC}", "\u{2018}", "\u{2019}", '`', "\u{00B4}", // apostroflar
            ],
            [
                ' ', ' ', ' ', ' ',
                '', '', '', '', '',
                "'", "'", "'", "'", "'", "'",
            ],
            $text,
        );

        // Izoh belgilari: [1], [a], [note 2]
        $text = (string) preg_replace('/\[[^\]]{0,12}\]/u', '', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
