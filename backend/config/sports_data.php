<?php

use App\Services\SportsData\Providers\ComputedProvider;
use App\Services\SportsData\Providers\EspnProvider;
use App\Services\SportsData\Providers\TheSportsDbProvider;
use App\Services\SportsData\Providers\WikipediaProvider;
use App\Services\SportsData\Support\PoliteClient;

/*
|--------------------------------------------------------------------------
| Sport ma'lumotlari manbalari (SportsData)
|--------------------------------------------------------------------------
|
| Bu fayl app/Services/SportsData/ qatlamining YAGONA sozlama nuqtasi.
| Driver almashtirish, liga kodini o'zgartirish yoki TTL ni moslash uchun
| kodga tegish SHART EMAS — hammasi shu yerdan boshqariladi.
|
| NEGA SHUNDAY: avvalgi pipeline TheSportsDB ga qattiq bog'langan edi va
| bepul kalit o'lganda butun match importi jimgina nolga tushdi. Endi manba
| almashtirish — bitta .env qatori (SPORTS_DATA_DRIVER) yoki
| leagues.provider ustunidagi bitta qiymat.
|
| DIQQAT: ESPN endpointlari HUJJATLASHTIRILMAGAN. Ular istalgan kuni
| o'zgarishi mumkin, shuning uchun SportsDataManager har doim 'computed'
| zaxirasiga tushishga tayyor turadi (withFallback).
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Sukut bo'yicha driver
    |--------------------------------------------------------------------------
    |
    | leagues.provider ustuni bo'sh bo'lganda yoki driver nomi berilmaganda
    | ishlatiladi. Mumkin qiymatlar: espn, wikipedia, computed, thesportsdb.
    |
    */

    'default' => env('SPORTS_DATA_DRIVER', 'espn'),

    /*
    |--------------------------------------------------------------------------
    | Zaxira driver
    |--------------------------------------------------------------------------
    |
    | Asosiy driver ishlamay qolganda (ProviderException, driver topilmadi,
    | supports() = false) shunga o'tiladi. 'computed' atayin tanlangan: u
    | tashqi tarmoqqa UMUMAN chiqmaydi — jadvalni bazadagi tugagan
    | matchlardan o'zi hisoblaydi. Ya'ni ESPN butunlay o'lsa ham sayt
    | ma'lumotsiz qolmaydi (biroz eskirgan bo'lsa ham).
    |
    */

    'fallback' => env('SPORTS_DATA_FALLBACK_DRIVER', 'computed'),

    /*
    |--------------------------------------------------------------------------
    | Umumiy User-Agent
    |--------------------------------------------------------------------------
    |
    | O'zimizni tanitamiz — manba egasi kim so'rayotganini ko'rsin va kerak
    | bo'lsa bog'lana olsin. Anonim scraping — bloklanishning eng tez yo'li.
    |
    */

    'user_agent' => PoliteClient::USER_AGENT,

    /*
    |--------------------------------------------------------------------------
    | Driverlar
    |--------------------------------------------------------------------------
    |
    | Har bir driver uchun:
    |   class      — SportsDataProvider interfeysini bajaruvchi klass
    |   base_url   — manba ildizi (oxirida / YO'Q)
    |   timeout    — bitta so'rovning timeout'i (sekund)
    |   retries    — nechta QAYTA urinish (birinchisidan tashqari)
    |   rate_limit — daqiqasiga ruxsat etilgan so'rovlar soni (host bo'yicha)
    |   cache      — TTL lar (sekund), ma'lumot turi bo'yicha ALOHIDA
    |
    | TTL lar nega farq qiladi: jadval soatiga bir marta o'zgaradi, jonli
    | hisob esa har daqiqada. Bitta umumiy TTL qo'yilsa — yo manba bekorga
    | bombardimon qilinadi, yo jonli hisob eskirib qoladi.
    |
    */

    'providers' => [

        // ── ESPN public JSON — ASOSIY manba, kalit kerak emas ──────────────
        'espn' => [
            'class' => EspnProvider::class,
            'base_url' => env('ESPN_BASE_URL', 'https://site.api.espn.com/apis/site/v2/sports'),
            // Jadval uchun alohida ildiz: ESPN standings'ni boshqa hostda beradi
            'core_url' => env('ESPN_CORE_URL', 'https://site.web.api.espn.com/apis/v2/sports'),
            'timeout' => 15,
            'retries' => 3,
            'rate_limit' => 30,

            /*
            | O'Z chegaramiz tugaganda eng ko'pi bilan shuncha sekund kutamiz.
            |
            | NEGA KERAK: `matches:fetch` 16 liga × 7 kun = 112 so'rov yuboradi
            | (ESPN sana oralig'ini qo'llamaydi), chegara esa 30/daqiqa. Ilgari
            | PoliteClient bu holatda darhol exception otardi, manager esa
            | `computed` driveriga tushardi — u fixture'ni BAZADAGI `matches`
            | dan o'qiydi, ya'ni biz to'ldirmoqchi bo'lgan jadvaldan. Natija:
            | bo'sh ro'yxat va buyruqda "✔ NBA: 0 ta o'yin" — nosozlik
            | muvaffaqiyat belgisi bilan.
            |
            | Bu chegara BIZNIKI, ESPN'niki emas: "ruxsat yo'q" emas, "navbat
            | kelmadi" degani. Shuning uchun to'g'ri xulq — kutish.
            | 0 qo'ysangiz eski xulq qaytadi (darhol xato).
            */
            'max_wait_seconds' => 65,
            'cache' => [
                'standings' => 3600,  // 1 soat — jadval tez-tez o'zgarmaydi
                'fixtures' => 900,   // 15 daqiqa
                'live' => 20,    // 20 sekund — jonli hisob
                'detail' => 300,   // 5 daqiqa — match tafsiloti
            ],
        ],

        // ── Wikipedia HTML — ESPN qamrab olmagan ligalar uchun ─────────────
        // Masalan O'zbekiston Superligasi. Sahifa tuzilmasi qo'lda
        // o'zgartirilishi mumkin, shuning uchun so'rov chegarasi past va
        // TTL uzun: Wikipedia'ni daqiqasiga 30 marta so'rash — odobsizlik.
        'wikipedia' => [
            'class' => WikipediaProvider::class,
            'base_url' => env('WIKIPEDIA_BASE_URL', 'https://en.wikipedia.org/wiki'),
            'api_url' => env('WIKIPEDIA_API_URL', 'https://en.wikipedia.org/w/api.php'),
            'timeout' => 20,       // HTML sahifa JSON'dan og'irroq
            'retries' => 2,
            'rate_limit' => 10,
            'cache' => [
                'standings' => 10800, // 3 soat — sahifani odam yangilaydi
                'fixtures' => 10800,
                'live' => 600,   // Wikipedia jonli hisob uchun MOS EMAS
                'detail' => 10800,
            ],
        ],

        // ── Computed — tarmoqsiz zaxira ────────────────────────────────────
        // Jadvalni bazadagi tugagan matchlardan hisoblaydi. Tashqi so'rov
        // YO'Q, shuning uchun rate_limit/timeout ma'nosiz. TTL ham qisqa:
        // hisoblash arzon, matchlar esa har daqiqada yangilanishi mumkin.
        'computed' => [
            'class' => ComputedProvider::class,
            'base_url' => null,
            'timeout' => 0,
            'retries' => 0,
            'rate_limit' => 0,
            'cache' => [
                'standings' => 300,
                'fixtures' => 60,
                'live' => 15,
                'detail' => 60,
            ],
        ],

        // ── TheSportsDB — FAQAT logo/metadata uchun zaxira ─────────────────
        // Bepul "3" kaliti butunlay o'chirilgan, "123" test kaliti esa
        // jadvalni 5 qator bilan cheklaydi (config/match_sources.php ga
        // qarang). Shu sababli bu driver ASOSIY manba sifatida
        // ISHLATILMAYDI — faqat jamoa logotipi va metadata to'ldirish uchun.
        'thesportsdb' => [
            'class' => TheSportsDbProvider::class,
            'base_url' => env('THESPORTSDB_BASE', 'https://www.thesportsdb.com/api/v1/json/123'),
            'timeout' => 15,
            'retries' => 2,
            'rate_limit' => 10,       // bepul tarif — ochko'zlik qilmaymiz
            'cache' => [
                'standings' => 21600, // 6 soat — baribir to'liq emas
                'fixtures' => 3600,
                'live' => 120,
                'detail' => 3600,
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Tasdiqlangan ESPN liga kodlari
    |--------------------------------------------------------------------------
    |
    | Kalit — leagues.provider_code ustuniga yoziladigan qiymat
    | ({sport}/{league} ko'rinishida), qiymat — inson o'qiydigan nom.
    |
    | HAMMASI 2026-12-21 da JONLI TEKSHIRILGAN (scoreboard + standings
    | endpointlari 200 OK va to'g'ri JSON qaytardi).
    |
    | ⚠️ O'zbekiston Superligasi ESPN'da YO'Q — u uchun 'wikipedia' driveri
    |    ishlatiladi (leagues.provider = 'wikipedia').
    |
    | Yangi liga qo'shishdan oldin kodni jonli tekshiring:
    |   curl -s "https://site.api.espn.com/apis/site/v2/sports/<kod>/scoreboard" | head -c 300
    |
    */

    'espn_codes' => [
        // ── Futbol: Yevropaning top-5 chempionati ──
        'soccer/eng.1' => 'Premier League',
        'soccer/esp.1' => 'La Liga',
        'soccer/ger.1' => 'Bundesliga',
        'soccer/ita.1' => 'Serie A',
        'soccer/fra.1' => 'Ligue 1',

        // ── Futbol: kontinental turnirlar ──
        // DIQQAT: kubok formatidagi bosqichlarda jadval guruhlarga bo'linadi
        // (StandingRow::$group), yakka tartibli jadval kutmang.
        'soccer/uefa.champions' => 'UEFA Champions League',
        'soccer/uefa.europa' => 'UEFA Europa League',
        'soccer/uefa.europa.conf' => 'UEFA Conference League',
        'soccer/afc.champions' => 'AFC Champions League',

        // ── Futbol: O'zbekiston auditoriyasi uchun muhim chempionatlar ──
        'soccer/rus.1' => 'RPL',              // Rossiya Premer-ligasi
        'soccer/tur.1' => 'Super Lig',        // Turkiya
        'soccer/ksa.1' => 'Saudi Pro League', // Saudiya Arabistoni
        'soccer/jpn.1' => 'J1 League',        // Yaponiya

        // ── AQSh ligalari: durrang YO'Q, ochko qoidasi boshqa ──
        'basketball/nba' => 'NBA',
        'football/nfl' => 'NFL',
        'hockey/nhl' => 'NHL',
        'baseball/mlb' => 'MLB',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sport kalitlari (sports_category_id → kalit)
    |--------------------------------------------------------------------------
    |
    | NEGA ID BO'YICHA: Model::preventLazyLoading() yoqilgan, shuning uchun
    | $league->sport->slug deyish uchun relation'ni eager-load qilish kerak.
    | League da sports_category_id ustuni ALLAQACHON bor — qo'shimcha so'rovsiz
    | sport turini shundan aniqlaymiz.
    |
    | DIQQAT: SportsCategory::$name accessor'i __() orqali tarjima qiladi,
    | shuning uchun nom bo'yicha moslashtirish TILGA BOG'LIQ bo'lib qoladi —
    | bu yerda faqat ID ishlatiladi.
    |
    */

    'sport_keys' => [
        1 => 'soccer',
        2 => 'basketball',
        3 => 'tennis',
        4 => 'hockey',
        5 => 'mma',
        6 => 'cricket',
        9 => 'motorsport',
        10 => 'rugby',
        11 => 'golf',
        12 => 'american_football',
        17 => 'baseball',
    ],

    /*
    | ESPN kodining birinchi bo'lagi ("basketball/nba") → sport kaliti.
    | Yuqoridagi ID xaritasidan USTUN: ID bazaga bog'liq (Postgres'da
    | ketma-ketlik siljisa boshqacha chiqadi), ESPN kodi esa har doim bir xil.
    */
    'espn_sport_keys' => [
        'soccer' => 'soccer',
        'basketball' => 'basketball',
        'football' => 'american_football',
        'hockey' => 'hockey',
        'baseball' => 'baseball',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ochko qoidalari (ComputedProvider uchun)
    |--------------------------------------------------------------------------
    |
    | Kalit — yuqoridagi sport_keys qiymati. ComputedProvider jadvalni
    | shu qoidalar bo'yicha hisoblaydi.
    |
    | Hokkeyda 'otw'/'otl' — qo'shimcha vaqt yoki bullitdagi g'alaba/mag'lubiyat
    | (NHL: g'alaba 2, qo'shimcha vaqtda yutqazish ham 1 ochko beradi).
    | Basketbol/NBA da jadval ochko bilan emas, g'alaba foizi bilan
    | tuziladi — 'win' => 1 shartli, asosiysi tiebreakers dagi win_pct.
    |
    | Liga darajasida boshqacha bo'lsa — leagues.tiebreakers JSON ustuni
    | ustunlik qiladi (masalan 2 ochkoli eski tizim).
    |
    */

    'points' => [
        'soccer' => ['win' => 3, 'draw' => 1, 'loss' => 0],
        'hockey' => ['win' => 2, 'otw' => 2, 'otl' => 1, 'draw' => 1, 'loss' => 0],
        'basketball' => ['win' => 1, 'draw' => 0, 'loss' => 0],
        'american_football' => ['win' => 1, 'draw' => 0.5, 'loss' => 0],
        'baseball' => ['win' => 1, 'draw' => 0, 'loss' => 0],
        'rugby' => ['win' => 4, 'draw' => 2, 'loss' => 0],
        'cricket' => ['win' => 2, 'draw' => 1, 'loss' => 0],

        // Sport ro'yxatda bo'lmasa — futbol qoidasi (eng keng tarqalgan)
        'default' => ['win' => 3, 'draw' => 1, 'loss' => 0],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenglikni buzish tartibi (tiebreakers)
    |--------------------------------------------------------------------------
    |
    | Jadvalni saralash ketma-ketligi: birinchi mezon teng chiqsa —
    | keyingisiga o'tiladi. Har bir element: 'ustun:yo'nalish'.
    | Ustun nomlari `standings` jadvali bilan BIR XIL.
    |
    | Maxsus kalitlar (DB ustuni emas, hisoblanadi):
    |   win_pct — g'alaba foizi (won / played), NBA/NFL/MLB uchun asosiy mezon
    |
    | Liga o'z qoidasini `leagues.tiebreakers` JSON ustunida saqlashi mumkin —
    | u bu yerdagi sukut qiymatidan USTUN turadi (masalan La Liga'da gol
    | farqidan oldin shaxsiy uchrashuvlar hisobga olinadi).
    |
    */

    'tiebreakers' => [
        // Futbol: ochko → gol farqi → urilgan gol
        'soccer' => ['points:desc', 'goal_diff:desc', 'goals_for:desc', 'won:desc'],

        // Hokkey: ochko → kamroq o'yin (zaxirada o'yin) → g'alaba
        'hockey' => ['points:desc', 'played:asc', 'won:desc', 'goal_diff:desc'],

        // AQSh ligalari: g'alaba foizi birinchi — jadvalda o'yinlar soni teng emas
        'basketball' => ['win_pct:desc', 'won:desc', 'goal_diff:desc'],
        'american_football' => ['win_pct:desc', 'won:desc', 'goal_diff:desc'],
        'baseball' => ['win_pct:desc', 'won:desc', 'goal_diff:desc'],

        'rugby' => ['points:desc', 'goal_diff:desc', 'goals_for:desc'],
        'cricket' => ['points:desc', 'won:desc', 'goal_diff:desc'],

        'default' => ['points:desc', 'goal_diff:desc', 'goals_for:desc'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mavsum (season) formati
    |--------------------------------------------------------------------------
    |
    | leagues.current_season bo'sh bo'lsa, SportsDataManager mavsumni shu
    | qoidalar bo'yicha o'zi aniqlaydi.
    |
    | split_year_sports — mavsumi ikki yilga cho'ziladigan sportlar
    | (sports_category_id): futbol, basketbol, hokkey, amerikan futboli.
    | Ular uchun format "2026-2027". Beysbol esa bitta yil ichida tugaydi →
    | "2026".
    |
    | start_month — yangi mavsum boshlanadigan oy (iyul). Dekabrda
    | "2026-2027", mart oyida esa hali ham "2026-2027" chiqishi uchun.
    |
    */

    'season' => [
        'split_year_sports' => [1, 2, 4, 12],
        'start_month' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Fixtures sukut oralig'i
    |--------------------------------------------------------------------------
    |
    | fixtures() ga CarbonPeriod berilmaganda bugundan necha kun oldinga
    | qaraladi. DIQQAT: ESPN scoreboard BITTA kunni qaytaradi — ya'ni bu
    | raqam to'g'ridan-to'g'ri so'rovlar soniga aylanadi. 7 kun = 7 so'rov.
    | Kattalashtirishdan oldin providers.espn.rate_limit ga qarang.
    |
    */

    'fixtures' => [
        'default_days' => env('SPORTS_DATA_FIXTURE_DAYS', 7),
        'max_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | O'yin tafsilotlari (matches:sync-details)
    |--------------------------------------------------------------------------
    |
    | Tafsilot = sostav, forma, H2H, voqealar. Har bir o'yin uchun ALOHIDA
    | tashqi so'rov kerak, shuning uchun qamrov ataylab tor:
    |
    |   soon_hours    — necha soat ichida boshlanadigan o'yinlar olinadi.
    |                   ESPN sostavni kikoffga ~1 soat qolganda beradi
    |                   (jonli tekshirilgan: kelajakdagi o'yinda rosters bo'sh),
    |                   shuning uchun undan oldin so'rash deyarli bekor.
    |   stale_minutes — shuncha vaqtdan eski tafsilot qayta so'raladi.
    |   max_per_run   — bitta ishga tushishdagi so'rov chegarasi.
    |                   providers.espn.rate_limit (daqiqasiga ~20) bilan solishtiring.
    |
    */

    'details' => [
        'soon_hours' => env('SPORTS_DATA_DETAILS_SOON_HOURS', 6),
        'stale_minutes' => env('SPORTS_DATA_DETAILS_STALE_MINUTES', 10),
        'max_per_run' => env('SPORTS_DATA_DETAILS_MAX_PER_RUN', 30),
        // Match sahifasi tafsilotni bazadan o'qiydi; bu TTL faqat o'sha
        // o'qishni keshlaydi (tashqi so'rov EMAS)
        'page_cache_ttl' => env('SPORTS_DATA_DETAILS_PAGE_TTL', 300),
    ],

];
