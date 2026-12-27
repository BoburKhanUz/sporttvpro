# SPORTTV.PRO

Jonli sport translyatsiyalari va ko'p tilli sport yangiliklari platformasi.

Sayt beshta tilda ishlaydi (`en`, `uz`, `ru`, `es`, `ar`), 18 ta liganing turnir
jadvallarini yuritadi, o'yin natijalarini jonli ko'rsatadi va RSS manbalardan
kelgan yangiliklarni Claude API orqali avtomatik tarjima qiladi.

```
Laravel 12  ·  PHP 8.2+  ·  PostgreSQL 16  ·  Redis  ·  Vite + Tailwind v4 + Alpine.js
```

---

## Tez boshlash

```bash
cd backend
composer run setup     # .env, kalit, migratsiya, seed, npm install, build
composer run dev       # server + queue + loglar + Vite — hammasi bitta buyruqda
```

Testlar:

```bash
composer run test                          # to'liq to'plam
php artisan test --filter=EspnProviderTest # bitta test
./vendor/bin/pint                          # kod formatlash
```

> Baza **PostgreSQL 16** (`docker-compose.yml` da xizmat bor).
> `config/database.php` dagi `sqlite` sukut qiymati — Laravel'ning o'zidan
> qolgan, unga tayanmang. Testlar esa SQLite `:memory:` da ishlaydi.

---

## Nima qanday ishlaydi

### Sport ma'lumoti — driver qatlami

Barcha tashqi sport ma'lumoti `app/Services/SportsData/` dan o'tadi. Controller,
view va buyruqlar tashqi API'ni **hech qachon to'g'ridan-to'g'ri chaqirmaydi**:

```php
$manager = app(SportsDataManager::class);
$manager->standings($league, $season);   // Collection<StandingRow>
$manager->fixtures($league, $period);    // Collection<FixtureData>
$manager->liveScores($league);           // Collection<FixtureData>
$manager->matchDetail($match);           // ?MatchDetailData
```

| Driver | Vazifasi |
|---|---|
| `espn` | Asosiy. Kalitsiz public JSON — 16 liga, jadval + fixture + jonli hisob + tafsilot |
| `wikipedia` | ESPN qoplamagan ligalar (O'zbekiston Superligasi). HTML parsing, CC-BY-SA |
| `computed` | Zaxira. Tarmoqqa UMUMAN chiqmaydi — jadvalni o'z `matches` jadvalidan hisoblaydi |

**Nega driver naqshi:** ESPN endpointlari hujjatlashtirilmagan — bu ESPN'ning o'z
sayti ishlatadigan ichki API. SLA yo'q, istalgan kuni o'zgarishi mumkin. Avvalgi
pipeline TheSportsDB'ga qattiq bog'langan edi va bepul kalit o'lganda butun match
importi **jimgina nolga tushdi**. Endi manba almashtirish = bitta config qiymati.

Batafsil: **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)**

### Yangilik tarjimasi

```
news:parse → news_imports(pending) → news:translate → TranslateNewsImportJob
  → Claude API (1 so'rov = BARCHA tillar) → News + NewsTranslation × N til
```

Har bir manba alohida `ParseFeedJob` — 63 ta lenta parallel o'qiladi.
To'xtatish tugmasi: `TRANSLATION_ENABLED=false`.

Batafsil: **[docs/TRANSLATION.md](docs/TRANSLATION.md)**

### Ko'p tillilik

Barcha ommaviy sahifalar `/{locale}/...` ostida. Ildiz `/` locale'ni Cloudflare
`CF-IPCountry`, keyin `Accept-Language` orqali aniqlab redirect qiladi. Yoqilgan
tillar **bazada** (`languages` jadvali), kodda qattiq yozilmagan.

**Vaqt mintaqasi tildan MUSTAQIL.** O'yin vaqtlari UTC'da saqlanadi va
`<x-local-time>` komponenti orqali tashrifchining **o'z** mintaqasida
ko'rsatiladi — mintaqa brauzerdan (`Intl`) olinadi, locale'dan emas. Sabab: rus
tilida o'qiydigan toshkentlik `ru` locale'da, lekin UTC+5 da.

---

## Artisan buyruqlari

### Turnir jadvallari
```bash
php artisan standings:sync                 # tashqi manbadan tortadi
php artisan standings:sync --priority      # faqat bugun o'yini bor ligalar
php artisan standings:compute              # o'z matches jadvalidan hisoblaydi
```
`form` ustunini (`WWDLW`) **faqat `standings:compute`** to'ldiradi — ESPN uni bermaydi.

### Matchlar
```bash
php artisan matches:fetch                  # fixture import
php artisan matches:fetch --scores         # faqat jonli hisob
php artisan matches:fetch --past=14        # o'tgan kunlarni ham (form uchun)
php artisan matches:sync-details           # sostav, forma, H2H, voqealar
php artisan matches:finish                 # vaqti o'tgan scheduled → finished
```

