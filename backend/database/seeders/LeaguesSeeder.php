<?php

namespace Database\Seeders;

use App\Models\League;
use App\Models\SportsCategory;
use Illuminate\Database\Seeder;

/**
 * `leagues` jadvalini to'ldiradi — SportsData qatlamining BOSHLANG'ICH NUQTASI.
 *
 * Busiz `standings:sync` / `matches:sync` buyruqlariga sinxronlashtiradigan
 * hech narsa qolmaydi: ular `League::active()->withStandings()` bo'yicha
 * yuradi, jadval bo'sh bo'lsa esa jimgina nol qator qaytaradi.
 *
 * ────────────────────────────────────────────────────────────────────────
 * MA'LUMOT MANBALARI
 * ────────────────────────────────────────────────────────────────────────
 *   provider = 'espn'       — `provider_code` = "{sport}/{liga}" ESPN kodi.
 *                             Kodlar `config('sports_data.espn_codes')` da
 *                             ham ro'yxatlangan (o'sha yerdagi izohga qarang).
 *   provider = 'wikipedia'  — `provider_code` = MAQOLA NOMI. WikipediaProvider
 *                             uni `pageFor()` da shunday kutadi: til prefiksi
 *                             ("uz:...") va to'liq URL ham qabul qilinadi,
 *                             prefiks bo'lmasa DEFAULT_LANG = 'uz' olinadi.
 *                             Maqola nomida `{year}` / `{season}` o'rin
 *                             egallari `current_season` dan to'ldiriladi
 *                             (`applySeason()`), shuning uchun shu yerda
 *                             yildan yilga o'zgaradigan nomni QATTIQ YOZMAYMIZ —
 *                             aks holda keyingi mavsumda `external_id` ham
 *                             o'zgarib, seeder DUBLIKAT liga yaratib qo'yardi.
 *
 * ────────────────────────────────────────────────────────────────────────
 * JONLI TEKSHIRUV (2026-12-21 / 2026-12-22)
 * ────────────────────────────────────────────────────────────────────────
 * Har bir ESPN kodi `/apis/v2/sports/{kod}/standings` bo'yicha tekshirildi,
 * qavsdagi raqam — qaytgan qator soni:
 *   eng.1 (20), esp.1 (20), ger.1 (18), ita.1 (20), fra.1 (18),
 *   uefa.champions (36, "League Phase"), afc.champions (32 = 16+16),
 *   rus.1 (16), tur.1 (18), ksa.1 (18), jpn.1 (20),
 *   nba (30 = 15+15), nfl (32 = 16+16), nhl (32 = 16+16), mlb (30 = 15+15).
 * Vikipediya maqolasi ham tekshirildi: pageid 1316378, nomi aynan
 * "Futbol boʻyicha 2026-yilgi Oʻzbekiston Superligasi" (2024 va 2025 yilgi
 * maqolalar ham shu shablonda — `{year}` o'rin egallari xavfsiz).
 *
 * ⚠ `soccer/uzb.1` ESPN'da MAVJUD, lekin BO'SH javob qaytaradi — shuning
 *    uchun O'zbekiston Superligasi 'wikipedia' driveriga biriktirilgan.
 */
class LeaguesSeeder extends Seeder
{
    /**
     * Kerak bo'ladigan sport turlari: slug → yaratish uchun qiymatlar.
     *
     * `expected_sport_key` — `config('sports_data.sport_keys')` da shu
     * kategoriyaning ID'siga turishi KUTILGAN kalit. Mos kelmasa ogohlantirish
     * chiqaramiz (pastdagi verifySportKeys() izohiga qarang).
     *
     * Qiymatlar SportsCategoriesSeeder dagi bilan AYNAN BIR XIL — qaysi seeder
     * birinchi ishga tushishidan qat'i nazar, qator bir xil chiqsin.
     *
     * @var array<string, array{name: string, icon: string, sort_order: int, expected_sport_key: string}>
     */
    protected const SPORTS = [
        'football' => [
            'name' => 'Football',
            'icon' => 'fa-futbol',
            'sort_order' => 1,
            'expected_sport_key' => 'soccer',
        ],
        'basketball' => [
            'name' => 'Basketball',
            'icon' => 'fa-basketball',
            'sort_order' => 2,
            'expected_sport_key' => 'basketball',
        ],
        'hockey' => [
            'name' => 'Hockey',
            'icon' => 'fa-hockey-puck',
            'sort_order' => 7,
            'expected_sport_key' => 'hockey',
        ],
        'american-football' => [
            'name' => 'American Football',
            'icon' => 'fa-football',
            'sort_order' => 11,
            'expected_sport_key' => 'american_football',
        ],
        'baseball' => [
            'name' => 'Baseball',
            'icon' => 'fa-baseball',
            'sort_order' => 16,
            'expected_sport_key' => 'baseball',
        ],
    ];

