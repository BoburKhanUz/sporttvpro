# Yangilik tarjimasi — Laravel queue ichida

> Yo'llar (`app/`, `config/`, `.env` …) va `php artisan` / `composer` / `npm` buyruqlari
> **`backend/`** ga nisbatan. `docker/`, `docs/`, `docker-compose.yml` — repo ildizida.

Bu hujjat `news_imports` jadvalidagi xom maqolani ko'p tilli `News` yozuviga
aylantiradigan qatlamni tasvirlaydi.

Tegishli fayllar:

| Fayl | Vazifasi |
|---|---|
| `config/translation.php` | Yagona sozlama nuqtasi: model, tokenlar, tillar, lug'at, uslub, retry |
| `app/Services/Translation/Contracts/Translator.php` | Interfeys — job API klientiga BOG'LANMAYDI |
| `app/Services/Translation/ClaudeTranslator.php` | Claude driveri (anthropic-ai/sdk) |
| `app/Services/Translation/DTO/TranslationRequest.php` | Kirish DTO (import qatori → normallashtirilgan so'rov) |
| `app/Services/Translation/DTO/TranslatedArticle.php` | Chiqish DTO (til → title/slug/body/meta_description) |
| `app/Services/Translation/Exceptions/TranslationException.php` | `isRetryable()` + `retryAfter()` — job shunga qarab `release()` yoki `fail()` qiladi |
| `app/Jobs/TranslateNewsImportJob.php` | Navbatdagi ish: tarjima + DB yozish |
| `app/Console/Commands/TranslateImportsCommand.php` | `news:translate` — dispatcher |
| `app/Console/Commands/ReapStuckImportsCommand.php` | `imports:reap` — qotgan importlarni tiklaydi |
| `routes/console.php` | Jadval + monitoring (`news_translate`, `imports_reap` heartbeat'lari) |

---

## 1. Arxitektura

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Laravel Scheduler (routes/console.php)                                   │
└──────────────────────────────────────────────────────────────────────────┘
        │ har 30 daqiqada                     │ har 10 daqiqada
        ▼                                     ▼
┌────────────────────┐              ┌──────────────────────────┐
│ php artisan        │              │ php artisan news:translate│
│ news:parse         │              │   (DISPATCHER — tez,      │
│                    │              │    tarmoqqa chiqmaydi)    │
│ RSS → sahifa fetch │              │                           │
│ → Readability      │              │ status=pending qatorlarni │
│ → news_imports     │              │ limit bo'yicha oladi,     │
│   status=pending   │─────────────▶│ har biriga job dispatch   │
└────────────────────┘              └───────────┬───────────────┘
                                                │
                                                ▼
                            ┌───────────────────────────────────────┐
                            │ queue (database dev / redis prod)     │
                            │ sporttv-queue konteyneri: queue:work  │
                            └───────────────┬───────────────────────┘
                                            ▼
                            ┌───────────────────────────────────────┐
                            │ TranslateNewsImportJob                │
                            │                                       │
                            │ 1. markProcessing()                   │
                            │ 2. TranslationRequest::fromImport()   │
                            │ 3. Translator::translate()  ──────────────▶ Claude API
                            │    (BITTA so'rov = BARCHA tillar)     │     (1 so'rov)
                            │ 4. DB transaction:                    │
                            │      News yaratish                    │
                            │      + NewsTranslation × N til         │
                            │ 5. status=completed, news_id          │
                            └───────────────────────────────────────┘
```

**Nega bitta so'rovda barcha tillar:** manba matni har so'rovda qaytadan
yuborilsa, 4 til uchun input tokenlar 4 barobar bo'ladi. Bitta so'rovda matn
bir marta ketadi va model hamma tilni birdan qaytaradi.

**Nega `news:translate` dispatcher, ishni o'zi bajarmaydi:** scheduler ichida
bir necha daqiqalik HTTP so'rov qilish `withoutOverlapping()` ni bloklab
qo'yadi va bitta sekin maqola butun jadvalni to'xtatadi. Dispatcher bir necha
millisekundda tugaydi; og'ir ish queue worker'da bajariladi va u yerda retry,
backoff, `failed_jobs` — hammasi tayyor.

### Ikki marta to'lamaslik — ikki qavatli himoya

Bitta maqola uchun ikki marta Claude so'rovi = ikki marta to'lov va ikkita
`News` yozuvi. Shunga qarshi:

1. **Dispatcher qulfi** — `news:translate` har bir import uchun 15 daqiqalik
   kesh qulfini qo'yadi (`TranslateImportsCommand::lockKey($id)`). Dispatcher
   har 10 daqiqada ishlagani uchun qulf davrdan uzunroq: hali queue'da
   turgan import qayta yuborilmaydi. Qulf tugaganda qator hamon `pending`
   bo'lsa — demak job unga **umuman yetib bormagan** (worker o'lgan) va
   qayta yuborish aynan to'g'ri xulq.
2. **Job'da atomar da'vo** — `TranslateNewsImportJob` statusni bitta shartli
   `UPDATE` bilan `pending → processing` qiladi va `affected rows === 0`
   bo'lsa jimgina chiqadi (qatorni boshqa worker olib bo'lgan). `find()` +
   `markProcessing()` ketma-ketligi poyga ochardi.

Shuning uchun **n8n va Laravel yo'lini bir vaqtda yoqmang** — bu ikki himoya
bir tizim ichida ishlaydi, n8n esa ularning ikkalasidan ham tashqarida.

### Job yozadigan narsalar

| Nima | Qayerdan |
|---|---|
| `News.news_category_id`, `sports_category_id` | import qatoridan ko'chiriladi |
| `News.published_at` | `source_published_at` (bo'lmasa — hozirgi vaqt) |
| `News.image_path` | faqat **nisbiy** yo'l; to'liq tashqi URL yozilmaydi |
| `News.status` | `config('translation.publish_status')`, sukut **`published`** |
| `NewsTranslation` × N | `TranslatedArticle::toTranslationAttributes($code, $languageId)` |
| `news_imports.news_id`, `status=completed` | yakunda, bitta tranzaksiya ichida |

> ⚠️ **DTO → ustun nomlari mos kelmaydi:** `body` → `content`,
> `metaDescription` → `meta_description`. Shuning uchun `toArray()` emas,
> aynan `toTranslationAttributes()` ishlatiladi.

> ⚠️ **Ikkita config kaliti kodda o'qiladi, lekin `config/translation.php` da
> YO'Q** — ya'ni hozir faqat kodga yozilgan sukut qiymatlar ishlaydi:
> * `translation.publish_status` → **`published`**. Demak tarjima qilingan
>   maqola **darhol saytda chiqadi**, moderatsiyasiz. Agar avval qo'lda
>   tekshirish kerak bo'lsa, bu kalitni config'ga qo'shib `draft` qiling.
> * `translation.store_remote_image_url` → `false`. Tashqi rasm URL'i
>   saqlanmaydi (rasm keyin alohida yuklab olinishi kutiladi).

### `news_imports.status` holatlar diagrammasi

```
   news:parse
       │
       ▼
   ┌─────────┐  news:translate dispatch   ┌────────────┐  muvaffaqiyat  ┌───────────┐
   │ pending │ ─────────────────────────▶ │ processing │ ─────────────▶ │ completed │
   └─────────┘                            └──────┬─────┘                └───────────┘
       ▲                                         │
       │  imports:reap                           │ isRetryable() = false
       │  (worker o'lgan,                        │ yoki urinishlar tugadi
       │   soat timeout'dan oshdi)               ▼
       │                                   ┌────────┐
       └────────────────────────────────── │ failed │  error_message + retry_count
                                           └────────┘
```

---

## 2. Nega n8n'dan voz kechildi

Avvalgi zanjir: `news:parse` → `news_imports(pending)` → **tashqi n8n
workflow** → `POST /api/v1/news/imports/{id}/publish`.

Muammolar — barchasi bitta sababdan:

1. **Biznes yuragi versiya nazoratidan tashqarida edi.** Tarjima prompti,
   model tanlovi, xato ishlash mantig'i — hammasi n8n UI'sida, repoda hech
   nima yo'q. `git log` savolga javob bera olmasdi: "prompt qachon
   o'zgardi va nima uchun?"
2. **CI'da sinab bo'lmasdi.** 264 ta test n8n'ning bir qatorini ham
   qamramasdi. Workflow buzilsa buni faqat production'da bilish mumkin edi.
3. **Monitoring qamramasdi.** Faza 8 dagi `onFailure()` + heartbeat tizimi
   faqat artisan buyruqlariga ulanadi. n8n ishlayaptimi-yo'qmi — Laravel
   tomonidan ko'rinmasdi.
4. **'pending' qatorlar jimgina to'planardi.** Kodda `status=pending`
   qatorlarni **hech kim o'qimasdi**. n8n o'chsa, `news:parse` qator qo'shib
   turaverardi, sayt esa yangilanmasdi va **hech qanday xato log'ga
   chiqmasdi** — bu aynan `matches:fetch` o'lik API kaliti bilan oylab "0 ta
   match yangilandi" deb yozib turgan holatning takrori.

Endi: prompt — `config/translation.php` da (git'da), xato — `TranslationException`
da (testda), zanjir uzilishi — heartbeat va Telegram'da (Faza 8).

Eski yo'l o'chirilmadi: `app/Http/Controllers/Api/NewsImportController.php`
va `docs/n8n-integration.md` orqaga moslik uchun qoldi. Qachon o'chirish
mumkinligi — `docs/n8n-integration.md` boshidagi banner'da.

---

## 3. Ishga tushirish

### 3.1. API kaliti

https://platform.claude.com → Settings → API keys → kalit yarating.

```env
ANTHROPIC_API_KEY=sk-ant-...
```

SDK kalitni **env'dan o'zi o'qiydi** (`new Client()`), shuning uchun boshqa
joyga yozish shart emas. Kalit `.env` da — `chmod 600 .env` esdan chiqmasin.

### 3.2. Queue worker ishlayotganini TEKSHIRING

Bu qadamni o'tkazib yubormang: dispatcher jimgina ishlaydi, job esa navbatda
abadiy yotib qolishi mumkin.

```bash
docker compose ps queue          # sporttv-queue "Up" bo'lsinmi
docker compose logs -f queue     # job'lar o'tayotganini ko'ring
```

> ### ⚠️ `TRANSLATION_TIMEOUT` job timeout'idan KICHIK bo'lsin
>
> Uchta timeout bir-biriga qarab turadi:
>
> | Qayerda | Qiymat | Izoh |
> |---|---|---|
> | `TranslateNewsImportJob::$timeout` | **180s** | Job xossasi `queue:work --timeout` dan **USTUN** turadi |
> | `config('translation.timeout')` | sukut **300s** | Claude so'rovining HTTP timeout'i |
> | `docker-compose.yml` worker | `--timeout` berilmagan | Job xossasi borligi uchun ahamiyatsiz |
>
> Sukut holat **noto'g'ri**: 300 > 180, ya'ni uzun maqolada worker job'ni
> Claude javobidan **oldin o'ldiradi** — so'rov uchun pul to'lanadi, natija
> olinmaydi. (Maqola yo'qolmaydi: `failed()` ishlaydi va `imports:reap`
> qatorni qaytaradi — lekin pul qaytmaydi.)
>
> Shuning uchun production'da:
>
> ```env
> TRANSLATION_TIMEOUT=150
> ```
>
> Kattaroq kerak bo'lsa **ikkalasini birga** oshiring: job'dagi `$timeout` ni
> va `docker-compose.yml` dagi worker'ga `--timeout=<undan kattaroq>`.

### 3.3. Quruq sinov — bitta maqola, navbatsiz

`--sync` job'ni navbatga tashlamasdan, **o'sha yerda** bajaradi: xato bo'lsa
terminalda ko'rinadi, `failed_jobs` ichida qidirish kerak emas.

```bash
# Avval nechta pending borligini ko'ring
php artisan tinker --execute="echo \App\Models\NewsImport::where('status','pending')->count();"

# Bitta maqolani sinab ko'ring (HAQIQIY pul sarflanadi, lekin bitta maqolalik)
php artisan news:translate --limit=1 --sync

# Yoki aniq bitta importni (news_imports.id bo'yicha)
php artisan news:translate --import=123 --sync
```

`news:translate` opsiyalari: `--limit=` (sukut — config), `--import=` (bitta
`news_imports.id`), `--sync` (queue'siz, shu yerda).

Nimani tekshirish kerak:

* `news_imports.status` → `completed`, `news_id` to'ldirilgan;
* `news_translations` da **har bir faol til uchun** qator paydo bo'lgan;
* `slug` lotin harflarida (kirill/arab yozuvi URL uchun yaroqsiz);
* `storage/logs/laravel.log` da `ClaudeTranslator` ning usage qatori —
  u yerda `cache_read` / `cache_creation` token sonlari ko'rinadi.

### 3.4. Yoqish

```env
TRANSLATION_ENABLED=true
TRANSLATION_DISPATCH_LIMIT=20
```

```bash
php artisan config:clear
```

Scheduler endi `news:translate` ni o'zi ishga tushiradi. Birinchi kun
`storage/logs` va API hisobini **kuzatib turing**.

---

## 4. Xarajatni boshqarish

Har bir maqola = Claude API ga 1 ta so'rov, va u **barcha faol tillarga**
tarjima qilinadi (hozir 5 ta faol til: `en/ru/es/ar/uz`; inglizcha manba
chiqarilganda 4 ta tarjima — lekin javob tokenlari **4 barobar**).
`news:parse` har 30 daqiqada 53 ta RSS manbani o'qiydi, `news:translate` esa
har 10 daqiqada ishlaydi — ya'ni cheklovsiz qoldirilsa kuniga yuzlab so'rov
ketishi mumkin.

**Tutqichlar — ta'sir kuchi bo'yicha:**

| Tutqich | Qayerda | Ta'siri |
|---|---|---|
| `TRANSLATION_DISPATCH_LIMIT` | `.env` | **Asosiy cheklovchi.** Bitta yugurishda nechta maqola navbatga tushadi. Dispatcher har 10 daqiqada ishlaydi → sutkalik yuqori chegara = limit × 144. |
| `TRANSLATION_DAILY_LIMIT` | `.env` | **Qat'iy chegara:** bir kunda (UTC) shuncha maqoladan ortig'i tarjima qilinmaydi (sukut 30, 0 — cheklanmagan). Kun bo'yi teng taqsimlanadi, eng yangi maqola birinchi olinadi. |
| `TRANSLATION_MODEL` | `.env` | `claude` driverining modeli. Sukut `claude-haiku-5-5` (~$0.004 maqolaga); Opus ~$0.20 — reklama qoplamaydi. |
| `TRANSLATION_TARGET_LANGUAGES` | `.env` | Tillar sonini kamaytirish output tokenlarni to'g'ridan-to'g'ri kamaytiradi. |
| `TRANSLATION_SKIP_SOURCE_LANGUAGE` | `.env` | `true` — inglizcha maqolani yana inglizchaga o'girmaydi. |
| `TRANSLATION_MAX_TOKENS` | `.env` | Yuqori chegara, narx emas. **Pasaytirmang** — kesilgan javob = to'langan, lekin yaroqsiz so'rov. |
| `TRANSLATION_OUTPUT_TOKENS_PER_CHAR` | `.env` | Juda uzun maqola Claude'ga yuborilmaydi (pastda). Sukut `0.4`, `0` — tekshiruv yo'q. |
| Prompt keshi (`TRANSLATION_CACHE_TTL`) | `.env` | System prompt (lug'at + uslub) qayta o'qilganda input tokenlar ancha arzon tushadi. |

### Juda uzun maqola yuborilmaydi

Javobi `max_tokens` ga sig'maydigan maqola baribir kesiladi: puli to'lanadi,
saytga chiqmaydi. Shuning uchun u so'rovdan oldin to'xtatiladi — sync va batch
yo'lida bir xil. Chegara (sarlavha + matn, belgi):

```
max_tokens / (til soni × TRANSLATION_OUTPUT_TOKENS_PER_CHAR)
16000, 5 til → 8000 belgi
16000, 2 til → 20000 belgi
```

Bunday import darhol `failed` bo'ladi, `error_message` da uzunlik va chegara
yoziladi. Telegram'ga signal ketmaydi (log'da `warning`): bu kutilgan holat.

Koeffitsiyent — **taxmin**. Undan o'tib ketgan maqola baribir kesilsa
(`Javob max_tokens chegarasida kesildi`), u ham `failed` bo'ladi va qayta
urinilmaydi: aynan shu so'rov yana kesilardi. Bu xato takrorlansa
koeffitsiyentni oshiring.

`failed` qatorni hech bir avtomatik buyruq qaytarmaydi. Chegarani o'zgartirgach
qo'lda: `php artisan news:translate --import=<id>`.

> ### `TRANSLATION_DISPATCH_LIMIT` endi ULANGAN
>
> Ilgari `TranslateImportsCommand` `config('translation.dispatch_limit')` ni
> o'qirdi, lekin bu kalit `config/translation.php` da **yo'q edi** — ya'ni kod
> doim o'zining `DEFAULT_LIMIT = 20` zaxirasiga tushardi va env kaliti hech
> narsaga ta'sir qilmasdi. Operator "xarajatni chekladim" deb o'ylab, aslida
> 20 da qolaverardi. Kalit qo'shildi:
>
> ```php
> 'dispatch_limit' => (int) env('TRANSLATION_DISPATCH_LIMIT', 20),
> ```
>
> Endi `.env` dagi qiymat haqiqatan ishlaydi. Bir martalik o'zgartirish uchun
> `news:translate --limit=N` ham bor — u config'dan ustun turadi.
> Xuddi shunday `TRANSLATION_PUBLISH_STATUS` va
> `TRANSLATION_STORE_REMOTE_IMAGE_URL` ham ulandi.

### Prompt caching haqida MUHIM eslatma

Opus 4.8 da **keshlanadigan minimal prefiks — 4096 token**. System prompt
undan qisqa bo'lsa, kesh **JIMGINA ishlamaydi**: API xato bermaydi,
shunchaki `cache_creation_input_tokens = 0` bo'lib qoladi va siz buni
hech qachon sezmaysiz.

Aynan shuning uchun `config('translation.glossary')` ataylab to'yintirilgan —
u system prompt'ni **foydali tarzda** shu chegaradan o'tkazadi (ya'ni keshni
yoqadi) **va** bir vaqtning o'zida tarjima sifatini oshiradi: jamoa, liga,
turnir atamalari har safar bir xil o'giriladi.

Shundan kelib chiqadigan qoida:

> `glossary` va `style` qiymatlarini **maqolaga qarab o'zgartirmang.**
> System prompt har so'rovda **bayt-ma-bayt bir xil** bo'lishi shart, aks
> holda kesh o'qilmaydi. Maqolaga xos narsalar (maqsadli tillar, sport
> konteksti) **user xabariga** boradi.

Modelni almashtirsangiz kesh butunlay bekor bo'ladi (kesh model bo'yicha
ajratilgan) — birinchi so'rovlar yana to'liq narxda ketadi.

Keshning haqiqatan ishlayotganini tekshirish: `storage/logs/laravel.log` da
`ClaudeTranslator` usage qatoridagi `cache_read` qiymati noldan katta
bo'lishi kerak (ikkinchi va undan keyingi so'rovlarda).

### Batch API (kelajak — hozircha o'chiq)

`config('translation.batch.enabled') = false`.

Batch API **50% arzon**, bizda esa latency umuman muhim emas — yangilik 10
daqiqa kechiksa hech narsa bo'lmaydi, ya'ni bu bizga juda mos. Hozir
yoqilmaganining sababi texnik: batch **asinxron** — so'rov yuboriladi,
natija keyin alohida so'rov bilan olinadi. Ya'ni job'ning "yubordim →
javob oldim" oqimi butunlay boshqacha bo'ladi va `batch_id` biror joyda
saqlanishi kerak. Buni alohida fazada qilamiz; `Translator` interfeysi
o'zgarmaydi.

---

## 5. Nosozliklarni tuzatish

### `processing` holatida qotib qolgan importlar

**Alomat:** `news_imports` da `processing` qatorlar bor, lekin queue bo'sh va
hech narsa harakatlanmayapti.

**Sabab:** job `markProcessing()` qilgandan keyin worker o'ldi — konteyner
qayta ishga tushdi, `--max-time=3600` ga yetdi, OOM, yoki `--timeout` API
javobidan oldin uzdi (3.2-bo'limga qarang).

**Yechim:**

```bash
php artisan imports:reap --dry-run     # avval nima o'zgarishini ko'ring
php artisan imports:reap               # qotganlarni pending ga qaytaradi
php artisan imports:reap --stuck=60    # "qotgan" chegarasi (daqiqa, sukut 30)
```

Reaper faqat `--stuck` daqiqadan ko'proq `processing` da turgan qatorlarga
tegadi — hozir ishlayotgan job'ni tortib olmaydi. `retry_count` urinishlar
chegarasidan oshgan qatorni `pending` ga emas, **`failed`** ga o'tkazadi
(cheksiz tsiklga tushmaslik uchun). Jadvalda soatiga bir marta ishlaydi;
ko'p qator birdan qotsa — `AlertService` Telegram'ga signal beradi.

### `failed` importlar

```bash
php artisan tinker --execute="
  \App\Models\NewsImport::where('status','failed')
    ->latest()->take(10)
    ->get(['id','retry_count','error_message'])
    ->each(fn(\$i) => print(\$i->id.' ['.\$i->retry_count.'] '.\$i->error_message.PHP_EOL));
"
```

`retry_count` ni O'QING — `markFailed()` uni har safar oshiradi:

* **`retry_count` kichik, xato har xil** — tasodifiy nosozlik, qayta urinsa
  bo'ladi.
* **`retry_count` katta, xato bir xil** — tizimli muammo. Qayta urinish pul
  sarflaydi, avval sababni toping. Odatiy sabablar:
  * `source_content` bo'sh yoki juda qisqa — parser sahifani ololmagan,
    muammo tarjimada emas, `news:parse` da;
  * `incompleteResponse` — model biror tilni qaytarmayapti, odatda
    `max_tokens` kichikligidan (3.2 va 4-bo'lim);
  * `Maqola juda uzun` / `Javob max_tokens chegarasida kesildi` — 4-bo'lim.
    Sozlama o'zgarmasa qayta urinish foydasiz;
  * `refused` — manba matni model siyosatiga ziddi; bunday maqolani
    qo'lda `failed` da qoldirish to'g'ri qaror.

### Slug to'qnashuvi — xato EMAS

`news_translations` da `unique(['language_id','slug'])` indeksi bor: bitta
tilda ikkita bir xil slug bo'lishi mumkin emas. Ikki manba bitta voqea haqida
yozganda (masalan "Arsenal 2:1 Chelsea") model bir xil slug qaytarishi tabiiy.

`TranslateNewsImportJob::uniqueSlug()` buni o'zi hal qiladi — band slug'ga
`-2`, `-3` ... qo'shadi (50 dan keyin tasodifiy qo'shimcha). Ya'ni bu
`failed` sabab bo'lmaydi. `arsenal-chelsea-2` ko'rinishidagi slug'lar
ko'payib ketsa — muammo tarjimada emas, manba ro'yxatidagi dublikat RSS
feed'larda: `php artisan news:check-sources`.

### Queue butunlay o'lgan bo'lsa

`news:translate` jimgina "20 ta job dispatch qilindi" deb yozaveradi — u
job bajarilganini **bilmaydi**. Buni ushlaydigan narsa Faza 8 monitoringi:

* **`HEARTBEAT_NEWS_TRANSLATE`** — ping kutilgan vaqtda kelmasa,
  healthchecks.io **o'zi** xabar beradi. Dispatcher umuman ishlamay qolganini
  (cron o'lgan, konteyner ko'tarilmagan) faqat shu ushlaydi.
* **`onFailure()` → Telegram** (`ALERT_TELEGRAM_*`) — buyruq ishga tushib,
  xato bilan tugasa.
* **`failed_jobs` jadvali** — job darajasidagi xatolar:

```bash
php artisan queue:failed
php artisan queue:retry all        # DIQQAT: har bir retry pul sarflaydi
```

Sozlashdan keyin albatta: `php artisan monitoring:test`

### Tarjima umuman boshlanmayapti

Tartib bilan tekshiring:

1. `TRANSLATION_ENABLED` — `false` bo'lsa job hech kimga so'rov yubormaydi;
2. `ANTHROPIC_API_KEY` bo'shmi — `AuthenticationException`;
3. `config:clear` qilinganmi (`config:cache` eski qiymatni ushlab turadi);
4. `news_imports` da `pending` qator bormi — bo'lmasa muammo `news:parse` da;
5. faol tillar bormi (`languages.status = true`) — ro'yxat bo'sh bo'lsa
   `TranslationException::misconfigured()`;
6. queue worker tirikmi (3.2-bo'lim).

---

## 6. Yangi til qo'shish

Kod tegmaydi:

1. `languages` jadvaliga qator qo'shing (`status = true`);
2. `lang/<code>/` kataloglarini yarating;
3. `php artisan cache:clear` (`LanguageService` 1 soat keshlaydi);
4. `TRANSLATION_TARGET_LANGUAGES` **bo'sh** bo'lsa — yangi til avtomatik
   qo'shiladi. To'ldirilgan bo'lsa, uni ham yangilang.

Diqqat: til soni oshishi **har bir maqolaning narxini** oshiradi (output
tokenlar) va javob uzayadi — `TRANSLATION_MAX_TOKENS` ga qarang.

> Eski maqolalar avtomatik qayta tarjima qilinmaydi: `TranslateNewsImportJob`
> faqat `pending` importlar ustida ishlaydi, allaqachon `completed` bo'lgan
> yozuvlarga qaytmaydi.

---

## 7. Lokal tarjimon (Hy-MT3 7B, API pulisiz)

`TRANSLATION_DRIVER=local` — tarjima Claude o'rniga o'z serverimizdagi ochiq
modelda (Tencent Hy-MT3 7B, Apache 2.0) bajariladi.

| | Claude | Lokal |
|---|---|---|
| To'lov | har maqola uchun | faqat server |
| Tezlik | soniyalar | 4 yadroda ~25 daqiqa / maqola (4 til), kuniga ~60 ta |
| Manba tilida matn | qayta yozadi | **chiqmaydi** |
| Lug'at va uslub (`glossary`, `style`) | ishlatadi | ishlatmaydi |

> **Manba tili haqida.** Model qayta yozmaydi, faqat tarjima qiladi. Inglizcha
> maqola inglizchada CHIQMAYDI (birovning matni aynan ko'chirilgan bo'lardi).
> Manbalarning ~95% i inglizcha, ya'ni `/en/news` deyarli bo'sh qoladi.

### O'rnatish

1. **Tarjimon VPS** (6+ yadro, 16 GB RAM). Ikki server orasida WireGuard yoki
   provayderning xususiy tarmog'i bo'lsin. Repodan bitta fayl kerak
   (`docker/translator/docker-compose.yml`):

   ```bash
   export TRANSLATION_LOCAL_KEY=$(openssl rand -hex 32)   # saytning .env iga ham shu
   export TRANSLATOR_BIND_IP=10.8.0.2                     # shu VPS'ning ICHKI manzili
   docker compose -f docker/translator/docker-compose.yml up -d  # 5 GB model yuklanadi
   ```

2. **Sayt serveri**, `backend/.env`:

   ```
   TRANSLATION_ENABLED=true
   TRANSLATION_DRIVER=local
   TRANSLATION_LOCAL_URL=http://10.8.0.2:8080
   TRANSLATION_LOCAL_KEY=<o'sha kalit>
   ```

   va repo ildizidagi `.env` (compose faqat shuni o'qiydi):

   ```
   COMPOSE_PROFILES=local-translator
   ```

3. `docker compose up -d`, so'ng bitta maqola bilan sinov (~25 daqiqa):
   `docker compose exec app php artisan news:translate --limit=1 --sync`

### Nimasi boshqacha ishlaydi

- **Eng YANGI maqola birinchi**, navbatda ko'pi bilan 3 ta. Server kelgan
  maqolalardan sekin, eskisidan boshlansa sayt tobora kechikib borardi.
  24 soatdan eskisi avtomatik olinmaydi (`TRANSLATION_LOCAL_MAX_AGE_HOURS`).
- **Uzilsa davom etadi:** har bo'lak 3 kun keshda turadi.
- `imports:reap` lokal rejimda 150 daqiqadan keyin "qotgan" deydi (odatda 30).
- `--batch` ishlamaydi, u faqat Claude'da bor.

---

## 8. OpenRouter — avval bepul model

```
TRANSLATION_DRIVER=openrouter
OPENROUTER_API_KEY=...        # https://openrouter.ai/keys
```

Modellar **tartib bilan** sinaladi (`TRANSLATION_OPENROUTER_MODELS`, vergul bilan).
Prefikssiz nom OpenRouter'dan, `gemini:` Google AI Studio'dan (`GEMINI_API_KEY`), `claude:`
o'z Anthropic kalitimizdan ishlaydi; kaliti qo'yilmagani o'tkazib yuboriladi. Sukut:
`z-ai/glm-5.3:free` → `gemini:gemini-4-hydrogen` → `deepseek/deepseek-v4.1-flash` →
`claude:claude-haiku-5-5`. Limit tugasa, model yo'qolsa, JSON buzuq yoki til chala
kelsa — keyingisiga o'tiladi. Kalit rad etilsa shu xizmatning qolgan modellari so'ralmaydi.

- **Bepul limit:** kuniga 50 so'rov; hisobga kamida 10 kredit olingan bo'lsa 1000.
- **Pullik zaxira** faqat hisobda mablag' bo'lsa ishlaydi. Faqat bepulini xohlasangiz
  ro'yxatda `:free` modellarni qoldiring.
- **Narx to'sig'i** `max_price` (config): bundan qimmat OpenRouter modeli umuman chaqirilmaydi.
- **Gemini'da narx to'sig'i YO'Q.** Google loyihasida to'lov (billing) yoqilsa bepul tarif
  tugaydi va $1.50/$7.50 (1M token) olinadi — Haiku'dan 15 barobar qimmat. Yoqmang.
  Bepul tarifda matn Google mahsulotlarini yaxshilashga ishlatiladi.
- Bepul modellar matnni o'qitish uchun saqlashi mumkin. Ochiq yangilik uchun zarari
  yo'q, lekin OpenRouter hisobidagi maxfiylik sozlamasi buni taqiqlasa bepul model
  404 beradi va pulligi ishlaydi.
- Batch API yo'q (`--batch` rad etiladi).

**Sifatni solishtirish** — `.env` da kaliti bor hamma model (o'z Claude kalitingiz ham),
hamma faol til. Bazaga yozmaydi, matnlar `storage/app/translation-compare.md` ga tushadi:

```bash
php artisan translation:compare
php artisan translation:compare --import=12 --lang=uz,ar --models=claude:claude-haiku-5-5,z-ai/glm-5.3:free
```

Ko'p maqolada — yakuniy jadval (muvaffaqiyat, vaqt, narx, tushib qolgan hisoblar) va
5 ta namuna. Bepul limit tugab to'xtasa, ertasi kuni o'sha buyruq davom ettiradi;
tayyor natijalar `storage/app/private/translation-bench/` da, boshidan boshlash — shu
papkani o'chirish:

```bash
php artisan translation:compare --count=100 --models=claude:claude-haiku-5-5
php artisan translation:compare --count=100 --models=z-ai/glm-5.3:free
```

**Vaqt:** `total_timeout` (285) < `job_timeout` (300) < navbat `retry_after` (360) —
buzilsa bitta maqolaga ikki marta pul ketadi.
