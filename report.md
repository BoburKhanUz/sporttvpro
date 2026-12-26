# SPORTTV.PRO — To'liq Texnik Audit Hisoboti

> ⚠️ **TARIXIY HUJJAT (2026-05-19).** Bu o'sha kundagi holat surati, joriy holat
> emas: bu yerdagi muammolarning ko'pi tuzatilgan, kod va baza sxemasi o'zgargan.
> Bu yerga qarab ish boshlamang.
>
> Joriy holat va reja: [docs/ROADMAP.md](docs/ROADMAP.md) ·
> tuzilma: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) ·
> deploy: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

**Tekshirilgan sana:** 2026-05-19  
**Framework:** Laravel 12 · PHP 8.2+ · Tailwind CSS v4 · Alpine.js · HLS.js  
**Ma'lumotlar bazasi:** SQLite (test) / PostgreSQL (prod)

---

## 1. YAXSHI JIHATLAR ✅

### Arxitektura
- **Ko'p tilli yo'naltirish (Localized routing)** — barcha sahifalar `/{locale}/...` prefiksi ostida, `SetLocale` middleware orqali to'g'ri ishlaydi; `dir="rtl"` Arabic uchun `currentDirection` o'zgaruvchi orqali avtomatik qo'yiladi ✓
- **DB-da tillar** — Tillar konfiguratsiyada emas, ma'lumotlar bazasida saqlanadi; yangi til qo'shish faqat DB yozuvi bilan hal bo'ladi ✓
- **Ko'p tilli yangiliklar** — `News` + `NewsTranslation` schema to'g'ri normalizatsiya qilingan ✓
- **Reklama tizimi (Ad System)** — GeoIP uch bosqichli (CF-header → MaxMind → ip-api.com), mamlakatga qarab reklama tanlash mantiqiy va to'g'ri ✓
- **HLS Stream Proxy** — SSRF himoyasi bor, domain mismatch tekshiriladi, CORS to'g'ri sozlangan ✓
- **Stream health monitoring** — 3 muvaffaqiyatsiz urinishdan keyin offline belgilanadi, latency o'lchanadi ✓
- **Cache invalidation** — `SitemapCacheObserver` model o'zgarishida kerakli cache kalitlarini avtomatik tozalaydi ✓
- **SEO poydevori** — canonical URL ✓, hreflang barcha sahifalarda ✓, JSON-LD (Article, BroadcastEvent, SportsEvent) ✓, sitemap index + 4 sub-sitemap ✓
- **Xavfsizlik** — lazy loading oldini olish (production da log, dev da exception) ✓, CSRF ✓, IP anonymization analytics da ✓, RBAC (Role-Based Access) tizimi ✓
- **Ishlash samaradorligi** — sahifalar aggressive cache bilan optimallashtirilgan (home: 2–300 son.), selective column loading va eager loading to'g'ri ishlatilgan ✓

---

## 2. ANIQLAB TOPILGAN MUAMMOLAR 🔴

---

### 2.1 TIL FAYLLARI — KRITIK MUAMMOLAR

#### 🔴 MUAMMO 1: `ar.json` va `es.json` — 228/235 ta kalit tarjimasiz

Arab va Ispan admin panel kalitlarining katta qismi inglizcha qolib ketgan (qiymati kalitiga teng — tarjima qilinmagan).

**Tekshiruv natijasi:**
```
ar.json: 228 ta kalit tarjimasiz (value === key)
es.json: 235 ta kalit tarjimasiz (value === key)
```

**Tarjimasiz qolgan muhim admin kalitlarga misollar (ar/es da inglizcha ko'rinadi):**
- `"Channel"`, `"User"`, `"Edit Channel"`, `"Edit Stream"`, `"Dashboard"` ...
- `"Offline"`, `"No live matches"`, `"Stream URL"` ...
- `"Ban User"`, `"Unban"`, `"Delete this channel..."` ...
- Jami ~228 admin panel kaliti Arab va Ispan foydalanuvchilar uchun inglizcha ko'rinadi

**Bartaraf etish:** `ar.json` va `es.json` ning 159-satrdan boshlab barcha kalitlarini o'z tiliga tarjima qilish kerak (uz.json va ru.json to'liq tarjima uchun namuna sifatida ishlatilishi mumkin).

