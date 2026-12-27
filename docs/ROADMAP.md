# SPORTTV.PRO — Rivojlantirish rejasi

> Yo'llar (`app/`, `config/`, `.env` …) va `php artisan` / `composer` / `npm` buyruqlari
> **`backend/`** ga nisbatan. `docker/`, `docs/`, `docker-compose.yml` — repo ildizida.

> Tuzilgan: 2026-12-21 · Asos: to'liq kod auditi + jonli API sinovlari
> Oxirgi yangilanish: 2026-12-26 · Oldingi hujjat: [2026-05-19 auditi](archive/audit-2026-05-19.md) (2026-05-19)

---

## Holat xulosasi (2026-12-26)

> 1–9 fazalardagi barcha belgilanmagan bandlar 2026-12-26 da kod bilan birma-bir
> solishtirilgan (ilgari `[x]` bo'lganlari — tanlab).
> `[x]` — kodda bor, `[~]` — qisman (nima qolgani band ostida), `[ ]` — yo'q.
> Bandlar matni dastlabki holatni tasvirlaydi ("hozir ..." — reja tuzilgan payt).

| Faza | Holat | Izoh |
|---|---|---|
| **0** To'xtatuvchi tuzatishlar | ✅ Yakunlandi | 8/8. `strip_tags` → HTMLPurifier ham qo'shildi (quyida) |
| **1** Provider qatlami | ✅ Yakunlandi | 6/6, DTO + fixture naqshi |
| **2** Normallashtirish | ✅ Yakunlandi | Migratsiya, modellar, backfill, FK indekslari. Mayda qoldiq: 2.4 (ishlatilmaydigan config) |
| **3** Turnir jadvallari | ✅ Yakunlandi | 16 liga jonli sinxronlangan, 376 qator. Mayda qoldiq: 3.5 (`SportsOrganization` JSON-LD) |
| **4** Match sahifasi | 🟡 Deyarli | Ma'lumot + forma/H2H/sostav/voqealar/translyatsiya ✅ · **4.9** (bog'liq yangiliklar) qoldi |
| **5** Jamoalar | 🟡 Deyarli | Sahifa, sitemap, backfill 100% ✅ · **5.3/5.4** (o'yinchi, bombardir), **5.5** qoldi |
| **6** Live tajriba | ✅ Yakunlandi | Skorbord + API + kesh; `activeViewers` P-6 ham hal bo'ldi |
| **7** Kontent mashinasi | 🟡 Deyarli | Tarjima, parallel parse, RSS manbalar DB'da + admin UI ✅ · **7.1** (maqola va rasm job'lari) qoldi |
| **8** Monitoring, CI | 🟡 Deyarli | Dead-man switch, Telegram, GitHub Actions ✅ · **8.5** (locale fallback testlari) qoldi |
| **9** Audit qoldiqlari | ✅ | 13/13 |
| **10** Foydalanuvchi | ⬜ Boshlanmagan | Trafik kelgandan keyin |

**Testlar: 676 ta** (DNS yo'q muhitda 1 tasi o'tkazib yuboriladi). Boshlanishida 2 ta default `ExampleTest` edi.
CI: `.github/workflows/ci.yml` — pint, 8.2/8.3 testlar, Postgres migratsiya+rollback+testlar,
Vite build, `composer audit`.

### Jonli ma'lumot holati (2026-12-23)

