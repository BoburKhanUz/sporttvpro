> # ⛔ ESKIRGAN (DEPRECATED) — 2026-12-22

> Yo'llar (`app/`, `config/`, `.env` …) va `php artisan` / `composer` / `npm` buyruqlari
> **`backend/`** ga nisbatan. `docker/`, `docs/`, `docker-compose.yml` — repo ildizida.
>
> **Bu integratsiya endi asosiy yo'l EMAS.** Yangilik tarjimasi Laravel queue
> ichiga ko'chirildi: **[docs/TRANSLATION.md](TRANSLATION.md)**.
>
> Yangi zanjir:
> `news:parse` → `news_imports(pending)` → **`news:translate` (dispatcher)** →
> `TranslateNewsImportJob` (queue) → Claude API → `News` + `NewsTranslation`
>
> **Nega ko'chirildi:** quyida tasvirlangan n8n workflow repozitoriyada umuman
> yo'q edi — biznesning eng muhim bo'g'ini versiya nazoratidan tashqarida
> turardi. Uni CI'da sinab bo'lmasdi, monitoring qamramasdi va n8n o'chganda
> `status=pending` qatorlar **jimgina to'planaverardi**.
>
> ## Hozirgi holat
>
> * Quyidagi API endpointlari **hali ishlaydi** va ataylab buzilmadi —
>   `app/Http/Controllers/Api/NewsImportController.php` (index, check, store,
>   markProcessing, publish, markFailed), marshrutlar `routes/api.php` da.
> * Yangi Laravel yo'li n8n'ga **PARALLEL** ishlaydi. Ikkalasi bir vaqtda
>   yoqilsa bitta importni ikki marta tarjima qilish xavfi bor (ikki marta
>   pul to'lanadi), shuning uchun **ikkovidan faqat bittasi yoqilgan bo'lsin**:
>   n8n workflow'ini to'xtating yoki `TRANSLATION_ENABLED=false` qoldiring.
>
> ## Qachon butunlay o'chirish mumkin
>
> Bu faylni va `NewsImportController` ni o'chirish **faqat quyidagi shartlar
> bajarilgandan keyin**:
>
> 1. `TRANSLATION_ENABLED=true` bilan yangi yo'l **production'da** kamida bir
>    hafta ishlagan va `news_imports` da `pending`/`processing` qatorlar
>    to'planib qolmagani tasdiqlangan;
> 2. `HEARTBEAT_NEWS_TRANSLATE` ping'lari uzluksiz kelayotgani tekshirilgan;
> 3. n8n workflow **o'chirilgan** va u ishlatgan `API_SECRET_TOKEN` boshqa
>    hech qayerda (webhook, tashqi skript) kerak emasligi aniqlangan.
>
> Shu paytgacha fayl **orqaga moslik va tarixiy ma'lumot uchun** qoladi —
> o'chirmang.

---

# SPORTTV.PRO — n8n + Gemini Integration Guide (arxiv)

## To'liq arxitektura

```
┌─────────────────────────────────────────────────────────┐
│  Laravel Scheduler (har 30 daqiqada)                    │
│                                                         │
│  php artisan news:parse                                 │
│    → RSS dan link olish                                 │
│    → Sahifani fetch qilish                              │
│    → Readability bilan to'liq matnni ajratish           │
│    → news_imports ga saqlash  (status: pending)         │
└────────────────────────┬────────────────────────────────┘
                         │
                         ▼
┌─────────────────────────────────────────────────────────┐
│  n8n Workflow (har 5 daqiqada)                          │
│                                                         │
│  GET /api/v1/news/imports?status=pending                │
│    → Har bir pending import uchun:                      │
│      1. PATCH .../processing                            │
│      2. Gemini API → 5 tilda qayta yozish               │
│      3. POST  .../publish → news + translations         │
│      ✗ Xato → PATCH .../failed                         │
└─────────────────────────────────────────────────────────┘
```

---

## 1. Server sozlamalari

### `.env` ga qo'shish

```env
API_SECRET_TOKEN=64-belgili-kuchli-kalit

# Gemini (n8n da saqlanadi, bu yerga shart emas)
# GEMINI_API_KEY=...
```

`API_SECRET_TOKEN` generatsiya:
```bash
php artisan tinker --execute="echo \Illuminate\Support\Str::random(64);"
```

### Cron (server da bir marta sozlanadi)

```bash
crontab -e
```
```
* * * * * cd /var/www/sporttv.pro && php artisan schedule:run >> /dev/null 2>&1
```

Laravel Scheduler o'zi `news:parse` ni har 30 daqiqada ishga tushiradi.

### Migration

```bash
php artisan migrate
```

---

## 2. Parser qo'lda sinash

```bash
# Barcha manbalardan parse qilish
php artisan news:parse

# Faqat bitta manba
php artisan news:parse --source="BBC Sport"

# DB ga yozmasdan ko'rish
php artisan news:parse --dry-run

# Log fayl
tail -f storage/logs/news-parser.log
```

### Manba saytlarni sozlash

`config/news_sources.php` faylida:

```php
'sources' => [
    [
        'name'               => 'BBC Sport',
        'rss'                => 'https://feeds.bbci.co.uk/sport/rss.xml',
        'language'           => 'en',
        'sports_category_id' => null,  // admin panelda ID ni yozing
        'news_category_id'   => null,
        'enabled'            => true,
    ],
    // Yangi manba qo'shish:
    [
        'name'               => 'Sport24.ru',
        'rss'                => 'https://sport24.ru/rss.xml',
        'language'           => 'ru',
        'enabled'            => true,
    ],
],
'max_items_per_source' => 5,   // Har ishda manbadan nechta maqola
```

---

## 3. n8n sozlamalari

### Credential yaratish

**n8n → Credentials → New → Header Auth:**
- Name: `SportTV API`
- Header Name: `Authorization`
- Header Value: `Bearer <API_SECRET_TOKEN>`

**n8n → Credentials → New → HTTP Request (Gemini):**
- Name: `Gemini API Key`
- (yoki n8n Variables da saqlash)

**n8n → Settings → Variables:**

| Variable | Qiymat |
|----------|--------|
| `SPORTTV_URL` | `https://sporttv.pro` |
| `GEMINI_API_KEY` | Google AI Studio dan olingan kalit |
| `GEMINI_MODEL` | `gemini-2.0-flash` |

---

## 4. n8n Workflow — Qadam ba Qadam

### Workflow nomi: "SportTV — AI News Publisher"

---

#### Node 1: Schedule Trigger
- **Type:** Schedule Trigger
- **Trigger:** Every 5 minutes

---

#### Node 2: Health Check
- **Type:** HTTP Request
- **Method:** GET
- **URL:** `{{ $vars.SPORTTV_URL }}/api/health`
- **On Error:** Stop workflow

**IF node** → `{{ $json.status !== 'ok' }}` → Stop

---

#### Node 3: Pending importlarni olish
- **Type:** HTTP Request
- **Name:** `Get Pending`
- **Method:** GET
- **URL:** `{{ $vars.SPORTTV_URL }}/api/v1/news/imports?status=pending&per_page=10`
- **Auth:** Header Auth → `SportTV API`

---

#### Node 4: Bo'sh tekshiruv
- **Type:** IF
- **Condition:** `{{ $json.data.length }} > 0`
- **False branch** → Stop (pending yo'q)

---

#### Node 5: Loop Over Items
- **Type:** Loop Over Items
- **Input:** `{{ $('Get Pending').item.json.data }}`

---

#### Node 6: Mark Processing
- **Type:** HTTP Request
- **Name:** `Mark Processing`
- **Method:** PATCH
- **URL:** `{{ $vars.SPORTTV_URL }}/api/v1/news/imports/{{ $json.id }}/processing`
- **Auth:** Header Auth → `SportTV API`

---

#### Node 7: Gemini AI Rewrite
- **Type:** HTTP Request
- **Name:** `Gemini Rewrite`
- **Method:** POST
- **URL:** `https://generativelanguage.googleapis.com/v1beta/models/{{ $vars.GEMINI_MODEL }}:generateContent?key={{ $vars.GEMINI_API_KEY }}`
- **Headers:**
  - `Content-Type: application/json`
- **Body (JSON):**

```json
{
  "contents": [
    {
      "role": "user",
      "parts": [
        {
          "text": "You are a professional sports journalist and editor. Your task:\n1. Rewrite the article in 5 languages (en, uz, ru, ar, es)\n2. Select relevant tags from the allowed list\n\nReturn ONLY valid JSON in this exact structure, no markdown:\n{\n  \"en\": {\"title\": \"...\", \"excerpt\": \"...\", \"content\": \"...\"},\n  \"uz\": {\"title\": \"...\", \"excerpt\": \"...\", \"content\": \"...\"},\n  \"ru\": {\"title\": \"...\", \"excerpt\": \"...\", \"content\": \"...\"},\n  \"ar\": {\"title\": \"...\", \"excerpt\": \"...\", \"content\": \"...\"},\n  \"es\": {\"title\": \"...\", \"excerpt\": \"...\", \"content\": \"...\"},\n  \"tags\": [\"tag-slug-1\", \"tag-slug-2\"]\n}\n\nRules for translations:\n- title: max 100 chars, engaging headline\n- excerpt: max 220 chars, plain text summary (no HTML)\n- content: 3-5 paragraphs wrapped in <p> tags only\n- Rewrite naturally in each language, do NOT translate word by word\n- Do NOT copy original text, do NOT mention the source site name\n- Arabic (ar): right-to-left, formal sports Arabic\n- Uzbek (uz): Lotin alifbosi (Latin script)\n\nAllowed tags (choose 1-4 that apply):\npremier-league, champions-league, la-liga, bundesliga, serie-a, ligue-1,\neuropa-league, conference-league, fa-cup, euro, world-cup, mls, transfer-news,\nnba, euroleague, ncaa, fiba,\nwimbledon, us-open-tennis, french-open, australian-open, grand-slam, atp, wta,\nufc, boxing, heavyweight,\nformula-1, motogp, nascar, rally,\nipl, test-cricket, ashes, t20,\nnhl, iihf,\nleague-of-legends, cs2, dota2, valorant\n\nOriginal title: {{ $('Loop Over Items').item.json.source_title }}\nOriginal language: {{ $('Loop Over Items').item.json.source_language }}\nAlready detected tags (add more if needed): {{ JSON.stringify($('Loop Over Items').item.json.metadata?.suggested_tags || []) }}\n\nOriginal content:\n{{ $('Loop Over Items').item.json.source_content.substring(0, 4000) }}"
        }
      ]
    }
  ],
  "generationConfig": {
    "temperature": 0.7,
    "maxOutputTokens": 8192,
    "responseMimeType": "application/json"
  }
}
```

> **Eslatma:** `responseMimeType: "application/json"` — Gemini ni faqat JSON qaytarishga majbur qiladi. `suggested_tags` parser tomonidan allaqachon aniqlanganlar — Gemini ularni to'ldiradi.

---

#### Node 8: JSON Parse
- **Type:** Code (JavaScript)
- **Name:** `Parse Gemini Response`

```javascript
const item = $input.item.json;

// Gemini response strukturasi
const text = item.candidates[0].content.parts[0].text;
const result = JSON.parse(text);

// Tillarni ajratish
const langKeys = ['en', 'uz', 'ru', 'ar', 'es'];
const translations = langKeys
  .filter(lang => result[lang])
  .map(lang => ({
    lang,
    title:   (result[lang].title   || '').substring(0, 300),
    excerpt: (result[lang].excerpt || '').substring(0, 1000),
    content:  result[lang].content || '',
  }));

// Tags — Gemini + parser birlashtirilgan
const tags = Array.isArray(result.tags) ? result.tags : [];

const importItem = $('Loop Over Items').item.json;

return [{
  json: {
    import_id:    importItem.id,
    translations,
    tags,
  }
}];
```

---

#### Node 9: Publish
- **Type:** HTTP Request
- **Name:** `Publish News`
- **Method:** POST
- **URL:** `{{ $vars.SPORTTV_URL }}/api/v1/news/imports/{{ $json.import_id }}/publish`
- **Auth:** Header Auth → `SportTV API`
- **Body (JSON):**

```json
{
  "is_featured": false,
  "published_at": "={{ new Date().toISOString() }}",
  "translations": "={{ $json.translations }}",
  "tags": "={{ $json.tags }}"
}
```

---

#### Node 10: Success log (ixtiyoriy)
- **Type:** Set
- Natijani keyingi ishlov uchun saqlab qo'yish

---

### Xato tutish — Error nodes

Har bir HTTP Request nodening **"On Error"** sozlamasini **"Continue (using error output)"** ga qo'ying, keyin error chiqishiga ulang:

#### Error Handler Node
- **Type:** HTTP Request
- **Name:** `Mark Failed`
- **Method:** PATCH
- **URL:** `{{ $vars.SPORTTV_URL }}/api/v1/news/imports/{{ $('Loop Over Items').item.json.id }}/failed`
- **Auth:** Header Auth → `SportTV API`
- **Body:**
```json
{
  "reason": "={{ $json.error?.message || $json.message || 'n8n error' }}"
}
```

**Ulash:** Node 7 (Gemini) va Node 9 (Publish) ning xato chiqishini shu nodega ulang.

---

## 5. Gemini API kalit olish

1. [Google AI Studio](https://aistudio.google.com/) ga kiring
2. **Get API Key** → **Create API key**
3. Kalit bepul (Gemini 2.0 Flash — juda tez va arzon)
4. n8n Variables ga `GEMINI_API_KEY` sifatida saqlang

### Gemini modellar taqqoslama

| Model | Tezlik | Narx | Tavsiya |
|-------|--------|------|---------|
| `gemini-2.0-flash` | Juda tez | Bepul quota | **Asosiy** |
| `gemini-1.5-pro` | O'rta | To'lanadi | Sifat kerak bo'lsa |
| `gemini-2.0-flash-lite` | Eng tez | Eng arzon | Ko'p hajmda |

---

## 6. API Endpointlar (to'liq ro'yxat)

Base URL: `https://sporttv.pro/api`
Auth header: `Authorization: Bearer <API_SECRET_TOKEN>`

### Health (auth yo'q)
```
GET  /api/health
```

### News Import Pipeline
```
GET   /api/v1/news/imports                    — ro'yxat (?status=pending|processing|completed|failed)
GET   /api/v1/news/imports/check?url=...      — dublikat tekshiruv
POST  /api/v1/news/imports                    — raw maqola saqlash
PATCH /api/v1/news/imports/{id}/processing   — AI boshlashdan oldin
POST  /api/v1/news/imports/{id}/publish      — tarjimalar bilan chiqarish
PATCH /api/v1/news/imports/{id}/failed       — xatoni belgilash
```

### News CRUD (qo'lda)
```
GET    /api/v1/news
POST   /api/v1/news
PUT    /api/v1/news/{id}
DELETE /api/v1/news/{id}
```

> **Xulq o'zgarishlari** (ilgari 500 yoki jimgina yo'qotish edi):
> - `translations.*.lang` yoqilgan til bo'lishi shart: noma'lum yoki o'chirilgan
>   til — **422** (ilgari 201 va `translations: []`). Bitta til ikki marta kelsa ham 422;
> - `content` yangi tarjima uchun **majburiy** (POST'da ham, PUT bilan yangi til
>   qo'shilganda ham), aks holda 422. PUT'da **mavjud** tarjima uchun `content`
>   yuborilmasa yoki `null` bo'lsa eski matn saqlanadi; `excerpt` yuborilmasa
>   saqlanadi, `null` bo'lsa tozalanadi;
> - `slug` berilmasa takrorlanmaydigan qilib yasaladi (`...-2`, `...-3`). Aniq
>   berilgan slug band bo'lsa — **422** (o'chirilgan yangilik slugi ham band);
> - PUT mavjud tarjimaning slugini **o'zgartirmaydi** (yuborilsa e'tiborsiz qoladi);
> - `title`, `slug`, `image_path` — ko'pi bilan **255** belgi (ustun uzunligi);
> - `per_page` 1–100 oralig'iga keltiriladi.
>
> `published` yangilikda `published_at` berilmasa hozirgi vaqt qo'yiladi. Vaqti
> kelmagan yangilik sahifasi 404.

### Matches
```
GET   /api/v1/matches
POST  /api/v1/matches
PUT   /api/v1/matches/{id}
PATCH /api/v1/matches/{id}/score    — {"score":"2-1","status":"live"}
PATCH /api/v1/matches/{id}/status   — {"status":"finished"}
```

> **5.7 dan keyingi farqlar** (matn ustunlari o'chirilgan):
> - tanilmagan hisob (`"TBD"`) yoki 255 dan katta son — **422** (ilgari 200);
> - `score: null` va `league: null` hisob va ligani haqiqatan tozalaydi —
>   o'zgartirmoqchi bo'lmagan maydonni `null` bilan emas, **umuman yubormang**;
> - javobda nom va hisob normallashgan: `"Arsenal FC"` → `"Arsenal"`,
>   `"2 : 1"` → `"2-1"`.


### Channels
```
GET  /api/v1/channels
```

---

## 7. curl bilan test qilish

```bash
# Health
curl https://sporttv.pro/api/health

# Pending importlar bormi?
curl -H "Authorization: Bearer TOKEN" \
  "https://sporttv.pro/api/v1/news/imports?status=pending"

# Qo'lda maqola kiritish (test uchun)
curl -X POST https://sporttv.pro/api/v1/news/imports \
  -H "Authorization: Bearer TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "source_url": "https://example.com/test-article-001",
    "source_name": "Test Site",
    "source_title": "Manchester City Wins the League",
    "source_content": "Manchester City claimed the Premier League title on Sunday with a stunning 3-1 victory over Arsenal at the Etihad Stadium. Goals from Erling Haaland, Kevin De Bruyne and Phil Foden secured the championship with two games to spare. Manager Pep Guardiola praised his squad for their incredible determination throughout the season.",
    "source_language": "en"
  }'

# Processing belgisi
curl -X PATCH https://sporttv.pro/api/v1/news/imports/1/processing \
  -H "Authorization: Bearer TOKEN"

# Publish (tarjimalar bilan)
curl -X POST https://sporttv.pro/api/v1/news/imports/1/publish \
  -H "Authorization: Bearer TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "translations": [
      {
        "lang": "en",
        "title": "Manchester City Crowned Premier League Champions",
        "excerpt": "City secured the title with a 3-1 win over Arsenal at the Etihad Stadium.",
        "content": "<p>Manchester City are Premier League champions once again...</p>"
      },
      {
        "lang": "uz",
        "title": "Manchester Siti — Premier liga chempioni",
        "excerpt": "Siti Arsenal ustidan 3-1 g'\''alaba qozonib unvonni qo'\''lga kiritdi.",
        "content": "<p>Manchester Siti yana bir bor Premier liga chempioni bo'\''ldi...</p>"
      }
    ]
  }'

# Xato bo'lsa
curl -X PATCH https://sporttv.pro/api/v1/news/imports/1/failed \
  -H "Authorization: Bearer TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"reason": "Gemini API quota exceeded"}'

# Match score yangilash
curl -X PATCH https://sporttv.pro/api/v1/matches/5/score \
  -H "Authorization: Bearer TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"score": "2-1", "status": "live"}'
```

---

## 8. `news_imports` status diagrammasi

```
                  [news:parse cron]
                         │
                         ▼
                     pending ──────────────────────────────┐
                         │                                  │
              [n8n: Mark Processing]                        │
                         │                                  │
                         ▼                                  │
                     processing                             │
                    /          \                            │
         [Gemini OK]         [Gemini xato]                  │
               │                   │                        │
               ▼                   ▼                        │
           completed            failed ──[retry]────────────┘
               │                   │
         news.id set         retry_count++
                             error_message
```

**Retry:** `GET /api/v1/news/imports?status=failed` — xato bo'lganlarni qayta ishlatish uchun n8n da alohida "Retry Failed" workflow yozish mumkin yoki qo'lda `/processing` ga o'tkazib qayta yuborish mumkin.

---

## 9. Keng miqyosga o'tish (keyinchalik)

- **Ko'p manba, parallel:** n8n da har manba uchun alohida workflow + trigger
- **JavaScript-heavy saytlar:** Browserless.io yoki Apify + n8n HTTP Request
- **Rasm saqlash:** `source_image_url` ni S3/Cloudflare R2 ga yuklab `image_path` ni yangilash
- **Kategoriya avtomatik:** Gemini dan maqola sport turini ham aniqlashni so'rash va `sports_category_id` ni set qilish