---

#### 🔴 MUAMMO 2: `en.json` — 3 ta kalitda yopuvchi qavs yo'q

```json
// XATO (en.json da):
"RTL (Right to Left":  "RTL (Right to Left"
"LTR (Left to Right":  "LTR (Left to Right"
"Icon (FA class, e.g. fa-futbol": "Icon (FA class, e.g. fa-futbol"

// TO'G'RI (uz.json da mavjud):
"RTL (Right to Left)":  "O'ngdan chapga"
"LTR (Left to Right)":  "Chapdan o'ngga"
"Icon (FA class, e.g. fa-futbol)": "..."
```

**Ta'siri:** Blade template `__('RTL (Right to Left)')` deb so'rasa, `ar.json` va `es.json` da mos kalit topilmaydi (chunki ular ham qavsiz saqlangan) → Arab va Ispan admin da ingliz matn ko'rinadi.

**Bartaraf etish:** `en.json`, `ar.json`, `es.json` da ushbu 3 kalitga yopuvchi `)` qo'shing.

---

#### 🟡 MUAMMO 3: `en.json` da SEO kalitlari yo'q

`uz.json` va `ru.json` da mavjud bo'lgan 45 ta SEO kalit `en.json` da yo'q:
```
"Live :sport TV", ":home vs :away Live Stream", "Watch :channel Live Stream Free"
"Football", "Basketball", "Tennis" ... (sport nomlari)
"Transfers", "Breaking News", "Analysis" ... (yangilik kategoriyalari)
"General Information", "Channel Information" ... (admin kalitlari)
```

**Ta'siri:** Amalda muammo yo'q — Laravel kalitni topmasа, kalit o'zini ingliz matn sifatida qaytaradi. Lekin kelajakda en.json tartibini to'ldirish yaxshidir.

**Bartaraf etish:** `uz.json` da mavjud bo'lgan barcha kalitlarni `en.json` ga ham qo'shing (ingliz qiymati bilan).

---

### 2.2 SEO MUAMMOLARI

#### 🔴 MUAMMO 4: `og-default.jpg` fayli mavjud emas

`public/images/` papkasi yo'q, `og-default.jpg` fayli ham yo'q. Maqola rasmi bo'lmagan sahifalarda:

```html
<!-- app.blade.php da: -->
<meta property="og:image" content="{{ asset('images/og-default.jpg') }}">
```

Bu URL 404 qaytaradi → Google va ijtimoiy tarmoqlarda OG rasm ko'rinmaydi → SEO va ulashish zarar ko'radi.

**Bartaraf etish:**
```bash
mkdir -p public/images
# 1200×630 px og-default.jpg rasmini qo'shing
```

---

#### 🟡 MUAMMO 5: Footer linklari ishlamaydi (`href="#"`)

Footer da quyidagi sahifalar `#` ga ishora qiladi — haqiqiy sahifalar yo'q:

| Link | Holat |
|------|-------|
| Help Center | `href="#"` → 404 potentsial |
| Contact Us | `href="#"` → 404 potentsial |
| Report Issue | `href="#"` → 404 potentsial |
| Privacy Policy | `href="#"` → 404 potentsial |
| DMCA | `href="#"` → 404 potentsial |
| Terms of Service | `href="#"` → 404 potentsial |

**Ta'siri:** Google E-E-A-T (trust) signali zaif bo'ladi; Privacy Policy/Terms yo'qligi GDPR muammosi.

**Bartaraf etish:** Har bir link uchun oddiy Blade sahifasi yarating va routes/web.php ga route qo'shing, yoki tashqi URL ga yo'naltiring.

---