### Yangiliklar
```bash
php artisan news:parse                     # RSS → news_imports (navbatga)
php artisan news:parse --sync --dry-run    # sinov: yozmasdan ko'rsatadi
php artisan news:translate                 # pending importlarni navbatga
php artisan news:check-sources             # manba salomatligini bazaga yozadi
php artisan imports:reap                   # 'processing' da qotganlarni tiklaydi
```

### Oqimlar va analitika
```bash
php artisan stream:health-check            # HLS manifestlarini tekshiradi
php artisan analytics:aggregate
php artisan analytics:cleanup --days=30
```

---

## Loyiha tuzilishi

```
backend/                 # Laravel loyihasi — composer, artisan, npm shu yerda
docker/                  # Dockerfile, nginx, php; translator/ — lokal tarjimon
docs/                    # hujjatlar
docker-compose.yml       # saytning hamma xizmati, ildizdan ishga tushiriladi
```

`backend/` ichida:

```
app/
├── Services/
│   ├── SportsData/      # provider qatlami (ESPN, Wikipedia, computed)
│   ├── Translation/     # Claude tarjimoni
│   ├── News/            # FeedParser — RSS o'qish
│   ├── Live/            # LiveScoreboard — jonli hisob keshi
│   └── AdService.php    # reklama: mamlakat → global → zaxira
├── Jobs/                # ParseFeedJob, TranslateNewsImportJob
└── Console/Commands/

resources/views/
├── components/          # standings-table, local-time, live-scoreboard,
│                        # match-events, match-broadcasts, player …
└── pages/               # home, match, standings, team, news, channel …
```

```
docs/
├── ARCHITECTURE.md      # ma'lumot modeli, kesh, qaror sabablari
├── TRANSLATION.md       # tarjima zanjiri
├── DEPLOYMENT.md        # production
├── ROADMAP.md           # holat va reja
├── n8n-integration.md   # ESKIRGAN yo'l (orqaga moslik)
└── archive/             # tarixiy hisobotlar
```

---

## Ishlab chiqishda bilish kerak bo'lgan narsalar

**PostgreSQL MySQL emas.** FK ustuniga indeks **avtomatik yaratilmaydi** — har bir
`foreignId()` uchun qo'lda `index()` kerak. Va `NULL != NULL`: nullable ustun
unique indeks tarkibida bo'lsa indeks ishlamay qoladi (`standings.group` shuning
uchun `default('')`, nullable emas).

**Lazy loading taqiqlangan.** `Model::preventLazyLoading()` doim yoqilgan.
Relation'larni doim ochiq eager-load qiling.

> ⚠️ Himoyaning chegarasi bor: u faqat so'rov **2 va undan ko'p qator**
> qaytarganda ishlaydi. Bitta qator o'qilganda relation **jim** yuklanadi —
> xato bo'lmaydi, shunchaki qo'shimcha so'rov ketadi. Shuning uchun testda
> har bir ro'yxatga kamida **ikkita** yozuv kerak, aks holda test yashil
> turib, eager-load'ni umuman tekshirmaydi.
> Batafsil: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) §7.

**Har bir parser uchun saqlangan fixture testi SHART.** Scraper arxitekturasining
yagona real xavfi — manbaning formatni jimgina o'zgartirishi. Fixture testlari
buning yagona himoyasi. **Tarmoqqa chiqadigan test yozmang.**

**Yangi kesh kaliti qo'shsangiz — uni KIM tozalashini ham yozing.** `upsert()`
observer'ni ishga tushirmaydi, shuning uchun `standings:sync` va
`standings:compute` keshni o'zi tozalaydi.

To'liq ro'yxat: **[CLAUDE.md](CLAUDE.md)**

---

## CI

`.github/workflows/ci.yml` — har push va PR'da:

| Ish | Nima tekshiradi |
|---|---|
| `lint` | Pint + `php -l` (Pint parse xatosini ko'rmaydi) |
| `test` | to'liq to'plam, PHP 8.2 va 8.3 |
| `postgres` | migratsiya + **rollback** + seed, haqiqiy Postgres 16 da |
| `frontend` | `npm ci` + Vite build |
| `security` | `composer audit` |

`rollback` ataylab tekshiriladi: `down()` metodlarini hech kim sinamaydi va ular
odatda singan bo'ladi. Shu qadam qo'shilgan kunoq ikkita singan `down()` topildi.

---

## Litsenziya va atributlar

Wikipedia'dan olingan ma'lumot **CC-BY-SA** litsenziyasi ostida — tegishli
sahifalarda atribut ko'rsatilishi shart.
