# Arxitektura

> Yo'llar (`app/`, `config/`, `.env` …) va `php artisan` / `composer` / `npm` buyruqlari
> **`backend/`** ga nisbatan. `docker/`, `docs/`, `docker-compose.yml` — repo ildizida.

Bu hujjat **nega aynan shunday qilinganini** tushuntiradi. Kod nima qilishini
kodning o'zidan o'qish mumkin; bu yerda esa muqobillar nega rad etilgani yozilgan.

---

## 1. Ma'lumot modeli

### Normallashtirish

```
sports_categories ──┬── leagues ──┬── standings ──── teams
                    │             │
                    └── matches ──┴── match_details
```

`matches` da jamoa va liga faqat FK (`home_team_id`, `away_team_id`,
`league_id`), hisob esa ikkita son (`home_score`, `away_score`). Eski matn
ustunlari (`home_team`, `away_team`, `league`, `score`) o'chirilgan (ROADMAP 5.7).

Ko'rsatish uchun helperlar ishlatiladi; relation'lar eager-load qilingan
bo'lishi shart:

```php
$match->displayHomeTeam()   // homeTeam relation'idan; FK null bo'lsa "TBD"
$match->displayAwayTeam()
$match->displayLeague()
$match->score_display       // home_score/away_score dan "2-1"
```

> **API kalitlari o'zgarmagan:** `/api/v1/matches` hamon matn qabul qiladi va
> qaytaradi (5.7 dagi xulq farqlari — `docs/n8n-integration.md`). Kirishda `MatchInputResolver`, javobda
> `Api\MatchController::present()` o'giradi. Tanilmagan jamoa, liga yoki hisob
> matni — 422.

### Nomlarni moslashtirish

`teams` va `leagues` jadvallarida **`aliases`** JSON ustuni bor. Tashqi
manbalar bir xil jamoani turlicha ataydi:

```
"Arsenal"  ·  "Arsenal FC"  ·  "Arsenal F.C."
"Premier League"  ·  "English Premier League"
```

`Team::matchByName($name, $sportId)` uch bosqichda izlaydi:
1. aniq moslik (`name` yoki `short_name`)
2. `aliases` JSON ichidan
3. normallashtirilgan taqqoslash ("FC"/"AFC" olib tashlanadi, `&` ↔ `and`)

**Nega kerak:** `leagues.aliases` ustuni dastlab yo'q edi va bu 6 ta matchni
ligasiz qoldirgan — eski yozuvlarda `"English Premier League"` deb yozilgani
yangi `"Premier League"` ga mos kelmasdi. Natijada matn ustunini o'chirib
bo'lmasdi, chunki ma'lumot yo'qolardi.

### `standings.group` — `nullable` EMAS

`->default('')` qilib qo'yilgan. Sabab Postgres'da **`NULL != NULL`**: agar
`group` nullable bo'lsa, `unique(['league_id','season','group','team_id'])`
indeksi guruhsiz ligalar uchun **umuman ishlamaydi** va har sinxronda dublikat
qator qo'shiladi.

`group` ustunining o'zi UCL (36 qator), NBA/NFL/NHL/MLB konferensiyalari va
guruh bosqichlari uchun kerak.

---

## 2. Provider qatlami

```
app/Services/SportsData/
├── Contracts/SportsDataProvider.php    # standings/fixtures/liveScores/matchDetail/supports
├── DTO/                                # FixtureData, StandingRow, TeamData, MatchDetailData
├── Exceptions/                         # ProviderException, RateLimitedException
├── Providers/                          # EspnProvider, WikipediaProvider, ComputedProvider
├── SportsDataManager.php               # Manager naqshi — driverni tanlaydi
├── MatchInputResolver.php              # tashqi nomlar → FK
└── Support/                            # PoliteClient, HtmlTableParser
```

### Zaxiraga o'tish — lekin HAMMA xatoda emas

Asosiy driver `ProviderException` otsa, manager avtomatik `computed` ga o'tadi va
`Log::error` yozadi.

**Muhim istisno:** `RateLimitedException` zaxiraga O'TMAYDI, u yuqoriga otiladi.

Sabab jonli sinovda topilgan. `matches:fetch` 16 ta liganing hammasi uchun
`✔ 0 ta o'yin` qaytarardi, ESPN'da esa o'sha kuni 15 ta NBA o'yini bor edi:

```
matches:fetch → 16 liga × 7 kun = 112 so'rov, ichki chegara 30/daqiqa
PoliteClient  → chegara tugadi → RateLimitedException
Manager       → ProviderException ushladi → computed ga tushdi
Computed      → BAZADAGI matches dan o'qiydi, ya'ni biz to'ldirmoqchi
                bo'lgan jadvaldan → bo'sh Collection
Command       → "✔ NBA: 0 ta o'yin", 0 xato, exit SUCCESS
```