#### 🟢 Tasdiqlangan to'g'ri sozlamalar

- ✅ `<html dir="{{ $currentDirection ?? 'ltr' }}">` — RTL Arabic uchun to'g'ri
- ✅ `<link rel="canonical" href="{{ $canonicalUrl ?? url()->current() }}">` — canonical mavjud
- ✅ hreflang barcha enabled tillar uchun generatsiya qilinadi
- ✅ JSON-LD structured data (Article, SportsEvent, BroadcastEvent) — to'g'ri
- ✅ Sitemap index + 4 sub-sitemap (channels, matches, news, pages) — to'g'ri
- ✅ robots.txt — admin, api yo'llari bloklanadi — to'g'ri
- ✅ `<meta name="twitter:card">` — to'g'ri
- ✅ OG title, description, type — to'g'ri

---

### 2.3 FRONTEND / UI MUAMMOLARI

#### 🟡 MUAMMO 6: Player (HLS.js) ichidagi matnlar faqat inglizcha

`resources/views/components/player.blade.php` da HLS player Alpine.js komponenti mavjud. Player ichidagi xato va status xabarlar `{{ __('Loading stream...') }}` ko'rinishida PHP tarjima orqali o'tishi kerak. Agar ular JavaScript ichida hardcode qilingan bo'lsa, barcha tillarda inglizcha ko'rinadi.

**Tekshirish kerak:** Alpine.js `x-data` da quyidagi kalitlar PHP dan uzatilganmi:
```js
// To'g'ri:
x-data="player({ loadingText: '{{ __('Loading stream...') }}', ... })"
// Xato: JS ichida "Loading stream..." hardcode qilingan bo'lsa
```

**Bartaraf etish:** Barcha player status matlarini Blade orqali `x-data` ga uzating.

---

#### 🟡 MUAMMO 7: Flash xabarlari — faqat success ko'rsatiladi

`layouts/app.blade.php` da faqat `session('success')` ko'rsatiladi:

```blade
@if(session('success'))
    <div class="...">{{ session('success') }}</div>
@endif
```

`session('error')` va `session('warning')` ko'rsatilmaydi. Agar controller `->with('error', '...')` qaytarsa, foydalanuvchi uni ko'rmaydi.

**Bartaraf etish:** `app.blade.php` ga error va warning flash qo'shing:
```blade
@if(session('error'))
    <div class="bg-red-500/20 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl mb-4 max-w-7xl mx-auto">
        {{ session('error') }}
    </div>
@endif
@if(session('warning'))
    <div class="bg-yellow-500/20 border border-yellow-500/30 text-yellow-400 px-4 py-3 rounded-xl mb-4 max-w-7xl mx-auto">
        {{ session('warning') }}
    </div>
@endif
```

---

#### 🟡 MUAMMO 8: Rasm `alt` attributlari bo'sh

Bir qancha joylarda rasmlar bo'sh `alt=""` bilan berilgan:

```blade
<!-- channel/show.blade.php:127 -->
<img src="{{ $newsItem->image_url }}" alt="" ...>

<!-- channel/show.blade.php:202 -->
<img src="{{ $related->logo_url }}" alt="" ...>
```

SEO va accessibility uchun `alt` to'ldirish kerak.

**Bartaraf etish:**
```blade
alt="{{ $newsItem->translationFor($langId)?->title ?? $newsItem->id }}"
alt="{{ $related->name }}"
```

---

#### 🟡 MUAMMO 9: Pagination Tailwind stilsiz bo'lishi mumkin

Laravel pagination standart HTML ishlatadi. Agar `AppServiceProvider` da `Paginator::useBootstrapFive()` yoki `Paginator::defaultView('vendor/pagination/tailwind')` chaqirilmagan bo'lsa, pagination Tailwind CSS bilan mos bo'lmaydi.

**Tekshirish:**
```bash
grep -rn "Paginator\|pagination" app/Providers/
```