| Nima | Soni |
|---|---|
| Ligalar | 18 (Europa va Conference League qo'shildi) |
| Jadval qatorlari | 376 · `form` to'ldirilgan 78 ta |
| Matchlar | 206 (127 kelgusi, 79 tugagan) |
| Match tafsilotlari | 119 |

`form` faqat **tugagan** o'yinlardan hisoblanadi — qolgan ligalarda u uchun
`matches:fetch --league=<slug> --past=14` ishlatiladi.

---

## Jonli sinovdan chiqqan yangi faktlar (2026-12-21/22)

Bular rejadagi taxminlarni tasdiqladi yoki to'g'riladi — kelajakdagi qarorlar uchun
asos:

- **TheSportsDB bepul kaliti `3` BUTUNLAY O'CHIRILGAN.** API javobi so'zma-so'z:
  *"The old '3' Free Sports API key is permanently disabled"*. Test kaliti `123`
  ishlaydi, lekin qattiq kesilgan: jadval → **5 qator**, `eventsnextleague` →
  **1 match**. Production uchun yaroqsiz.
- **ESPN kalitsiz to'liq ishlaydi.** 16 ta liganing `standings` va `scoreboard`
  endpointlari 200 OK va to'g'ri JSON qaytardi. Kodlar
  `config/sports_data.php:espn_codes` da saqlangan.
- **ESPN `form` maydonini BERMAYDI.** Shuning uchun `standings` dagi `form` ustunini
  faqat `standings:compute` (`ComputedProvider`) to'ldiradi — u `matches` dan
  hisoblaydi. Demak form ustuni Faza 2.4 backfill tugaguncha bo'sh qoladi.
- **ESPN sana ORALIG'INI qo'llab-quvvatlamaydi.** `?dates=A-B` 0 ta natija beradi —
  faqat bitta kun. `EspnProvider::fixtures()` CarbonPeriod bo'ylab kun-ma-kun
  aylanadi: 7 kun = 7 so'rov. `fixtures.default_days` ni oshirishdan oldin
  `providers.espn.rate_limit` ga qarang.
- **`User-Agent` da qavs ichidagi URL → ESPN 403.** `'SportTV.pro/1.0 (+https://...)'`
  bloklanadi, `'SportTV.pro/1.0'` o'tadi. Shu sababli `PoliteClient::USER_AGENT`
  qavssiz (§1.2 dagi dastlabki reja o'zgartirildi).
- **O'zbekiston Superligasi ESPN'da YO'Q** (`soccer/uzb.1` mavjud emas) → u uchun
  `wikipedia` driveri ishlatiladi, `LeaguesSeeder` da `provider='wikipedia'`.
- **Composer bog'liqliklari yangilandi: amaldagi zaifliklar 131 → 0** (commit
  `71b76c4`). Jumladan `laravel/framework` dagi **CRITICAL auth bypass
  CVE-2026-114509**. Joriy versiya — `v12.77.0`.

---

## 0. Boshlang'ich holat — nima ishlamayapti

Audit va jonli sinovlar natijasi:

| Holat | Tafsilot |
|---|---|
| ❌ **Match pipeline butunlay o'lik** | `config/match_sources.php:19` dagi TheSportsDB kaliti `3` **butunlay o'chirilgan**. `fetch()` xatoni yutib `[]` qaytaradi (`FetchMatchesCommand.php:199`), shuning uchun log "0 ta match yangilandi" deb xotirjam yozadi. Noma'lum muddatdan beri hech qanday fixture kelmayapti. |
| ❌ **Turnir jadvali infratuzilmasi yo'q** | `leagues` jadvali yo'q, `teams` jadvali yo'q, `standings` jadvali yo'q. `matches.home_team` — oddiy **matn**, `matches.league` — oddiy **matn**, `matches.score` — `"2-1"` ko'rinishidagi **matn**. Jadval qurish uchun hech qanday poydevor yo'q. |
| ❌ **Bepul API yetarli emas** | Yangi test kaliti `123` ishlaydi, lekin: jadval → **5 qator** (20 o'rniga), `eventsnextleague` → **1 match**. Production uchun yaroqsiz. Premium $9/oy. |
| ⚠️ **Tarjima zanjiri repodan tashqarida** | `news_imports` qatorlarini kodda hech kim o'qimaydi — faqat tashqi n8n. Workflow JSON versiya nazoratida yo'q. |
| ⚠️ **Monitoring nol** | 7 ta cron vazifada bitta ham `onFailure()` yo'q. Sinsa — hech kim bilmaydi (yuqoridagi birinchi qator aynan shuning oqibati). |
| ⚠️ **Production sozlanmagan** | `.env`: `APP_ENV=local`, `APP_DEBUG=true`, `CACHE_STORE=file` (Redis konteyner bo'sh ishlayapti). |

---

## 1. Ma'lumot manbai strategiyasi — pulsiz yechim

HTML scraping'ni **oxirgi chora** sifatida ishlatamiz. Avval kalitsiz JSON manbalarini tekshirdim — natija:

### ESPN public JSON (asosiy manba) ✅

```
https://site.api.espn.com/apis/v2/sports/{sport}/{league}/standings
https://site.api.espn.com/apis/site/v2/sports/{sport}/{league}/scoreboard?dates=YYYYMMDD
https://site.api.espn.com/apis/site/v2/sports/{sport}/{league}/summary?event={id}
```

Kalit kerak emas, ro'yxatdan o'tish kerak emas. **Sinovdan o'tkazilgan qamrov (2026-12-21):**

| Liga | Kod | Jadval |
|---|---|---|
| Premier League | `soccer/eng.1` | 20 qator ✅ |
| La Liga | `soccer/esp.1` | 20 ✅ |
| Bundesliga | `soccer/ger.1` | 18 ✅ |
| Serie A | `soccer/ita.1` | 20 ✅ |
| Ligue 1 | `soccer/fra.1` | 18 ✅ |
| Champions League | `soccer/uefa.champions` | 36 ✅ |
| AFC Champions League | `soccer/afc.champions` | 32 ✅ |
| Rossiya Premer Ligasi | `soccer/rus.1` | 16 ✅ |
| Turkiya Süper Lig | `soccer/tur.1` | 18 ✅ |
| Saudiya Pro League | `soccer/ksa.1` | 18 ✅ |
| Yaponiya J1 | `soccer/jpn.1` | 20 ✅ |
| NBA | `basketball/nba` | 30 (2 konferensiya) ✅ |
| NFL | `football/nfl` | 32 (2 konferensiya) ✅ |
| NHL | `hockey/nhl` | 32 (2 konferensiya) ✅ |
| MLB | `baseball/mlb` | 30 (2 liga) ✅ |
| **O'zbekiston Superligasi** | `soccer/uzb.1` | **❌ yo'q** |

`summary?event={id}` endpointi quyidagi bloklarni qaytaradi — bular to'g'ridan-to'g'ri match sahifasi funksiyalariga aylanadi:

```
rosters        → sostavlar
lastFiveGames  → forma + H2H
broadcasts     → "qayerda ko'rish mumkin"
standings      → match sahifasidagi mini-jadval
news, videos   → bog'liq kontent
pickcenter     → koeffitsiyent/prognoz
```

**Muhim ogohlantirish:** bu ESPN'ning o'z sayti ishlatadigan hujjatlashtirilmagan endpoint. Autentifikatsiyani chetlab o'tish yo'q, lekin SLA ham yo'q — istalgan kuni o'zgarishi mumkin. Shuning uchun **driver arxitekturasi** majburiy (§2): manba almashtirilishi 1 ta klass o'zgartirish bo'lishi kerak. Odob qoidalari: `User-Agent` ni to'g'ri ko'rsatish, so'rovlarni cache'lash, daqiqasiga ~20 tadan oshirmaslik.

### Wikipedia (scraper — faqat ESPN qoplamaganiga) ✅

O'zbekiston Superligasi uchun — `uz.wikipedia.org` da maqola bor va API orqali olinadi:

```
https://uz.wikipedia.org/w/api.php?action=parse&page=...&prop=text&format=json
```
Litsenziya **CC-BY-SA** — qonuniy, lekin **atribut talab qiladi** (sahifa pastida "Manba: Vikipediya" + havola).

### openfootball/football.json (tarixiy ma'lumot) ✅
GitHub'dagi **CC0** (mutlaqo erkin) JSON arxivi — o'tgan mavsumlar uchun backfill.

### Yakuniy arxitektura

```
1) EspnProvider        — asosiy: jadval + fixture + live hisob + sostav   (16 liga)  ✅ yozildi
2) WikipediaProvider   — scraper: ESPN qoplamagan ligalar (UZ Superligasi)           ✅ yozildi
3) ComputedProvider    — o'z finished matchlaridan jadvalni O'ZI hisoblaydi          ✅ yozildi
4) TheSportsDbProvider — faqat logo/metadata                      ⬜ config'da bor, KLASS YO'Q
```

> **4-band holati:** `config/sports_data.php` da `thesportsdb` driveri sozlangan,
> lekin `TheSportsDbProvider` klassi hali yozilmagan. Bu ataylab qoldirilgan va
> xavfsiz: `SportsDataManager` klassni qura olmasa `Log::warning` yozib `computed`
> zaxirasiga o'tadi (`SportsDataManagerTest` shuni tekshiradi). Logo/metadata
> to'ldirish kerak bo'lganda yoziladi.

**№3 eng muhimi.** Ma'lumot modeli normallashgandan keyin (§3) turnir jadvalini tashqi manbasiz, o'z `matches` jadvalingizdan hisoblash mumkin bo'ladi. Bu har qanday API uzilishida **ishlashda davom etadigan** zaxira. Hech bir raqobatchida bu yo'q.

**Huquqiy eslatma:** sport natijalari va turnir jadvallari — *faktlar*, aksariyat yurisdiksiyalarda mualliflik huquqi obyekti emas. Nusxa ko'chirib bo'lmaydigani — **tahririy matn, rasm va video**. Shuning uchun reja faqat raqamlarni oladi; maqola matnini emas.

---

## FAZA 0 — To'xtatuvchi tuzatishlar `1-2 kun` 🔴

Qolgan hammasi shunga bog'liq.

- [x] **0.1** `config/match_sources.php:19` → kalitni `3` dan `123` ga (vaqtinchalik, Faza 1 da ESPN'ga o'tadi)
- [x] **0.2** `FetchMatchesCommand::fetch()` — xatoni yutishni to'xtatish: `[]` o'rniga exception, `return self::FAILURE`
- [x] **0.3** `.env.production.example` — 106 ta kalit, har biri kodda o'qilishi tekshirilgan:
      ```
      APP_ENV=production  APP_DEBUG=false  LOG_LEVEL=warning
      APP_URL=https://sporttv.pro
      CACHE_STORE=redis  SESSION_DRIVER=redis  QUEUE_CONNECTION=redis
      SESSION_SECURE_COOKIE=true
      ```
      `chmod 600 .env` · Redis konteyner allaqachon ishlayapti
- [x] **0.4** SSRF: `StreamProxyController.php:25,81` → `'allow_redirects' => false`
- [x] **0.5** `bootstrap/app.php` → `$middleware->throttleApi()` + `trustProxies(at: '*')`
- [x] **0.6** `routes/web.php:141` → login'ga `->middleware('throttle:5,1')`
- [x] **0.7** HTML sanitatsiya: `mews/purifier` o'rnatish, `NewsImportController` va `Admin/NewsController` ni unga o'tkazish (`strip_tags` atributlarni saqlaydi — yetarli emas)
- [x] **0.8** `SecurityHeaders` ga `Content-Security-Policy` + `Strict-Transport-Security`

---

## FAZA 1 — Provider qatlami + scraper yadrosi `3-4 kun` 🔴

Bitta interfeys, almashtiriladigan driverlar. Keyingi hamma narsa shunga tayanadi.

```
app/Services/SportsData/
├── Contracts/SportsDataProvider.php
├── DTO/
│   ├── StandingRow.php
│   ├── FixtureData.php
│   └── TeamData.php
├── Providers/
│   ├── EspnProvider.php
│   ├── WikipediaProvider.php
│   ├── ComputedProvider.php
│   └── TheSportsDbProvider.php
├── SportsDataManager.php      // Laravel Manager pattern, config'dan driver tanlaydi
└── Support/
    ├── PoliteClient.php       // rate limit + retry + backoff + cache + User-Agent
    └── HtmlTableParser.php    // Wikipedia/HTML jadvallari uchun
```

```php
interface SportsDataProvider
{
    public function standings(League $league, string $season): Collection;  // StandingRow[]
    public function fixtures(League $league, CarbonPeriod $period): Collection;
    public function liveScores(League $league): Collection;
    public function matchDetail(SportMatch $match): ?MatchDetailData;
    public function supports(League $league): bool;
}
```

- [x] **1.1** Interfeys + DTO'lar (DTO muhim: provider almashganda controller/view o'zgarmaydi)
- [x] **1.2** `PoliteClient` — har bir host uchun alohida rate limiter (`RateLimiter::attempt`), 3 marta retry + eksponensial backoff, javobni 60s cache, `User-Agent: SportTV.pro/1.0 (+https://sporttv.pro)`
- [x] **1.3** `EspnProvider` — standings + fixtures + liveScores
- [x] **1.4** `HtmlTableParser` + `WikipediaProvider` — UZ Superligasi uchun
- [x] **1.5** `SportsDataManager` + `config/sports_data.php`:
      ```php
      'leagues' => [
          'premier-league' => ['driver' => 'espn', 'code' => 'soccer/eng.1'],
          'uzb-superliga'  => ['driver' => 'wikipedia', 'page' => '...'],
          'some-cup'       => ['driver' => 'computed'],
      ],
      ```
- [x] **1.6** Har bir provider uchun test — **HTTP javoblari fixture sifatida saqlanadi** (`tests/Fixtures/espn/*.json`). Bu parser testlarini tarmoqsiz ishlatish imkonini beradi va ESPN formatni o'zgartirsa, test darhol qizaradi.

> **1.6 ni o'tkazib yubormang.** Scraper/parser arxitekturasining butun xavfi — manba formatini jimgina o'zgartirishi. Fixture testlari buning yagona himoyasi.

---

## FAZA 2 — Ma'lumot modelini normallashtirish `3-5 kun` 🔴

**Turnir jadvali uchun majburiy poydevor.** Hozir jamoa — matn, shuning uchun "Arsenal" va "Arsenal FC" ikki xil jamoa.

### 2.1 `leagues` jadvali
```php
Schema::create('leagues', function (Blueprint $table) {
    $table->id();
    $table->string('external_id')->nullable()->unique();   // espn:soccer/eng.1
    $table->foreignId('sports_category_id')->constrained()->cascadeOnDelete();
    $table->string('slug')->unique();
    $table->string('name');
    $table->string('short_name', 50)->nullable();
    $table->char('country_code', 2)->nullable();
    $table->string('logo')->nullable();
    $table->string('current_season', 20)->nullable();      // "2026-2027"
    $table->string('provider', 20)->default('espn');
    $table->string('provider_code')->nullable();
    $table->boolean('has_standings')->default(true);
    $table->boolean('is_active')->default(true);
    $table->unsignedInteger('sort_order')->default(0);
    $table->timestamps();

    $table->index(['sports_category_id', 'is_active', 'sort_order']);
    $table->index('is_active');
});
```

> Ligalarni **DB'ga** ko'chiramiz — hozir `config/match_sources.php` da. Bu loyihaning o'z `languages` konvensiyasiga mos keladi va admin paneldan liga qo'shish imkonini beradi (deploy kerak emas).

### 2.2 `teams` jadvali
```php
Schema::create('teams', function (Blueprint $table) {
    $table->id();
    $table->string('external_id')->nullable()->unique();
    $table->foreignId('sports_category_id')->nullable()->constrained()->nullOnDelete();
    $table->string('slug')->unique();
    $table->string('name');
    $table->string('short_name', 50)->nullable();
    $table->json('aliases')->nullable();       // ["Arsenal FC","Arsenal London"] — moslashtirish uchun
    $table->string('logo')->nullable();
    $table->char('country_code', 2)->nullable();
    $table->string('venue')->nullable();
    $table->unsignedSmallInteger('founded')->nullable();
    $table->timestamps();

    $table->index('sports_category_id');
});
```

`aliases` — eski matn ustunlardagi nomlarni jamoalarga bog'lash uchun hal qiluvchi.

### 2.3 `matches` ni kengaytirish
```php
Schema::table('matches', function (Blueprint $table) {
    $table->foreignId('league_id')->nullable()->after('sports_category_id')
          ->constrained()->nullOnDelete();
    $table->foreignId('home_team_id')->nullable()->after('league_id')
          ->constrained('teams')->nullOnDelete();
    $table->foreignId('away_team_id')->nullable()->after('home_team_id')
          ->constrained('teams')->nullOnDelete();
    $table->unsignedTinyInteger('home_score')->nullable()->after('score');
    $table->unsignedTinyInteger('away_score')->nullable()->after('home_score');
    $table->string('season', 20)->nullable();
    $table->string('round', 50)->nullable();          // "Matchday 17"
    $table->unsignedSmallInteger('minute')->nullable(); // live daqiqa

    $table->index(['league_id', 'season', 'status']);
    $table->index(['home_team_id', 'kickoff_at']);
    $table->index(['away_team_id', 'kickoff_at']);
});
```

> Eski `home_team` / `away_team` / `league` / `score` matn ustunlari o'tish davrida saqlangan edi, **5.7 da o'chirildi**.

### 2.4 Backfill
- [x] `teams:backfill` (vazifasi tugagach 5.7 da o'chirildi) — mavjud `matches` dagi noyob jamoa nomlaridan `teams` yaratish, `aliases` orqali fuzzy moslashtirish, keyin `home_team_id`/`away_team_id` to'ldirish
- [x] `matches:split-scores` (5.7 da o'chirildi) — `"2-1"` → `home_score=2, away_score=1`
- [~] `leagues:import` — `config/match_sources.php` dan `leagues` jadvaliga ko'chirish
      Ligalar DB'da, lekin alohida buyruq yozilmadi — `LeaguesSeeder` to'ldiradi.
      Qolgani: `config/match_sources.php` ni endi hech bir kod o'qimaydi (o'chirish
      kerak); ligalar uchun admin sahifasi yo'q.

### 2.5 Yo'l-yo'lakay tuzatiladigan auditdagi xatolar
- [x] **FK indekslari** (Postgres ularni avtomatik yaratmaydi — MySQL'dan farqli):
      `channels.sports_category_id`, `news.sports_category_id`, `news.news_category_id`,
      `matches.channel_id`, `channel_match.channel_id`, `news_tag_pivot.news_tag_id`,
      `news_imports.source_url`, `role_user.role_id`
      → `2026_12_21_000005_add_missing_indexes.php`, `matches.channel_id` esa
      `2026_12_21_000003` da.
- [x] `mapStatus()` — `$kichkoff` argumentini ishlatish (`FetchMatchesCommand.php:220`):
      `default => $kickoff->isPast() ? 'finished' : 'scheduled'` — status tebranishini to'xtatadi
      → mantiq `FixtureData::normalizeStatus()` ga ko'chgan, `EspnProvider` unga
      kickoff vaqtini uzatadi.
- [x] `FinishMatchesCommand` — mass `update()` o'rniga `chunkById` + `save()` (observer ishlashi uchun), `postponed`/`cancelled` ni chiqarib tashlash

---

## FAZA 3 — Turnir jadvallari `3-4 kun` 🟢 ← asosiy maqsad

### 3.1 Migratsiya
```php
Schema::create('standings', function (Blueprint $table) {
    $table->id();
    $table->foreignId('league_id')->constrained()->cascadeOnDelete();
    $table->foreignId('team_id')->constrained()->cascadeOnDelete();
    $table->string('season', 20);
    $table->string('group', 50)->default('');     // ⚠️ nullable EMAS — Postgres'da NULL != NULL,
                                                  //    unique indeks ishlamay qoladi
    $table->unsignedSmallInteger('position');
    $table->unsignedSmallInteger('played')->default(0);
    $table->unsignedSmallInteger('won')->default(0);
    $table->unsignedSmallInteger('drawn')->default(0);
    $table->unsignedSmallInteger('lost')->default(0);
    $table->smallInteger('goals_for')->default(0);
    $table->smallInteger('goals_against')->default(0);
    $table->smallInteger('goal_diff')->default(0);
    $table->smallInteger('points')->default(0);
    $table->string('form', 10)->nullable();       // "WWDLW"
    $table->string('note')->nullable();           // "Champions League" / "Relegation"
    $table->string('source', 20)->default('espn');
    $table->timestamp('synced_at')->nullable();
    $table->timestamps();

    $table->unique(['league_id', 'season', 'group', 'team_id']);
    $table->index(['league_id', 'season', 'position']);
});
```

`group` ustuni muhim — UCL (36 qator), NBA/NFL/NHL/MLB konferensiyalari va guruh bosqichlari uchun.

### 3.2 Commandlar
- [x] `standings:sync [--league=] [--season=]` — provider orqali barcha faol ligalar, `upsert()` bilan
- [x] `standings:compute --league=` — `ComputedProvider`: tugagan matchlardan jadvalni o'zi hisoblaydi
      (3 ochko g'alaba, tenglikda gol farqi → urilgan gol; liga qoidasi `leagues.tiebreakers` JSON'da)
- [x] Jadval o'zgarganda `SitemapCacheObserver` orqali cache tozalash
      → `upsert()` observer'ni ishga tushirmagani uchun ikkala buyruq ham keshni o'zi
      tozalaydi.

### 3.3 Schedule
```php
Schedule::command('standings:sync')
    ->hourly()->withoutOverlapping()->onOneServer()->runInBackground()
    ->pingOnFailure(config('services.healthchecks.standings'));

// O'yin kunlari tez-tez
Schedule::command('standings:sync --priority')
    ->everyTenMinutes()->between('14:00', '23:59')
    ->withoutOverlapping()->onOneServer();
```

### 3.4 Frontend
- [x] `GET /{locale}/standings` — barcha ligalar ro'yxati (sport bo'yicha guruhlangan)
- [x] `GET /{locale}/standings/{league:slug}` — to'liq jadval
- [x] `<x-standings-table :league :season :compact />` Blade komponenti
      → amalda `:groups :league :compact` (mavsumni controller tanlaydi).
- [x] Match sahifasida mini-jadval (ikki jamoa atrofidagi ±2 o'rin)
- [x] Bosh sahifada "Top 5" vidjeti
- [x] Mobil: gorizontal scroll + yopishqoq birinchi ustun (jamoa nomi)
- [x] Forma ustuni: `WWDLW` → rangli nuqtalar
- [x] Promotion/relegation zonalari — rangli chap chegara

### 3.5 SEO — bu fazaning asosiy daromadi
- [x] `/standings/{league}` uchun `$seo` + hreflang (5 til)
- [~] `SportsOrganization` + `ItemList` JSON-LD
      `ItemList` bor. Qolgani: `SportsOrganization`.
- [x] `sitemap-standings.xml`
- [x] Har bir til uchun `lang/*.json` kalitlari
      → `TranslationKeyIntegrityTest` kalitlar to'plami bir xilligini tekshiradi.

> **Nega aynan jadval:** "premer liga jadvali", "turnir jadvali", "таблица АПЛ" — bular **yuqori chastotali, past raqobatli** so'rovlar (ayniqsa o'zbek va rus tilida). Oqim sahifalaridan farqli, bu sahifalar DMCA'ga tushmaydi va AdSense tomonidan tasdiqlanadi. Loyihaning eng qimmatli SEO aktivi — shu.

---

## FAZA 4 — Match sahifasini boyitish `5-7 kun` 🟢

ESPN `summary` endpointi hammasini bepul beradi (yuqorida tasdiqlangan).

- [x] **4.1** `match_details` jadvali (JSON blob + `synced_at`) yoki Redis cache
- [x] **4.2** `matches:sync-details --live` — faqat live/yaqin matchlar uchun
- [x] **4.3** Head-to-head bloki — `lastFiveGames` dan
- [x] **4.4** Ikki jamoaning forma ko'rsatkichi
- [x] **4.5** Sostavlar — `rosters` dan (mavjud bo'lsa)
- [x] **4.6** Voqealar lentasi — gol, kartochka, almashtirish
- [x] **4.7** "Qayerda ko'rish" — `broadcasts` + o'z `channels` jadvali bilan birlashtirish
      ⚠️ Rasmiy tarqatuvchiga havola — bu **qonuniy** model (JustWatch), huquqiy xavfni kamaytiradi
- [x] **4.8** Mini-jadval (Faza 3.4)
- [ ] **4.9** Bog'liq yangiliklar — jamoa nomi bo'yicha
      (ilgari `[x]` edi, lekin kodda yo'q: `MatchController` yangilik o'qimaydi)
- [x] **4.10** `SportsEvent` JSON-LD

---

## FAZA 5 — Jamoalar va o'yinchilar `5-7 kun` 🟡

- [x] **5.1** `GET /{locale}/team/{slug}` — jamoa sahifasi
- [x] **5.2** Jamoa: keyingi/o'tgan o'yinlar, jadvaldagi o'rni, forma
- [ ] **5.3** `players` jadvali + sostav
- [ ] **5.4** `top_scorers` — bombardirlar ro'yxati (`/standings/{league}/scorers`)
- [ ] **5.5** Jamoa bo'yicha yangiliklar (teglar orqali)
- [x] **5.6** `sitemap-teams.xml`
- [x] **5.7** `matches` dan eski matn ustunlari (`home_team`, `away_team`, `league`,
      `score`) o'chirildi. Nom faqat FK dan, hisob faqat ikkita sondan. API matn
      shaklini saqlaydi. Migratsiya FK siz matn qolgan bo'lsa to'xtaydi — ma'lumot
      jimgina yo'qolmaydi; `down()` matnni FK dan qayta tiklaydi.

> Jamoa sahifalari — ikkinchi eng katta SEO manbai. "Arsenal o'yinlari", "Реал Мадрид расписание".

---

## FAZA 6 — Live tajriba `5-7 kun` 🟡

- [x] **6.1** `matches:fetch --scores` AYNAN SHUNI qiladi (bugun o'yini bor ligalar,
      faqat dirty qatorlar) — alohida `scores:live` buyrug'i dublikat bo'lardi
- [x] **6.2** Live hisoblarni Redis'ga (DB'ga emas) — keyin batch bilan DB'ga
- [x] **6.3** `GET /api/live/scores` — yengil JSON, 30s cache
- [x] **6.4** Alpine.js polling → keyinchalik SSE (`text/event-stream`)
- [x] **6.5** Bosh sahifada live skorbord vidjeti
- [x] **6.6** `activeViewers` ni cache'lash — **auditdagi P-6**: hozir har 30 soniyada
      har bir tomoshabin uchun `COUNT(DISTINCT)` ishlaydi, 1000 tomoshabinda
      daqiqasiga 2000 og'ir so'rov. `Cache::remember("viewers:{$id}", 30, ...)`

---

## FAZA 7 — Kontent mashinasi: tarjimani ichkariga olish `5-7 kun` 🟡

n8n'ga bog'liqlik — eng katta arxitektura qarzi. Biznesning yuragi versiya nazoratidan tashqarida.

### ✅ Bajarilgan (tarjima yadrosi)

n8n yo'li TEGILMAGAN va parallel ishlayapti — yangi yo'l production'da tasdiqlanmaguncha
`Api\NewsImportController` o'zgartirilmaydi.

| Nima | Qayerda | Holat |
|---|---|---|
| `TranslateNewsImportJob` — atomar da'vo, 3 urinish, backoff | `app/Jobs/` | ✅ |
| `ClaudeTranslator` — structured output, prompt keshi, glossariy | `app/Services/Translation/` | ✅ |
| `TranslationWriter` — News+NewsTranslation yozish (sync va batch uchun BITTA manba) | `app/Services/Translation/` | ✅ |
| `news:translate` — dispatcher, `--sync`, `--dry-run`, `--batch`, `--limit` | `app/Console/Commands/` | ✅ |
| `imports:reap` — 'processing' da qotganlarni qaytarish | `app/Console/Commands/` | ✅ (7.4) |
| **Batch API** — 50% arzon; `translation:collect-batches` cron'da har 15 daq. | `BatchTranslationService` | ✅ |
| **Qayta urinishda 2× to'lamaslik** — natija persist'dan oldin diskka | `news_imports.translation_payload` | ✅ |
| Manba tilini qayta yozish (copyright) — tarjima emas, rewrite | `ClaudeTranslator::buildUserPrompt()` | ✅ |
| `News::getImageUrlAttribute()` — tashqi URL buzilmaydi | `app/Models/News.php` | ✅ |

Testlar: `TranslateNewsImportJobTest`, `TranslationPipelineTest`, `TranslationBatchTest`,
`TranslationNoDoublePayTest` — barchasi mutatsiya bilan tekshirilgan (himoyani
o'chirganda aynan mo'ljallangan test qulaydi).

**Operator uchun eng muhim ogohlantirish:** `TRANSLATION_BATCH_ENABLED=true` qilsangiz
`translation:collect-batches` cron'da ishlayotgan bo'lishi SHART. Ishlamasa batch
yuboriladi, **puli to'lanadi**, lekin natija saytga hech qachon chiqmaydi.
Tekshirish: `php artisan schedule:list | grep collect-batches`.

### ⬜ Qolgan

- [~] **7.1** 🟡 QISMAN — `TranslateNewsImportJob` va `ParseFeedJob` ✅. Qolgani:
      ```
      ParseFeedJob      → har manba uchun (53 ta, parallel)
      FetchArticleJob   → har maqola, tries(3) + backoff([60,300,900])
      DownloadImageJob  → hotlink o'rniga yuklab olish (auditdagi P-4 ni ham yopadi)
      ```
- [x] **7.2** `news:parse` dispatcher'ga aylantirildi — har manba alohida `ParseFeedJob`,
      mantiq `FeedParser` xizmatida (job va `--sync` uni baham ko'radi)
- [x] **7.3** ~~`TranslateNewsJob`~~ → `TranslateNewsImportJob` bajarildi.
      **Narx qayta hisoblandi** (dastlabki taxmin noto'g'ri edi — 5 til emas 4 ta,
      800 so'z emas o'rtacha 409 so'z):
      `claude-opus-4-8` + Batch API, kuniga 100 maqola ≈ **oyiga ~$125**.
      Arzonroq kerak bo'lsa `TRANSLATION_MODEL=claude-sonnet-5` — interfeys o'zgarmaydi.
- [x] **7.4** `imports:reap --stuck=30m` — `processing` da qotganlarni qaytarish
- [x] **7.5** `news:sources` ni DB'ga ko'chirish + admin UI
- [x] **7.6** `news:check-sources` ni haftalik schedule (hozir **umuman** schedule emas,
      53 ta tashqi feed nazoratsiz) + `--fix` ni haqiqatan yozadigan qilish
      (hozir `CheckNewsSourcesCommand.php:94` faqat ekranga chiqaradi va `return` qiladi)

---

## FAZA 8 — Monitoring, testlar, CI `4-5 kun` 🔴

> Bu fazani kechiktirish — birinchi bo'limdagi "match pipeline o'lik va hech kim bilmagan"
> holatining aynan takrorlanishiga olib keladi.

- [x] **8.1** **Dead-man switch** — Healthchecks.io / BetterStack. Har vazifa oxirida ping;
      ping kelmasa Telegram. Bu "command umuman ishga tushmadi" holatini ham tutadi,
      `onFailure` esa tutmaydi:
      ```php
      ->pingOnSuccess(config('services.healthchecks.matches'))
      ->pingOnFailure(config('services.healthchecks.matches').'/fail')
      ```
- [x] **8.2** Barcha 7 vazifaga `onOneServer()` + `onFailure()` (hozir **bitta ham yo'q**)
- [x] **8.3** Telegram bot: stream oflayn, import sinди, provider formati o'zgardi
- [x] **8.4** `LOG_STACK=single,slack` — kanal `config/logging.php` da **tayyor**, ulanmagan
- [~] **8.5** Testlar. Qolgani: **locale fallback** (`/` redirecti tekshiriladi,
      `CF-IPCountry` / `Accept-Language` tanlovi — yo'q). Ro'yxat:
      - provider parserlari (saqlangan JSON fixture'lari bilan) ← **eng muhimi**
      - `standings:compute` arifmetikasi
      - `AdService` 3 bosqichli mantiq
      - `StreamProxyController::isInternalUrl()` SSRF qoidalari
      - locale fallback
      - analitika agregatsiyasi
- [x] **8.6** GitHub Actions: `pint --test`, `php artisan test`, `php -l`,
      `lang/*.json` kalit sinxronligi (hozir `ar.json` 22KB vs `ru.json` 40KB — aniq nomuvofiq)
- [x] **8.7** Git repo yaratish (**hozir yo'q**) + `.env` haqiqatan ignore bo'lishini tekshirish

---

## FAZA 9 — Audit qoldiqlari `3-4 kun` 🟡

- [x] `AdService` cache kaliti registri: yoziladi `ad:{slot}:xx`, o'chiriladi `ad:{slot}:XX`
      → kalitlar sanalmaydi, versiya qiymat ichida saqlanadi (2026-12-26).
- [x] `config/ads.php` ga `known_countries` qo'shish (kod uni o'qiydi, **lekin kalit yo'q**)
      → qo'shilmadi: versiyali keshga ro'yxat kerak emas, uni o'qiydigan kod
      o'chirildi (2026-12-26).
- [x] `Cache::remember` `null` ni saqlamaydi → sozlanmagan slot har sahifada 6 ortiqcha so'rov
      → bo'sh natija ham keshlanadi (2026-12-26).
- [x] `News::getImageUrlAttribute()` — `str_starts_with($path,'http')` tekshiruvi
- [x] `AggregateAnalytics` — `whereBetween` → `>=` / `<` (soat chegarasida ikki marta sanaydi)
      (2026-12-26)
- [x] `channel_id=null` qatori semantikasi: **butun sayt** jami ekani saqlandi, soatiga
      bitta ekanini qisman unique indeks kafolatlaydi, dashboard faqat shuni o'qiydi (2026-12-26)
- [x] `analytics_hourly` ni tozalash (hech qachon tozalanmaydi, abadiy o'sadi)
      (2026-12-26)
- [x] `SportsCategory` slug — xom nomdan, tarjimadan emas (2026-12-26)
- [x] `DatabaseSeeder` ga `RolePermissionSeeder` + `NewsTagsSeeder` (ro'yxatdan o'tmagan → RBAC o'lik)
- [x] Noma'lum sport slug'ida `abort(404)` (hozir 200 bilan filtrsiz ro'yxat — duplicate content)
      (2026-12-26)
- [x] `CLAUDE.md` — MySQL/SQLite deydi, aslida **pgsql**
- [x] `.env.example` — `DB_CONNECTION` ikki marta (2026-12-26)
- [x] `welcome.blade.php`, `SportsCategoriesSeeder.php` (dublikat) o'chirish
      `SportsCategoriesSeeder` dublikat emas ekan: qolgan sport turlarini qo'shadi va
      `DatabaseSeeder` da ishlatiladi. `welcome.blade.php` o'chirildi (2026-12-27).

---

## FAZA 10 — Foydalanuvchi funksiyalari `2 hafta` ⚪

Faqat trafik kelgandan keyin.

- [ ] Ro'yxatdan o'tish (hozir faqat admin auth)
- [ ] Sevimli jamoalar/ligalar
- [ ] Web push — "o'yin 15 daqiqadan keyin"
- [ ] PWA + offline jadval
- [ ] Natija prognozi / so'rovnomalar
- [ ] Izohlar (moderatsiya bilan)
- [ ] Qidiruv (Postgres FTS — `pg_trgm` allaqachon mavjud)

---

## Ustuvorlik matritsasi

| Faza | Davomiyligi | Ta'sir | Xavf agar qilinmasa |
|---|---|---|---|
| **0** To'xtatuvchilar | 1-2 kun | 🔴 Kritik | Sayt o'liq ma'lumot bilan ishlaydi, SSRF ochiq |
| **1** Provider qatlami | 3-4 kun | 🔴 Kritik | Keyingi hamma narsa bloklangan |
| **2** Normallashtirish | 3-5 kun | 🔴 Kritik | Jadval **imkonsiz** |
| **3** Turnir jadvallari | 3-4 kun | 🟢 Yuqori | Asosiy SEO aktivi yo'q |
| **8** Monitoring | 4-5 kun | 🔴 Kritik | Sinish jimgina davom etadi |
| **4** Match sahifasi | 5-7 kun | 🟢 Yuqori | Sahifada ushlanish past |
| **7** Kontent mashinasi | 5-7 kun | 🟡 O'rta | n8n'ga bog'liqlik, qo'lda ish |
| **5** Jamoalar | 5-7 kun | 🟡 O'rta | 2-chi SEO manbai yo'q |
| **6** Live | 5-7 kun | 🟡 O'rta | Qaytib kelish past |
| **9** Audit qoldiqlari | 3-4 kun | 🟡 O'rta | Sekinlik, noto'g'ri analitika |
| **10** Foydalanuvchi | 2 hafta | ⚪ Past | — |

**Tavsiya etilgan tartib:** `0 → 1 → 2 → 3 → 8 → 4 → 7 → 5 → 6 → 9 → 10`

Faza 8 (monitoring) 3-dan keyin **ataylab** qo'yilgan: birinchi real qiymat (jadval) yetkazilgach, darhol uni kuzatish kerak. Undan oldin kuzatadigan narsa yo'q.

**Jami Faza 0-8: ~5-6 hafta** (bir kishi, to'liq band).
**Minimal ishlaydigan natija (0+1+2+3): ~2 hafta** — shundan keyin saytda haqiqiy turnir jadvallari bo'ladi.

---

## Xarajat

| Element | Oyiga |
|---|---|
| ESPN / Wikipedia / openfootball | **$0** |
| Claude API (tarjima, kuniga 100 maqola) | ~$45 |
| Healthchecks.io | $0 (bepul tarif yetarli) |
| VPS + Postgres + Redis | mavjud |
| **Jami qo'shimcha** | **~$45/oy** |

TheSportsDB Premium ($9/oy) **shart emas** — ESPN undan ko'proq ma'lumot beradi (sostav, broadcasts, H2H) va bepul.

---

## Asosiy texnik qoidalar

1. **Hech qachon provider'ga to'g'ridan-to'g'ri bog'lanmang.** Controller va view faqat DTO ko'radi.
2. **Har bir parser uchun fixture testi.** Manba formatni o'zgartirsa — test qizaradi, production emas.
3. **Hech qachon xatoni yutmang.** `catch { return []; }` — bu loyihani o'ldirgan naqsh. Log + alert + `FAILURE`.
4. **Jadvalni o'zingiz ham hisoblay oling.** `ComputedProvider` — har qanday tashqi uzilishda zaxira.
5. **Mass `update()` ishlatmang.** Observer ishlamaydi → cache eskiradi (`FinishMatchesCommand` buning jonli misoli).
6. **Yangi tashqi so'rov = yangi queue job.** HTTP so'rov ichida tashqi API chaqirmang.