    /** Hal qilingan sport ID'lari keshi: slug → id. */
    protected array $sportIds = [];

    public function run(): void
    {
        foreach ($this->leagues() as $data) {
            $sportSlug = $data['sport'];
            unset($data['sport']);

            $data['sports_category_id'] = $this->sportId($sportSlug);
            $data['has_standings'] = true;
            $data['is_active'] = true;

            // DIQQAT: `external_id` UNIQUE — takroriy seed liga YARATMAYDI,
            // mavjudini yangilaydi.
            $league = League::firstOrNew(['external_id' => $data['external_id']]);

            // Bu ustunlar admin panelda (/admin/leagues) boshqariladi. Takroriy
            // seed ularni qaytarib yozsa, sayt o'tgan mavsumga qaytib qolardi.
            if ($league->exists) {
                unset($data['current_season'], $data['has_standings'], $data['is_active'], $data['sort_order']);
            }

            $league->fill($data)->save();
        }

        $this->verifySportKeys();
    }

    /**
     * Liga qatorlari.
     *
     * `current_season` NEGA QO'LDA YOZILGAN: bo'sh qoldirilsa
     * SportsDataManager::seasonFor() uni `sports_category_id` bo'yicha
     * taxmin qiladi va `config('sports_data.season.split_year_sports')` da
     * futbol (ID 1) bor — ya'ni O'ZBEKISTON Superligasi ham "2026-2027" bo'lib
     * ketardi. Aslida u bahor-kuz kalendarida ishlaydi, mavsumi BITTA yil.
     * Beysbol esa aksincha: `split_year_sports` da yo'q, bu to'g'ri.
     *
     * MLB haqida alohida: ESPN javobidagi `season` bloki 2026-yil dekabrida
     * ALLAQACHON "2027" deb turadi (startDate 2027-02-18), lekin jadvaldagi
     * qatorlar TUGAGAN 2026-mavsumniki (Yankees 93-68). Shuning uchun bu yerda
     * "2026" yoziladi — saqlangan `standings.season` ma'noga mos bo'lsin.
     *
     * NBA/NHL da ESPN `season.year` ni mavsumning OXIRGI yili bilan beradi
     * (2026-27 → 2027), lekin buni EspnProvider::usesEndYear() o'zi hisobga
     * oladi — bizning formatimiz baribir "2026-2027".
     *
     * @return array<int, array<string, mixed>>
     */
    protected function leagues(): array
    {
        return [

            /* ── Futbol: Yevropaning top-5 chempionati ──────────────────── */

            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/eng.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/eng.1',
                'slug' => 'premier-league',
                'name' => 'Premier League',
                'aliases' => ['English Premier League'],
                'short_name' => 'EPL',
                'country_code' => 'GB',
                'current_season' => '2026-2027',
                'sort_order' => 10,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/esp.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/esp.1',
                'slug' => 'la-liga',
                'name' => 'La Liga',
                'aliases' => ['Spanish La Liga'],
                'short_name' => 'LaLiga',
                'country_code' => 'ES',
                'current_season' => '2026-2027',
                'sort_order' => 20,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/ger.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/ger.1',
                'slug' => 'bundesliga',
                'name' => 'Bundesliga',
                'aliases' => ['German Bundesliga'],
                'short_name' => 'BUN',
                'country_code' => 'DE',
                'current_season' => '2026-2027',
                'sort_order' => 30,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/ita.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/ita.1',
                'slug' => 'serie-a',
                'name' => 'Serie A',
                'aliases' => ['Italian Serie A'],
                'short_name' => 'Serie A',
                'country_code' => 'IT',
                'current_season' => '2026-2027',
                'sort_order' => 40,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/fra.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/fra.1',
                'slug' => 'ligue-1',
                'name' => 'Ligue 1',
                'aliases' => ['French Ligue 1'],
                'short_name' => 'Ligue 1',
                'country_code' => 'FR',
                'current_season' => '2026-2027',
                'sort_order' => 50,
            ],

            /* ── Futbol: kontinental turnirlar ───────────────────────────
             * `country_code` ataylab null: bu turnirlar bitta mamlakatga
             * tegishli emas. Jadval GURUHLARGA bo'lingan holda keladi
             * (UCL — "League Phase", AFC — "East/West Region"), ya'ni
             * StandingRow::$group to'ldiriladi.
             */

            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/uefa.champions',
                'provider' => 'espn',
                'provider_code' => 'soccer/uefa.champions',
                'slug' => 'uefa-champions-league',
                'name' => 'UEFA Champions League',
                'short_name' => 'UCL',
                'country_code' => null,
                'current_season' => '2026-2027',
                'sort_order' => 60,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/uefa.europa',
                'provider' => 'espn',
                'provider_code' => 'soccer/uefa.europa',
                'slug' => 'uefa-europa-league',
                'name' => 'UEFA Europa League',
                'short_name' => 'UEL',
                'country_code' => null,
                'current_season' => '2026-2027',
                'sort_order' => 61,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/uefa.europa.conf',
                'provider' => 'espn',
                'provider_code' => 'soccer/uefa.europa.conf',
                'slug' => 'uefa-conference-league',
                'name' => 'UEFA Conference League',
                'short_name' => 'UECL',
                'country_code' => null,
                'current_season' => '2026-2027',
                'sort_order' => 62,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/afc.champions',
                'provider' => 'espn',
                'provider_code' => 'soccer/afc.champions',
                'slug' => 'afc-champions-league',
                'name' => 'AFC Champions League',
                'short_name' => 'ACL',
                'country_code' => null,
                'current_season' => '2026-2027',
                'sort_order' => 70,
            ],