**Bartaraf etish:** `AppServiceProvider::boot()` ga qo'shing:
```php
use Illuminate\Pagination\Paginator;
Paginator::useTailwind();
```

---

### 2.4 BACKEND MUAMMOLARI

#### 🟡 MUAMMO 10: Yangilik mazmuni XSS himoyasiz renderlanyapti

```blade
<!-- pages/news/show.blade.php -->
{!! $tr->content !!}
```

Bosh qo'shtirnoqsiz `{!! !!}` operatori HTML ni xavflicha renderlaydi. Agar admin panel orqali kiritilgan yangilik mazmunida zararli `<script>` bo'lsa, foydalanuvchi brauzerida ishlaydi.

**Bartaraf etish (2 variant):**
1. Composer orqali HTML sanitizer o'rnating:
```bash
composer require mews/purifier
```
Keyin saqlashda tozalang:
```php
$validated['content'] = clean($request->input('content'));
```
2. Yoki faqat ishonchli adminlar kontent kiritishini ta'minlang va `{!! !!}` ni ishlatishda davom eting (hozirgi holat).

---

#### 🟡 MUAMMO 11: Stream health check — DB yozuvlari tozalanmaydi

`stream:health-check` har daqiqada ishlaydi va `streams` jadvaliga `latency_ms`, `response_code`, `last_checked_at` yozadi. Bu `streams` jadvalida yozuv soni o'smaydi (update), lekin agar kelajakda alohida log jadvali qo'shilsa, cleanup kerak bo'ladi. Hozircha OK.

---

#### 🔴 MUAMMO 12: Queue ishga tushirilmasa — queued job lar ishlamaydi

`composer.json` da `dev` scripti `php artisan queue:listen` ni ham ishga tushiradi. Lekin production serverda `queue:worker` jarayoni supervisor yoki systemd bilan ishlayaptiganini ta'minlash kerak.

**Bartaraf etish:** Production uchun supervisor konfiguratsiyasi:
```ini
[program:sporttv-worker]
command=php /var/www/sporttv.pro/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
```

---

#### 🟡 MUAMMO 13: Mail driver — production uchun sozlanmagan

`.env` da `MAIL_MAILER=log` — barcha emaillar faqat log fayliga yoziladi, real yuborilmaydi.

**Bartaraf etish:** Production uchun `.env` ni yangilang:
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.yourprovider.com
MAIL_PORT=587
MAIL_USERNAME=your@email.com
MAIL_PASSWORD=yourpassword
MAIL_ENCRYPTION=tls
```

---

#### 🟡 MUAMMO 14: Cache driver — production uchun Redis tavsiya etiladi

Hozir `CACHE_STORE=database` va `SESSION_DRIVER=database`. Bu kichik traffic uchun ishlaydi, lekin katta load ostida DB ga ortiqcha yuk tushiradi.

**Bartaraf etish:**
```env
CACHE_STORE=redis
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

---

### 2.5 XAVFSIZLIK MUAMMOLARI

#### 🟢 Analytics throttle — mavjud