Ya'ni **nosozlik muvaffaqiyat belgisi bilan ko'rsatilardi** va bu har bir to'liq
yurishda takrorlanardi. Endi:

- `PoliteClient` o'z chegarasi uchun **kutadi** (bu chegara bizniki, "ruxsat
  yo'q" emas — "navbat kelmadi"). Kutishlar soni cheklangan, aks holda oyna
  ochilmasa sikl abadiy aylanardi.
- Manager chegara xatosida zaxiraga tushmaydi.

Qamrov: `tests/Feature/RateLimitNoSilentFallbackTest.php`

### ESPN haqidagi jonli faktlar

Bular tasdiqlangan — buzmang:

| Fakt | Oqibat |
|---|---|
| `User-Agent` da qavs ichidagi URL → **403** | `PoliteClient::USER_AGENT = 'SportTV.pro/1.0'` — qavssiz |
| ESPN sana **oralig'ini** qo'llamaydi (`?dates=A-B` → 0 natija) | `fixtures()` kun-ma-kun aylanadi: 7 kun = 7 so'rov |
| `form` maydonini **bermaydi** | `form` ustunini faqat `standings:compute` to'ldiradi |
| `keyEvents` faqat **o'ynalgan** o'yinlarda | Kelgusi o'yinda voqealar bloki chiqmasligi normal |
| O'zbekiston Superligasi **yo'q** | U uchun `wikipedia` driveri |

### Fixture testlari majburiy

```
tests/Fixtures/espn/standings-eng1.json
tests/Fixtures/espn/standings-nba-grouped.json
tests/Fixtures/espn/scoreboard-eng1-20261226.json
tests/Fixtures/wikipedia/uzb-superliga-2026.html
```

Scraper arxitekturasining yagona real xavfi — manbaning formatni **jimgina**
o'zgartirishi. Format o'zgarsa test qizaradi, production emas.

---

## 3. Keshlash

### Qoida: yangi kalit qo'shsangiz, uni KIM tozalashini ham yozing

`SitemapCacheObserver` model hodisalarida tozalaydi, lekin **`upsert()` model
hodisasini otmaydi**. `Standing` qatorlari esa ko'pincha upsert bilan yoziladi —
shuning uchun `standings:sync` va `standings:compute` keshni o'zi tozalaydi.

Jonli sinovda topilgan xato: `home.standings` kaliti `HomeController` da
yozilardi, lekin na observer'da, na buyruqlarda tozalanmasdi. Bo'sh bazaga
birinchi `standings:sync` dan keyin vidjet **5 daqiqa umuman chiqmasdi** — kesh
undan oldingi "liga topilmadi" javobini ushlab turardi.

Kalit endi `HomeController::CACHE_KEY_STANDINGS` konstantasi (literal emas) va
uni **uch joy** tozalaydi.

### Jonli skorbord — kesh O'QISH yo'lida