            /* ── Futbol: O'zbekiston auditoriyasi uchun muhim chempionatlar ── */

            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/rus.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/rus.1',
                'slug' => 'russian-premier-league',
                'name' => 'Russian Premier League',
                'short_name' => 'RPL',
                'country_code' => 'RU',
                'current_season' => '2026-2027',
                'sort_order' => 80,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/tur.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/tur.1',
                'slug' => 'super-lig',
                'name' => 'Super Lig',
                'short_name' => 'Super Lig',
                'country_code' => 'TR',
                'current_season' => '2026-2027',
                'sort_order' => 90,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/ksa.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/ksa.1',
                'slug' => 'saudi-pro-league',
                'name' => 'Saudi Pro League',
                'short_name' => 'SPL',
                'country_code' => 'SA',
                'current_season' => '2026-2027',
                'sort_order' => 100,
            ],
            [
                'sport' => 'football',
                'external_id' => 'espn:soccer/jpn.1',
                'provider' => 'espn',
                'provider_code' => 'soccer/jpn.1',
                'slug' => 'j1-league',
                'name' => 'J1 League',
                'short_name' => 'J1',
                'country_code' => 'JP',
                // J.League 2026-27 dan kuz-bahor kalendariga o'tdi — ESPN ham
                // "2026-27 Japanese J1 League" deb beradi (tekshirilgan).
                'current_season' => '2026-2027',
                'sort_order' => 110,
            ],

            /* ── Futbol: O'zbekiston (Vikipediya) ─────────────────────────
             * Yagona 'wikipedia' driverli liga. Maqola CC BY-SA litsenziyasida,
             * shuning uchun jadval ko'rsatilgan sahifada WikipediaProvider::
             * attribution() bergan havola BO'LISHI SHART.
             */

            [
                'sport' => 'football',
                'external_id' => 'wikipedia:Futbol boʻyicha {year}-yilgi Oʻzbekiston Superligasi',
                'provider' => 'wikipedia',
                'provider_code' => 'Futbol boʻyicha {year}-yilgi Oʻzbekiston Superligasi',
                'slug' => 'uzbekiston-superligasi',
                'name' => 'Oʻzbekiston Superligasi',
                'short_name' => 'Superliga',
                'country_code' => 'UZ',
                // Bahor-kuz kalendari — mavsum bitta yil ichida tugaydi.
                // Shu qiymat `{year}` o'rin egasiga ham tushadi.
                'current_season' => '2026',
                'sort_order' => 120,
            ],

            /* ── AQSh ligalari ────────────────────────────────────────────
             * Durrang YO'Q, jadval konferensiyalarga bo'lingan, saralash esa
             * ochko emas, g'alaba foizi bo'yicha
             * (`config('sports_data.tiebreakers')` ga qarang).
             */

            [
                'sport' => 'basketball',
                'external_id' => 'espn:basketball/nba',
                'provider' => 'espn',
                'provider_code' => 'basketball/nba',
                'slug' => 'nba',
                'name' => 'NBA',
                'short_name' => 'NBA',
                'country_code' => 'US',
                'current_season' => '2026-2027',
                'sort_order' => 200,
            ],
            [
                'sport' => 'american-football',
                'external_id' => 'espn:football/nfl',
                'provider' => 'espn',
                'provider_code' => 'football/nfl',
                'slug' => 'nfl',
                'name' => 'NFL',
                'short_name' => 'NFL',
                'country_code' => 'US',
                // ESPN `season.year` = 2026 (boshlanish yili), mavsum esa
                // 2027-fevralda tugaydi — loyiha formati bo'yicha split.
                'current_season' => '2026-2027',
                'sort_order' => 210,
            ],
            [
                'sport' => 'hockey',
                'external_id' => 'espn:hockey/nhl',
                'provider' => 'espn',
                'provider_code' => 'hockey/nhl',
                'slug' => 'nhl',
                'name' => 'NHL',
                'short_name' => 'NHL',
                'country_code' => 'US',
                'current_season' => '2026-2027',
                'sort_order' => 220,
            ],
            [
                'sport' => 'baseball',
                'external_id' => 'espn:baseball/mlb',
                'provider' => 'espn',
                'provider_code' => 'baseball/mlb',
                'slug' => 'mlb',
                'name' => 'MLB',
                'short_name' => 'MLB',
                'country_code' => 'US',
                // Yuqoridagi izohga qarang: ESPN "2027" deb turganda ham
                // qatorlar tugagan 2026-mavsumniki.
                'current_season' => '2026',
                'sort_order' => 230,
            ],

        ];
    }

    /**
     * Sport kategoriyasining ID'si — SLUG bo'yicha.
     *
     * ID QATTIQ YOZILMAYDI: bu loyihada allaqachon shunday xato bor
     * (ParseNewsCommand qattiq yozilgan ID'larga tayanadi) va kategoriya
     * jadvali qayta seed qilinsa u jim buziladi.
     */
    protected function sportId(string $slug): int
    {
        if (isset($this->sportIds[$slug])) {
            return $this->sportIds[$slug];
        }

        $defaults = self::SPORTS[$slug] ?? null;

        $category = SportsCategory::firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $defaults['name'] ?? ucfirst(str_replace('-', ' ', $slug)),
                'icon' => $defaults['icon'] ?? null,
                'sort_order' => $defaults['sort_order'] ?? 0,
                'is_active' => true,
            ],
        );

        return $this->sportIds[$slug] = $category->id;
    }

    /**
     * `config('sports_data.sport_keys')` xaritasi bilan solishtirish.
     *
     * O'sha config ID bo'yicha ishlaydi (nom tarjima qilinadi, slug esa u yerda
     * yo'q), ya'ni kategoriya ID'si kutilganidan boshqa chiqsa — ComputedProvider
     * va SportsDataManager o'sha liga uchun 'default' (ya'ni FUTBOL) ochko
     * qoidasini qo'llaydi. NFL/NBA/MLB uchun bu jim XATO natija beradi:
     * durrang yo'q sportda "3 ochko / 1 ochko" bo'yicha hisoblab ketadi.
     *
     * Shuning uchun seeder buni jim o'tkazmaydi, konsolga ogohlantirish yozadi.
     * Tuzatish yo'li — DatabaseSeeder dagi kategoriya seederlari TO'LIQ
     * ishga tushirilishi (SportsCategorySeeder + SportsCategoriesSeeder),
     * shunda ID'lar config bilan mos keladi.
     */
    protected function verifySportKeys(): void
    {
        $keys = (array) config('sports_data.sport_keys', []);

        foreach ($this->sportIds as $slug => $id) {
            $expected = self::SPORTS[$slug]['expected_sport_key'] ?? null;

            if ($expected === null || ($keys[$id] ?? null) === $expected) {
                continue;
            }

            $this->command?->warn(sprintf(
                "LeaguesSeeder: '%s' kategoriyasi ID=%d, lekin config('sports_data.sport_keys.%d') = '%s' (kutilgani '%s'). ".
                "Shu sportdagi ligalar uchun ochko/saralash qoidasi NOTO'G'RI bo'ladi.",
                $slug,
                $id,
                $id,
                (string) ($keys[$id] ?? '—'),
                $expected,
            ));
        }
    }
}