`/api/analytics/track` → `throttle:60,1` (daqiqada 60 so'rov) — to'g'ri ✓

#### 🟡 MUAMMO 15: Audit log yo'q

Admin harakatlari (ban, maqola o'chirish, foydalanuvchi yaratish) loglanmaydi. Kim qachon nima qilganini bilish imkoni yo'q.

**Bartaraf etish:** `spatie/laravel-activitylog` paketi o'rnating yoki sodda `admin_logs` jadvali yarating.

---

#### 🟡 MUAMMO 16: Ikki tizim o'rtasidagi ziddiyat

`users.is_admin` ustuni va `roles` tizimi paralel ishlaydi. `EnsureUserIsAdmin` middleware ikkalasini tekshiradi — bu yaxshi, lekin kelajakda `is_admin` ni faqat `roles` ga ko'chirish kerak.

---

## 3. ISHLAMAYDIGAN / KO'ZDAN QOCHGAN JOYLAR 🚫

| # | Muammo | Joyi | Vazminlik |
|---|--------|------|-----------|
| 1 | `public/images/og-default.jpg` fayli yo'q → OG rasm 404 | `layouts/app.blade.php:23` | 🔴 Muhim |
| 2 | Footer linklari (`Help Center`, `Privacy Policy`, `DMCA` va b.) `href="#"` — haqiqiy sahifalar yo'q | `footer.blade.php:55-90` | 🔴 Muhim |
| 3 | `ar.json` va `es.json` admin panel kalitlari tarjimasiz (228/235 ta) | `lang/ar.json`, `lang/es.json` | 🔴 Muhim |
| 4 | `en.json` da 3 ta kalitda yopuvchi `)` yo'q | `lang/en.json` | 🟡 O'rta |
| 5 | Flash `session('error')` va `session('warning')` ko'rsatilmaydi | `layouts/app.blade.php` | 🟡 O'rta |
| 6 | Bir qancha rasmda `alt=""` bo'sh | `channel/show.blade.php` | 🟡 O'rta |
| 7 | `public/images/` papkasi umuman yo'q | `public/` | 🔴 Muhim |
| 8 | Mail driver `log` — email yuborilmaydi (production) | `.env` | 🟡 O'rta |
| 9 | Cache/Session DB da — Redis ga o'tish kerak (production) | `.env` | 🟡 O'rta |
| 10 | Queue worker production da ishlash kafolati yo'q | Deploy | 🟡 O'rta |
| 11 | Pagination Tailwind stilsiz bo'lishi mumkin | `AppServiceProvider` | 🟡 O'rta |
| 12 | Audit log yo'q | Admin controllers | 🟡 O'rta |
| 13 | Yangilik kontenti HTML sanitizatsiya yo'q | `news/show.blade.php` | 🟡 O'rta |
| 14 | Test coverage minimal (2 ta test) | `tests/` | 🟡 O'rta |
| 15 | `TinyMCE` API key sozlanmagan | `.env.example` | 🟡 O'rta |

---

## 4. BARTARAF ETISH TARTIBI (PRIORITET BO'YICHA)

### 🔴 Darhol hal qiling

**1. og-default.jpg yarating:**
```bash
mkdir -p public/images
# 1200×630 px logo/banner rasmini public/images/og-default.jpg ga joylashtiring
```

**2. ar.json va es.json ni to'ldiring:**
`ar.json` uchun uz.json va ru.json ni namuna qilib olib, barcha untranslated kalitlarni Arab tiliga tarjima qiling. Alohida vaqt talab qilsa, DeepL yoki Google Translate API ishlatib batch tarjima qiling.

**3. en.json da qavslarni to'ldiring:**
```json
// Uchta kalitni tuzating:
"RTL (Right to Left)": "RTL (Right to Left)",
"LTR (Left to Right)": "LTR (Left to Right)",
"Icon (FA class, e.g. fa-futbol)": "Icon (FA class, e.g. fa-futbol)"
```

**4. Footer linklari uchun sahifalar yarating:**
```bash
# routes/web.php ga:
Route::prefix('{locale}')->middleware([SetLocale::class])->group(function() {
    Route::get('/privacy', fn() => view('pages.static.privacy'))->name('privacy');
    Route::get('/terms', fn() => view('pages.static.terms'))->name('terms');
    Route::get('/dmca', fn() => view('pages.static.dmca'))->name('dmca');
    Route::get('/contact', fn() => view('pages.static.contact'))->name('contact');
});
```

### 🟡 Tez orada hal qiling

**5. Flash xabarlari qo'shing (`layouts/app.blade.php`):**
```blade
@if(session('error'))
<div class="fixed top-4 right-4 z-50 bg-red-500/90 text-white px-6 py-3 rounded-xl shadow-lg">
    {{ session('error') }}
</div>
@endif
```

**6. Pagination Tailwind sozlang (`AppServiceProvider::boot()`):**
```php
\Illuminate\Pagination\Paginator::useTailwind();
```

**7. Yangilik rasm `alt` larini to'ldiring:**
```blade
{{-- channel/show.blade.php:127 --}}
alt="{{ $newsItem->translationFor($langId)?->title ?? '' }}"
```

**8. XSS himoyasi (Mews Purifier):**
```bash
composer require mews/purifier
```
Admin NewsController `store()` va `update()` da:
```php
$validated['content'] = clean($request->input('content'));
```

---

## 5. TIL FAYLLARI QIYOSIY TAHLILI

| Kalit guruhi | EN | UZ | RU | AR | ES |
|---|---|---|---|---|---|
| Umumiy UI | ✅ (344) | ✅ (+45 qo'shimcha) | ✅ (386) | ✅ uchun ommaviy | ✅ uchun ommaviy |
| SEO strings | ⚠️ (yo'q, fallback ok) | ✅ | ✅ | ⚠️ (yo'q, fallback ok) | ⚠️ (yo'q, fallback ok) |
| Sport nomlari | ⚠️ (yo'q, fallback ok) | ✅ | ✅ | ✅ (tarjima bor) | ✅ (tarjima bor) |
| Admin panel | ✅ | ✅ | ✅ | 🔴 228 ta inglizcha | 🔴 235 ta inglizcha |
| Qavs muammosi | 🔴 3 kalit | ✅ | ✅ | 🔴 (meros qolgan) | 🔴 (meros qolgan) |

---

## 6. SEO TEKSHIRUVI — BATAFSIL

| Element | Holat | Izoh |
|---|---|---|
| `<title>` | ✅ | `SeoService::meta()` orqali, `\| SPORTTV.PRO` suffiksi bor |
| `<meta name="description">` | ✅ | Barcha sahifalarda to'g'ri |
| `<link rel="canonical">` | ✅ | `app.blade.php:56` da mavjud |
| hreflang (x-default yo'q) | ⚠️ | `x-default` hreflang yo'q — tavsiya: `<link rel="alternate" hreflang="x-default" href="/en/...">` |
| OG title/description | ✅ | Mavjud |
| OG image | 🔴 | `og-default.jpg` fayli yo'q! |
| Twitter Card | ✅ | `summary_large_image` rasm borligi bo'yicha |
| JSON-LD Article | ✅ | `news/show.blade.php` da to'g'ri |
| JSON-LD SportsEvent | ✅ | `match/show.blade.php` da to'g'ri |
| JSON-LD BroadcastEvent | ✅ | `channel/show.blade.php` da to'g'ri |
| Sitemap index | ✅ | 4 sub-sitemap + index |
| Sitemap hreflang | ✅ | `<xhtml:link>` alternates mavjud |
| robots.txt | ✅ | Admin va API bloklanadi |
| Rasmlar `alt` | ⚠️ | Ba'zi joylarda bo'sh `alt=""` |
| `<html lang="">` | ✅ | Joriy locale bilan |
| `<html dir="">` | ✅ | RTL Arabic uchun to'g'ri |
| Page Speed (cache) | ✅ | Aggressive caching bor |
| Canonical (404 sahifa) | ⚠️ | Error sahifalarda canonical yo'q |

---

## 7. XULOSA

**Umumiy baho: 7.5/10** — Poydevor mustahkam, arxitektura professional darajada.

**Kuchli tomonlar:** Multi-language routing, HLS proxy, Ad tizimi, Stream monitoring, SEO strukturasi.

**Asosiy muammolar (3 ta, darhol hal qilinishi shart):**
1. 🔴 `public/images/og-default.jpg` yo'q → barcha OG rasmlar 404
2. 🔴 `ar.json` + `es.json` admin panel qismi tarjimasiz (228–235 kalit inglizcha)
3. 🔴 Footer linklari (`Privacy Policy`, `DMCA`, `Contact Us`) `href="#"` — ishlamaydi

Ushbu 3 ta muammoni hal qilgandan so'ng loyiha production uchun tayyor bo'ladi.
