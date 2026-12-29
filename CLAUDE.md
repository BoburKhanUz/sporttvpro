# CLAUDE.md

Bu fayl Claude Code (claude.ai/code) uchun shu repozitoriyada ishlashda yo'riqnoma beradi.

## Papkalar

```
backend/              Laravel loyihasi (app, config, routes, tests, .env …)
docker/               Dockerfile, nginx, php sozlamalari, translator/ (lokal tarjimon)
docs/                 hujjatlar; docs/archive/ — tarixiy, amal qilmaydi
docker-compose.yml    saytning hamma xizmati; ildizdan ishga tushiriladi
```

**Bu fayldagi `app/`, `config/`, `tests/` kabi yo'llar va barcha `composer`,
`php artisan`, `npm`, `pint` buyruqlari `backend/` ga nisbatan** (`cd backend`).
`docker compose` va `git` — ildizdan. Testlar Docker fayllarini
`base_path('../docker/...')` orqali o'qiydi.

## Commands

**To'liq dev muhiti** (server + queue + loglar + Vite, hammasi bitta buyruqda):
```bash
composer run dev
```

**Birinchi marta sozlash:**
```bash
composer run setup
```

**Testlarni ishga tushirish:**
```bash
composer run test
# yoki bitta test fayli:
php artisan test tests/Feature/SomeTest.php
# yoki filtr bilan:
php artisan test --filter=EspnProviderTest
```

**Frontend assetlarini yig'ish:**
```bash
npm run build   # production
npm run dev     # faqat Vite HMR
```

**Kod formatlash (Laravel Pint):**
```bash
./vendor/bin/pint
```

**Shu loyihaga tegishli artisan buyruqlari:**
```bash
# Turnir jadvallari
php artisan standings:sync                      # tashqi manbadan (ESPN/Wikipedia) tortadi
php artisan standings:sync --league=<slug|id> --season=2026-2027
php artisan standings:sync --priority           # faqat bugun o'yini bor ligalar
php artisan standings:compute                   # o'z matches jadvalidan hisoblaydi (form ham)
php artisan standings:compute --league=<slug|id> --force

# Matchlar
php artisan matches:fetch                       # fixture import (hozircha TheSportsDB yo'lida)
php artisan matches:fetch --scores              # faqat hisoblarni yangilaydi
php artisan matches:finish                      # vaqti o'tgan scheduled -> finished

# Oqimlar va analitika
php artisan stream:health-check                 # barcha faol HLS manifestlarini tekshiradi
php artisan stream:health-check --channel=<id>
php artisan analytics:aggregate                 # xom analitika hodisalarini agregatsiya qiladi
php artisan analytics:cleanup --days=30         # eski analitika ma'lumotini tozalaydi
php artisan vitals:report                       # haqiqiy tashrifchilardagi LCP/INP/CLS (p75)
php artisan csp:report                          # CSP kuzatuvi yig'gan tashqi domenlar

# Yangiliklar
php artisan news:parse                          # RSS manbalardan news_imports ga
php artisan news:check-sources                  # barcha RSS manba URL ini tekshiradi
php artisan news:translate                      # pending importlarni navbatga tashlaydi
php artisan news:translate --limit=1 --sync     # bitta maqolani navbatsiz, shu yerda (sinov)
php artisan translation:compare                 # bitta maqolani OpenRouter modellarida solishtiradi
php artisan imports:reap                        # 'processing' da qotgan importlarni tiklaydi
php artisan imports:reap --dry-run

php artisan migrate
php artisan cache:clear
```

## Arxitektura

### Ma'lumotlar bazasi — PostgreSQL 16
`DB_CONNECTION=pgsql` (`docker-compose.yml` da `postgres:16-alpine` xizmati, `pgdata` volume).
`config/database.php` dagi `env('DB_CONNECTION', 'sqlite')` sukut qiymati — Laravel'ning
o'zidan qolgan, unga tayanmang.

**Postgres'ning uchta MUHIM farqi — migratsiya yozishda doim yodda tuting:**