`LiveScoreboard` payload'i 30 soniya keshlanadi. ROADMAP'da "hisoblarni Redis'ga
(DB'ga emas)" deb yozilgan edi, lekin ataylab boshqacha qilindi:

- **Yozish allaqachon arzon** — `matches:fetch --scores` 5 daqiqada bir marta
  yuradi va faqat `isDirty()` qatorlarni saqlaydi. Redis orqali o'tkazish faqat
  yangi nosozlik yo'li qo'shardi: Redis yiqilsa hisoblar **yo'qolardi**.
- **Yuk esa o'qishda** — har tomoshabin har 30 soniyada so'raydi. 500 tomoshabin
  = daqiqasiga 1000 so'rov.

`Cache::` fasadi ishlatiladi, `Redis::` emas — mahalliy muhitda file,
production'da Redis.

### Polling, SSE emas

SSE har tomoshabin uchun **ochiq ulanish** talab qiladi, php-fpm'da esa har
ulanish bitta worker'ni band qiladi — 500 tomoshabin = 500 worker, sayt o'ladi.
SSE uchun Redis pub/sub va Swoole/Octane kerak.

JS tomonda uchta arzonlashtiruvchi qoida:
1. `document.hidden` — boshqa tabda so'rov yuborilmaydi
2. ketma-ket xatolarda interval `2^n` barobar uzayadi (maks 5 daqiqa)
3. jonli o'yin yo'q bo'lsa interval 2 barobar uzayadi

Xato bo'lganda **eski ma'lumot saqlanadi** — eskirgan hisob bo'sh ekrandan afzal.

---

## 4. Xavfsizlik

### Maqola matni — HTMLPurifier, `strip_tags` emas

`news_translations.content` shablonda **xom** chiqadi (`{!! !!}`). Unga uch
yo'ldan ma'lumot kiradi: admin paneli, Claude tarjimasi, tashqi n8n API.

Ilgari faqat birinchi yo'l `strip_tags($html, $allowed)` bilan tozalanardi — u esa
**teglarni filtrlaydi, atributlarni emas**. `<a>` oq ro'yxatda bo'lgani uchun
quyidagilar bemalol o'tardi:

```html
<a onclick="steal()">        <a href="javascript:alert(1)">
<img src=x onerror="...">    <p style="position:fixed;...">
```

Claude'ga matn tashqi RSS manbalaridan keladi — ya'ni prompt injection orqali
ularni joylashtirish yo'li ochiq edi.

Tozalash **modelda** (`NewsTranslation::setContentAttribute`), controller'da
emas: shunda uchala yo'l ham, kelajakda qo'shiladigani ham avtomatik qoplanadi.

Profil: `config/purifier.php` → `settings.news`. Inline `style` umuman yo'q,
URI sxemalari faqat `http`/`https`/`mailto`.

Qamrov: `tests/Feature/NewsContentSanitizationTest.php` — 15 ta haqiqiy XSS
yuklamasi.

### CSP hozircha kuchsiz — va buning sababi bor

`script-src` da `https:` qolyapti, ya'ni istalgan HTTPS hostdan skript
yuklanishi mumkin. Sabab: `AdNetwork` yozuvlari admin paneldan qo'shiladi va
ixtiyoriy tashqi skript olib keladi — hostlarni oldindan sanab bo'lmaydi.

`data:` va `blob:` esa **olib tashlandi** — sayt ulardan skript yuklamaydi,
`script-src data:` esa XSS ni chetlab o'tishning ma'lum yo'li.

Kuzatuv rejimida `https:` olib tashlanadi va buzilishlar `csp_violations` ga tushadi
(`php artisan csp:report`); majburiy rejimda buni `CSP_STRICT=true` yoqadi.

Haqiqiy himoya uchun reklama hostlarini `CSP_EXTRA_SCRIPT_SRC` ga sanab chiqish
va bitta qolgan inline blokni faylga chiqarish kifoya — keyin `https:` va
`'unsafe-inline'` ni olib tashlash mumkin. Qadamlar `config/security.php`
izohida.

### SSRF — stream proxy

`StreamProxyController` tashqi m3u8 manifestlarini proksilaydi. Himoya: segment
so'rovlarida xususiy IP lar va domen mos kelmasligi bloklanadi,
`allow_redirects => false`, chegara 120 so'rov/daqiqa.

---

## 5. Navbat va cron

### Har manba alohida job

`news:parse` ilgari 63 ta manbani **ketma-ket** aylanib chiqardi: har manba
uchun RSS so'rovi + 5 tagacha maqolaning to'liq HTML'i. Eng yomon holatda
~106 daqiqa, cron oynasi esa 30 daqiqa — ya'ni `withoutOverlapping()` keyingi
yurishlarni **jimgina o'tkazib yuborardi**. Nosozlik yozilmasdi, shunchaki
yangilik kelmay qolardi.

Endi har manba — alohida `ParseFeedJob`, qulf manba nomi bo'yicha. Sekin manba
boshqalarini to'smaydi va bittasining yiqilishi qolgan 62 tasini to'xtatmaydi.

O'qish mantig'i `FeedParser` xizmatida — uni job ham, `--sync` rejimi ham
ishlatadi, ya'ni ikki yo'l vaqt o'tib ajralib ketmaydi.

### Manba salomatligi bazada

`news:check-sources` ilgari natijani **hech qayerga yozmasdi** va umuman
schedule qilinmagan edi. Endi natija `news_sources` jadvaliga tushadi va admin
panelda ko'rinadi.

`fail_count` — `streams` bilan bir xil naqsh: bir martalik nosozlik manbani
o'chirmaydi (RSS hostlari vaqtincha yiqilib turishi odatiy hol), faqat 3 marta
ketma-ket.

**`last_item_at` — jim nosozlik detektori.** Lenta HTTP 200 qaytarib, lekin
oylab yangi maqola bermasligi mumkin. Birinchi yurishdayoq uchta shunday lenta
topildi: ikkitasida oxirgi maqola **12 yil** oldin.

---

## 6. Reklama

`AdService` slot kaliti + mamlakat kodi bo'yicha 3 bosqichli ustuvorlik:

1. **Mamlakatga xos** — mos country code'li `AdNetwork`
2. **Global** — country code'siz, `is_fallback = false`
3. **Zaxira** — `is_fallback = true`

GeoIP tartibi: CF-IPCountry header → MaxMind lokal DB → ip-api.com.
CDN sarlavhasi har so'rovda o'qiladi, faqat ip-api.com javobi IP uchun 24 soat (xato bo'lsa
5 daqiqa) keshlanadi. Davlat aniqlanmasa faqat global va zaxira reklama chiqadi. Slot HTML'i slot+mamlakat bo'yicha 5 daqiqa keshlanadi.
Bo'sh natija ham keshlanadi; muddat eng yaqin `starts_at`/`ends_at` dan oshmaydi.
O'zgartirgandan keyin `AdService::clearCache()` — u barcha mamlakatlarni birdaniga
eskirtiradi (versiya kesh qiymati ichida).

---

## 7. Test strategiyasi

**676 test.** Uch qoida:

1. **Tarmoqqa chiqadigan test yo'q.** Provider testlari saqlangan fixture'lardan
   o'qiydi, HTTP testlari `Http::fake()` + `preventStrayRequests()`.
2. **Claude API'ga haqiqiy so'rov yuboradigan test yozmang.** Tarjima uch
   qavatda soxtalashtiriladi — eng pastkisi PSR-18 transport, chunki SDK'ning
   `Client::$messages` maydoni `final` tipda e'lon qilingan.
3. **Mutatsiya bilan tekshiring.** Yashil test hech narsani qo'riqlamasligi
   mumkin. Himoyani olib tashlab, testning qulashini ko'ring.

Uchinchi qoida bo'sh gap emas. `MatchLegacyColumnsUnusedTest` birinchi
yozilganda `HomeController` dan eager-load'ni olib tashlasam **birorta test
qulamadi** — jonli match bosh sahifada ikki manbadan chiqardi va test "Arsenal"
ni baribir topardi. Ko'r nuqta faqat mutatsiya orqali ko'rindi.

### `preventLazyLoading()` nimani qamraydi va qayerda jim qoladi

Himoya **faqat so'rov 2 va undan ko'p qator qaytarganda** yoqiladi
(`Eloquent\Builder::hydrate()` dagi `count($items) > 1`): bitta modelda N+1
bo'lmaydi, shuning uchun Laravel uni xato hisoblamaydi.

| Holat | Yuklanmagan relation o'qilsa |
|---|---|
| Ro'yxat, 2+ qator | dev/testda exception, production'da log va yuklanadi |
| So'rov **bitta** qator qaytardi (`find()`, `first()`, `fresh()`, bir qatorli `get()`) | **jim yuklanadi** — qo'shimcha so'rov, xato ham, log ham yo'q |
| Shu so'rovda yaratilgan model (`create()`, `factory()->create()`) | **jim yuklanadi** |

**Qoida: ro'yxat chiqaradigan sahifa testida HAR BIR ro'yxatda kamida ikki
yozuv bo'lsin.** "Ro'yxat" — sahifa emas, alohida so'rov: jonli va kelgusi
o'yinlar bitta sahifada bo'lsa ham ikkalasiga ikkitadan kerak. Bittadan bo'lsa,
eager-load butunlay olib tashlanganda ham test yashil qoladi. 5.7 da aynan shu
topildi: o'yinlar, kategoriya, kanal, jamoa, admin va API ro'yxatlaridagi
eager-load'ni birorta test qo'riqlamas edi.

Ikkinchi yozuv sahifa o'qiydigan relation'ni ham ishlatsin. Masalan, jamoa
sahifasi faqat **raqibni** o'qiydi, shuning uchun `homeTeam` faqat mehmondagi
o'yin bilan tekshiriladi. Yozib bo'lgach eager-load'ni olib tashlab, testning
qulashini ko'ring (3-qoida).

### Regressiya qo'riqchilari

Ba'zi testlar kodni emas, **naqshni** qo'riqlaydi:

| Test | Nimani to'sadi |
|---|---|
| `LocalTimeComponentTest::test_shablonlarda_xom_format_qolmagan` | Yangi sahifada belgisiz UTC paydo bo'lishini |
| `MatchLegacyColumnsUnusedTest::test_ommaviy_shablonlarda_xom_ustun_qolmagan` | O'chirilgan matn ustuniga murojaatni |
| `TranslationKeyIntegrityTest` | Tarjima kaliti biror tilda yetishmay qolishini |

Bularni "yumshatmang" — ular aynan unutilishi oson narsalarni ushlaydi.