1. **FK ustunlariga indeks AVTOMATIK yaratilmaydi.** MySQL `foreign key` qo'yganda
   indeksni o'zi qo'shadi, Postgres esa YO'Q. Demak har bir `foreignId()` /
   `foreignIdFor()` uchun qo'lda `index()` kerak, aks holda teskari yo'nalishdagi
   so'rov seq scan'ga tushadi. Pivot jadvallarda ham: `['match_id','channel_id']`
   kompozit PK faqat `match_id` bo'yicha ishlaydi, `channel_id` alohida indeks talab
   qiladi. Qo'shilgan indekslar: `database/migrations/2026_12_21_000005_add_missing_indexes.php`.
2. **`NULL != NULL`.** Nullable ustun unique indeks tarkibida bo'lsa, indeks ishlamay
   qoladi va dublikat qatorlar paydo bo'ladi. Shuning uchun `standings.group`
   `nullable` EMAS — `default('')` (pastda "Turnir jadvallari" bo'limiga qarang).

3. **SQLite xatoni yashiradi.** Mavjud bo'lmagan ustunni satr deb qabul qiladi va
   varchar uzunligini tekshirmaydi. `with('homeTeam:id,logo_url')` (accessor!)
   testlarda yashil edi, Postgres'da esa jonli o'yin paytida bosh sahifa 500
   berardi. Shuning uchun CI testlarni Postgres'da HAM yuritadi.

### Localized routing
Barcha ommaviy sahifalar `/{locale}/...` ostida, `{locale}` — 2 harfli kod
(`en`, `uz`, `ru`, `es`, `ar` va h.k.). Ildiz `/` locale'ni avval Cloudflare
`CF-IPCountry`, keyin `Accept-Language` header'idan aniqlab redirect qiladi.
`SetLocale` middleware `app()->setLocale()` ni o'rnatadi va joriy locale'ni barcha
view'larga uzatadi. Marshrutlar `route('home', ['locale' => $locale])` ko'rinishida
nomlangan parametr ishlatadi.

### Tillar bazada
Yoqilgan tillar `languages` jadvalida saqlanadi, kodda qattiq yozilmagan.
`LanguageService` ularni 1 soat cache'laydi. Yangi til qo'shishda: DB'ga qator +
`lang/` ga fayl.

`Language` modeli ustunlari: `code`, `name`, `native_name`, `direction` (`ltr`/`rtl`
enum — `ar` uchun `rtl`), **`status`** (boolean, indeksli), `is_default`, `sort_order`.

> ⚠️ Ustun nomi `status`, `enabled` EMAS. Kodda `Language::enabled()` **scope**'i bor
> (`where('status', true)`) — shuning uchun "enabled" so'zi faqat scope nomi sifatida
> uchraydi; `where('enabled', ...)` deb yozsangiz SQL xatosi bo'ladi.

### Ko'p tilli yangiliklar
`News` — ota yozuv (kategoriya, status, rasm, published_at). Har bir til uchun kontent
`NewsTranslation` da (`title`, `slug`, `content`, `meta_description`), `language_id`
bo'yicha kalitlanadi. Tarjimalarni doim eager-load qiling:
`->with(['translations' => fn($q) => $q->where('language_id', $langId)])`.

### Yangilik tarjimasi (`app/Services/Translation/`)
To'liq hujjat: **[docs/TRANSLATION.md](docs/TRANSLATION.md)**.

```
news:parse → news_imports(status=pending) → news:translate (dispatcher)
  → TranslateNewsImportJob (queue) → Claude API (1 so'rov = BARCHA tillar)
  → News + NewsTranslation × N til → status=completed
```

> ⚠️ **n8n ESKIRGAN.** Ilgari `pending` dan keyingi bo'g'in tashqi n8n
> workflow'ida edi va **repoda umuman yo'q edi** — CI'da sinab bo'lmasdi,
> monitoring qamramasdi va n8n o'chganda `pending` qatorlar **jimgina
> to'planaverardi**. Endi tarjima Laravel ichida. Eski API
> (`app/Http/Controllers/Api/NewsImportController.php`) orqaga moslik uchun
> **hali ishlaydi** — buzmang; o'chirish shartlari `docs/n8n-integration.md`
> boshidagi banner'da. Ikkala yo'lni bir vaqtda yoqmang (ikki marta tarjima =
> ikki marta to'lov).

Sport provider qatlami bilan bir xil naqsh: job va controller API klientiga
**hech qachon to'g'ridan-to'g'ri bog'lanmaydi**, faqat `Translator` interfeysi,
`TranslationRequest` va `TranslatedArticle` bilan ishlaydi.

```
app/Services/Translation/
├── Contracts/Translator.php        // translate / supports / name
├── DTO/TranslationRequest.php      // news_imports qatori → normallashtirilgan so'rov
├── DTO/TranslatedArticle.php       // til → title/slug/body/meta_description + meta
├── Exceptions/TranslationException.php
├── ClaudeTranslator.php            // anthropic-ai/sdk driveri (sukut)
├── OpenRouterTranslator.php        // bepul model → arzon pullik; prompt va tekshiruv Claude'dan meros
├── DailyLimit.php                  // TRANSLATION_DAILY_LIMIT — kunlik qat'iy chegara
└── LocalTranslator.php             // TRANSLATION_DRIVER=local: Hy-MT3, o'z serverimizda
```

**Lokal driver** sekin (maqola ~25 daqiqa), shuning uchun alohida `translation`
navbat ulanishida ishlaydi; `job_timeout < retry_after` shartini buzmang. U qayta
yozmaydi, faqat tarjima qiladi — manba tilida matn CHIQMAYDI. Batafsil:
`docs/TRANSLATION.md`, 7-bo'lim.

Yagona sozlama nuqtasi — `config/translation.php` (enabled, driver, model,
max_tokens, timeout, target_languages, cache_ttl, style, glossary, retry, batch).

**Ikkita qoida, ikkalasi ham jimgina sinishga qarshi:**

1. **`catch { return null; }` TAQIQLANGAN.** Bu qatlamda "bo'sh natija" degan
   tushuncha YO'Q: tarjima ya bo'ldi, ya `TranslationException` otildi.
   `isRetryable()` ni tekshiring — `true` → `release($e->retryAfter())`,
   `false` → `fail()`. `TranslatedArticle` qaytsa, so'ralgan **har bir** til
   to'liq kelgani kafolatlangan (aks holda `incompleteResponse()` otiladi).
2. **System prompt har so'rovda bayt-ma-bayt bir xil bo'lsin.** `glossary` va
   `style` promptga o'zgarishsiz tushadi; ularni maqolaga qarab o'zgartirsangiz
   prompt keshi o'qilmaydi. Maqolaga xos narsalar user xabariga boradi.
   Opus 4.8 da keshlanadigan minimal prefiks — **4096 token**; undan qisqa
   prompt **jimgina** keshlanmaydi (xato bermaydi, `cache_creation_input_tokens
   = 0`). `glossary` ataylab katta — u promptni shu chegaradan o'tkazadi.

**DTO → ustun nomlari mos kelmaydi:** `body` → `content`, `metaDescription` →
`meta_description`. Bazaga yozishda `toArray()` emas,
`TranslatedArticle::toTranslationAttributes()` ishlating.

**Xarajat:** har bir maqola barcha faol tillarga (hozir 5 ta til, manba
chiqarilganda 4 ta tarjima) o'girilganda Claude API'ga **haqiqiy pul** ketadi.
Dispatcher har 10 daqiqada ishlaydi, asosiy cheklovchi —
`TRANSLATION_DAILY_LIMIT` (kuniga 30). Sukut model Haiku — Opus ~50 barobar qimmat,
daromad qoplamaydi. OpenRouter: `docs/TRANSLATION.md`, 8-bo'lim. Modelni almashtirish narxni sezilarli
o'zgartiradi (va prompt keshini bekor qiladi). To'xtatish tugmasi:
`TRANSLATION_ENABLED=false`.

> **Sozlama HAR DOIM config fayliga qo'shilsin, `env()` bilan o'qilmasin.**
> `AppServiceProvider::register()` config fayllaridan tashqarida, va
> `php artisan config:cache` ishlatilgan production'da u yerdagi `env()` doim
> `null` qaytaradi. Anthropic kaliti shu sababli `config/services.php`
> (`services.anthropic.key`) ga ko'chirildi — ilgari u to'g'ridan-to'g'ri
> `env('ANTHROPIC_API_KEY')` dan o'qilardi va keshlangan config'da bo'sh ketib
> har bir tarjimani 401 bilan yiqitardi.

**Testlar tarmoqqa CHIQMAYDI — uch qavatda soxtalashtiriladi:**
- `tests/Feature/TranslateNewsImportJobTest.php` — `FakeTranslator implements
  Translator` job'ning `handle()` iga QO'LDA uzatiladi (job mantig'i: status
  o'tishlari, release/fail, DB yozish).
- `tests/Feature/TranslationPipelineTest.php` — tarjimon KONTEYNERGA
  bog'lanadi (`$this->app->instance(Translator::class, ...)`) va job
  `dispatchSync()` bilan ishga tushadi, ya'ni binding + buyruq + job + DB
  birgalikda tekshiriladi. Shu yerda **atomarlik** testi bor: bitta import ikki
  marta dispatch qilinsa, tarjima faqat BIR MARTA chaqirilishi shart (aks holda
  har maqola uchun ikki marta pul to'laymiz).
- `tests/Unit/Translation/ClaudeTranslatorTest.php` — SDK ning haqiqiy
  `Anthropic\Client` i ishlatiladi, lekin unga soxta **PSR-18 transport**
  (`ClientInterface`) beriladi. Sabab: `Client::$messages` `final` tipda
  e'lon qilingan, ya'ni uni Mockery bilan ham, meros bilan ham almashtirib
  bo'lmaydi — soxtalashtirish eng pastki, HTTP qatlamida qilinadi.

Claude API'ga haqiqiy so'rov yuboradigan test YOZMANG.

### Sport ma'lumot provider qatlami (`app/Services/SportsData/`)
Barcha tashqi sport ma'lumoti shu qatlamdan o'tadi. Controller, view va command'lar
tashqi API'ni **hech qachon to'g'ridan-to'g'ri chaqirmaydi** — ular faqat
`SportsDataManager` va DTO'lar bilan ishlaydi.

```
app/Services/SportsData/
├── Contracts/SportsDataProvider.php    // standings/fixtures/liveScores/matchDetail/supports
├── DTO/                                // FixtureData, StandingRow, TeamData, MatchDetailData
├── Exceptions/                         // ProviderException, RateLimitedException
├── Providers/                          // EspnProvider, WikipediaProvider, ComputedProvider
├── SportsDataManager.php               // Laravel Manager naqshi, driverni tanlaydi
└── Support/                            // PoliteClient, HtmlTableParser
```

Yagona sozlama nuqtasi — `config/sports_data.php` (driverlar, base_url, timeout,
retries, rate_limit, cache TTL, ESPN liga kodlari, ochko qoidalari, tiebreakers,
mavsum formati).

**Ishlatish — faqat manager orqali:**
```php
$manager = app(SportsDataManager::class);
$manager->standings($league, $season);   // Collection<StandingRow>
$manager->fixtures($league, $period);    // Collection<FixtureData>
$manager->liveScores($league);           // Collection<FixtureData>
$manager->matchDetail($match);           // ?MatchDetailData
```

**Driverlar** (`leagues.provider` ustuni yoki `SPORTS_DATA_DRIVER`):

| Driver | Holati | Vazifasi |
|---|---|---|
| `espn` | ✅ asosiy | Kalitsiz public JSON. 16 liga, jadval + fixture + live hisob + match tafsiloti. |
| `wikipedia` | ✅ | ESPN qoplamagan ligalar (O'zbekiston Superligasi). HTML parsing, CC-BY-SA — atribut talab qiladi. |
| `computed` | ✅ zaxira | Tashqi tarmoqqa UMUMAN chiqmaydi — jadvalni bazadagi tugagan matchlardan hisoblaydi. |
| `thesportsdb` | ⚠️ config'da bor, **klass hali yozilmagan** | Faqat logo/metadata uchun rejalashtirilgan. Bepul kalit kesilgan. |

Asosiy driver ishlamasa (`ProviderException`, driver topilmadi, `supports()` = false)
manager `withFallback()` orqali avtomatik `computed` ga o'tadi va `Log::error` yozadi —
jimgina o'tmaydi.

**Nega aynan driver naqshi:** ESPN endpointlari **hujjatlashtirilmagan** — bu ESPN'ning
o'z sayti ishlatadigan ichki API. SLA yo'q, istalgan kuni o'zgarishi mumkin. Avvalgi
pipeline TheSportsDB'ga qattiq bog'langan edi va bepul kalit o'lganda butun match
importi jimgina nolga tushdi. Endi manba almashtirish = bitta config qiymati.

**QAT'IY QOIDA — har bir parser uchun saqlangan JSON/HTML fixture testi.**
Scraper arxitekturasining yagona real xavfi — manbaning formatni jimgina
o'zgartirishi. Fixture testlari buning yagona himoyasi: format o'zgarsa test
qizaradi, production emas.
```
tests/Fixtures/espn/standings-eng1.json
tests/Fixtures/espn/standings-nba-grouped.json
tests/Fixtures/espn/scoreboard-eng1-20261226.json
tests/Fixtures/wikipedia/uzb-superliga-2026.html
```
Yangi provider yoki yangi endpoint qo'shsangiz — javobni fixture sifatida saqlang va
test yozing. Tarmoqqa chiqadigan test YOZMANG.

**Jonli sinovdan chiqqan ikkita detal (ikkalasi ham tasdiqlangan, ularni buzmang):**

1. `PoliteClient::USER_AGENT = 'SportTV.pro/1.0'` — **qavs ichida URL qo'shmang.**
   `'SportTV.pro/1.0 (+https://sporttv.pro)'` ko'rinishida ESPN **403** qaytaradi.
2. **ESPN sana ORALIG'INI qo'llab-quvvatlamaydi.** `?dates=YYYYMMDD-YYYYMMDD` 0 ta
   natija beradi. Shuning uchun `EspnProvider::fixtures()` CarbonPeriod bo'ylab
   kun-ma-kun aylanadi — ya'ni 7 kun = 7 ta so'rov. `fixtures.default_days` ni
   kattalashtirishdan oldin `providers.espn.rate_limit` ga qarang.

`PoliteClient` — har bir host uchun alohida rate limiter (`RateLimiter`), eksponensial
backoff bilan retry, javobni cache'lash, to'g'ri User-Agent.

### Turnir jadvallari
Normallashtirilgan ma'lumot modeli: `leagues`, `teams`, `standings` + `matches` dagi
yangi FK ustunlari.

- **`League`** — `provider` (espn/wikipedia/computed), `provider_code`
  (masalan `soccer/eng.1`), `current_season`, `has_standings`, `is_active`.
  Ligalar **DB'da**, config'da emas — admin paneldan deploysiz qo'shiladi.
  Seeder: `database/seeders/LeaguesSeeder.php` — 16 ta liga (15 ESPN +
  O'zbekiston Superligasi `wikipedia` driverida).
- **`Team`** — `Team::matchByName($name, $sportId)` nom bo'yicha moslashtiradi:
  1) aniq moslik (`name`/`short_name`), 2) `aliases` JSON, 3) normallashtirilgan
  taqqoslash ("FC"/"AFC" olib tashlanadi, "&" ↔ "and", probellar). "Arsenal" va
  "Arsenal FC" bitta jamoa bo'lishi shunga tayanadi.
  `external_id`: futbolda `espn:359`, boshqa sportda `espn:nba:15` — ESPN raqami
  NBA/NFL/NHL/MLB da takrorlanadi, liga nomisiz jamoalar qo'shilib ketadi.
  Logo: manba bermasa `config/team_logos.php`, turnirniki `config/league_logos.php`.
- **`Standing`** — `scopeForSeason()`, `scopeOrdered()`, `form_array`, `zone`
  accessorlari.
- **`SportMatch`** — jamoa va liga faqat FK (`home_team_id`, `away_team_id`,
  `league_id`), hisob faqat `home_score` / `away_score`. `home_team`, `away_team`,
  `league`, `score` matn ustunlari **yo'q** (5.7 da o'chirilgan). Ko'rsatishda
  `displayHomeTeam()` / `displayAwayTeam()` / `displayLeague()` / `score_display`
  ishlating va `homeTeam`, `awayTeam`, `league` ni **eager-load qiling** — ro'yxatda
  unutilsa dev'da exception. FK `null` = raqib hali noma'lum, "TBD" chiqadi.
  `POST/PUT /api/v1/matches` esa hamon matn qabul qiladi va qaytaradi
  (`home_team: "Arsenal"`, `score: "2-1"`): kirishda `MatchInputResolver`,
  javobda `Api\MatchController::present()` o'giradi.

**Import qulfi — `matches.locked_fields`.** Admin formasida haqiqatan o'zgargan
maydon guruhi (`SportMatch::IMPORT_LOCK_GROUPS`: `home_team`, `away_team`, `league`,
`score`, `status`, `kickoff`, `venue`, `sport`) importdan himoyalanadi; admin uni
tahrir formasida yechadi. `matches` ga avtomatik yozadigan **har bir** yangi buyruq
yoki API ustunni yozishdan oldin `$match->isImportLocked($column)` ni tekshirsin
(guruh nomini ham taniydi — API `score`, `home_team`, `league` kalitlarini yuboradi),
importga yangi ustun qo'shilsa u guruhga ham kiritilsin. Qulf faqat `external_id` li
o'yinlarga qo'yiladi. SQL da `whereJsonDoesntContain` bilan filtrlamang — `NULL`
(qulf yo'q) qatorlar Postgres'da jimgina tushib qoladi.

**`standings.group` ustuni `nullable` EMAS — `->default('')`.** Buning sababi
Postgres'da `NULL != NULL`: agar `group` nullable bo'lsa,
`unique(['league_id','season','group','team_id'])` indeksi guruhsiz ligalar uchun
umuman ishlamaydi va har sinxronda dublikat qator qo'shiladi. `group` o'zi UCL
(36 qator), NBA/NFL/NHL/MLB konferensiyalari va guruh bosqichlari uchun kerak.

**Ikkita buyruq, ikki xil vazifa:**
- `standings:sync` — tashqi manbadan tortadi, `upsert()` bilan yozadi.
  **Manbadan olingan jadvalni `computed` zaxira ALMASHTIRMAYDI:** manba yiqilsa
  oxirgi to'g'ri jadval qoladi, zaxira faqat jadval umuman yo'q bo'lsa ishlaydi.
  Buning uchun `standings.source` haqiqiy driver nomini saqlashi shart —
  `SportsDataManager::standingsWithSource()` ishlating.
- `standings:compute` — `ComputedProvider` orqali o'z `matches` jadvalidan hisoblaydi.
  **`form` ustunini faqat shu to'ldiradi** — ESPN `form` maydonini bermaydi.

Komponent: `<x-standings-table :groups :league :compact />`. `$groups` —
`Collection<string $groupName, Collection<Standing>>`, `team` relation'i **eager-load
qilingan bo'lishi shart**. `compact=true` faqat `#`, Jamoa, O, Ochko ustunlarini
chiqaradi (mini-jadval uchun).

**Mavsumni admin almashtiradi** — `/admin/leagues` (`leagues.current_season`).
ESPN boshqa mavsum bersa `SeasonMismatchException` otiladi: hech narsa yozilmaydi,
admin kuniga bir marta ogohlantiriladi. Yil `children[].standings.season` dan
olinadi, ildizdagi `season.year` dan EMAS (MLB'da ular farq qiladi). Wikipedia
ligasi yangi mavsumni bildirmaydi, u uchun admin ro'yxatida faqat yil bo'yicha
eslatma bor. `LeaguesSeeder` mavjud liganing mavsumi va holatini qaytarib yozmaydi.

Marshrutlar: `standings.index`, `standings.show`, `sitemap.standings`.

### Ad system (`app/Services/AdService.php`)
Reklama slot kaliti + tashrifchi mamlakat kodi bo'yicha 3 bosqichli ustuvorlik bilan
aniqlanadi:
1. **Mamlakatga xos** — mos country code'li `AdNetwork`
2. **Global** — country code'siz va `is_fallback = false` bo'lgan `AdNetwork`
3. **Zaxira** — `is_fallback = true` bo'lgan `AdNetwork`

Tanlash qoidasi FAQAT `AdService::pick()` da: sayt ham, `/admin/ads` dagi "qaysi
davlatda nima chiqadi" jadvali ham shuni ishlatadi. Davlat kodlari
`App\Support\CountryCodes` orqali o'qiladi — noma'lum kod forma xatosi bo'ladi, jimgina
tashlanmaydi (aks holda bir davlat reklamasi hamma davlatga ochilardi).

GeoIP: CF-IPCountry header (har so'rovda, keshsiz) → MaxMind (paketi o'rnatilmagan) →
ip-api.com (24 soat kesh, xato bo'lsa 5 daqiqa). Aniqlanmasa `null`: faqat global va
zaxira chiqadi, `ads.default_country` esa FAQAT lokal IP uchun. ip-api.com tijoriy saytga
ruxsat bermaydi va daqiqasiga 45 so'rov — production Cloudflare ortida bo'lsin.
Slot HTML'i slot+mamlakat bo'yicha 5 daqiqa
cache'lanadi. Reklama sozlamasini o'zgartirgandan keyin `AdService::clearCache()`.

### HLS stream proxy (`app/Http/Controllers/StreamProxyController.php`)
Tashqi m3u8 manifestlarini server orqali proksilaydi — oqimlar cross-origin ishlashi
uchun. Manifestdagi barcha segment URL lari `/stream-proxy/{id}/segment?url=...`
orqali o'tishga qayta yoziladi. SSRF himoyasi: segment so'rovlarida xususiy IP lar va
domen mos kelmasligi bloklanadi, `allow_redirects => false`. Chegara: 120 so'rov/daqiqa.

**To'g'ridan-to'g'ri oqim — `streams.is_direct`.** Yoqilsa brauzer videoni CDN dan
o'zi oladi, proksi faqat zaxira (`Stream::toPlayer()`). Proksida har bir segment PHP
ishchisini band qiladi va bir necha tomoshabinda hammaniki qotadi, shuning uchun CORS
bergan ochiq oqimlarda yoqing. Sukutda o'chiq: Referer talab qiladigan yoki manzili
yashirin turishi kerak bo'lgan oqimda yoqmang. Bepul rasmiy kanallar ro'yxati —
`FreeSportsChannelsSeeder`; pullik kanal nusxasini qo'shmang.

### Stream salomatligini tekshirish
`stream:health-check` har bir faol oqimning m3u8 URL ini oladi va manifestni
tekshiradi. Oqim oflayn (`health_status = 0`) deb belgilanadi **faqat 3 ta ketma-ket
muvaffaqiyatsizlikdan keyin** (`fail_count >= 3`). Salomatlik ma'lumoti `streams`
jadvalida: `health_status`, `fail_count`, `latency_ms`, `response_code`,
`last_checked_at`.

### Cache invalidatsiyasi
`SitemapCacheObserver` (`AppServiceProvider` da ro'yxatdan o'tgan) `News`,
`SportMatch`, `Channel`, `SportsCategory`, **`League`** va **`Standing`** yozuvlari
yaratilganda/yangilanganda/o'chirilganda tegishli cache kalitlarini tozalaydi.
Bosh sahifa ma'lumoti locale bo'yicha cache'lanadi (2–300 soniya), sitemap XML
alohida.

> ⚠️ `Standing` qatorlari ko'pincha `upsert()` bilan yoziladi — **upsert observer'ni
> ishga tushirmaydi.** Shuning uchun `standings:sync` va `standings:compute` cache'ni
> o'zi tozalaydi. Mass `update()` dan ham shu sababdan qoching.

**Yangi cache kaliti qo'shsangiz — uni KIM tozalashini ham yozing.** Jonli sinovda
topilgan xato: `home.standings` (bosh sahifadagi mini-jadval) `HomeController` da
yozilardi, lekin na observer'da, na buyruqlarda tozalanmasdi. Natijada bo'sh bazaga
birinchi `standings:sync` dan keyin vidjet **5 daqiqa umuman chiqmasdi** — kesh
undan oldingi "liga topilmadi" javobini ushlab turardi, ya'ni deploydan keyin
"jadval ishlamayapti" degan taassurot paydo bo'lardi.

Kalit endi `HomeController::CACHE_KEY_STANDINGS` konstantasi (literal emas) va uni
**uch joy** tozalaydi: `SitemapCacheObserver` (`League` va `Standing` tarmoqlari),
`standings:sync`, `standings:compute`. Qamrov —
`tests/Feature/HomeStandingsWidgetTest.php` dagi invalidation bo'limi.

### Admin panel
`/admin` manzilida. Autentifikatsiya — standart `auth` guard + `EnsureUserIsAdmin`
middleware (`users.is_admin` ni tekshiradi). `roles`/`permissions` tizimi mavjud
(`app/Models/Role.php`, `app/Models/Permission.php`), lekin admin kirishining asosiy
darvozasi — `is_admin` boolean ustuni.

### SEO
`SeoService` `meta()` massivlarini (title, description, OG teglar) va
`hreflangsForRoute()` / `hreflangsForNews()` massivlarini hosil qiladi. Har bir
ommaviy controller view'ga `$seo` va `$hreflangs` uzatadi. `x-app` layout ularni
render qiladi. Sitemaplar tur bo'yicha bo'lingan: `sitemap-pages.xml`,
`sitemap-channels.xml`, `sitemap-matches.xml`, `sitemap-news.xml`,
`sitemap-standings.xml`.

Batafsil: `docs/SPORTTV_PRO_AUDIT.md`, 10-bo'lim. To'rtta qoida:
- `page`/`date` kabi sahifani ajratadigan parametr `meta(query: …)` ga, bo'sh sahifa
  `meta(noindex: …)` ga beriladi.
- JSON-LD'da faqat bazada bor narsa; Blade'da `'@@context'` yozing (`@context` — Laravel buyrug'i).
- Jamoa va liga JSON-LD'da faqat `SeoService::team()` / `league()` orqali: `@id` hamma sahifada bir xil bo'lsin.
- Jamoa logosi `<x-logo :src :size>` orqali: ESPN rasmi 500px, jadvalda esa 20px kerak.

### Frontend stack
Vite + Tailwind CSS v4 + Alpine.js. React/Vue YO'Q. Blade komponentlari
`resources/views/components/` da: header, footer, ad, player, channel-card,
news-card, language-switcher, **standings-table**, breadcrumbs, logo, analytics. Layoutlar:
`layouts/app.blade.php` (ommaviy), `layouts/admin.blade.php` (admin).

### Lazy loading siyosati
`Model::preventLazyLoading()` doim yoqilgan. Dev'da exception otadi, production'da
ogohlantirish log qiladi. Relation'larni doim ochiq eager-load qiling.

Himoya faqat so'rov **2+ qator** qaytarganda ishlaydi, bitta qatorda relation jim
yuklanadi. Shuning uchun sahifa testida har bir ro'yxatga **kamida ikki yozuv**
qo'ying — batafsil: `docs/ARCHITECTURE.md`, 7-bo'lim.
