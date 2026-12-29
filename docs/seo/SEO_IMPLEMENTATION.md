# SEO: qanday ishlaydi

## Bitta nuqta — `SeoService::meta()`

Har bir ommaviy kontroller shu orqali o'tadi, `layouts/app.blade.php` esa natijani chizadi.

| Parametr | Vazifasi |
|---|---|
| `title` | Sayt nomi qo'shiladi; jami 65 belgidan oshsa sayt nomi tushib qoladi |
| `description` | 165 belgidan so'ng so'z chegarasida qirqiladi |
| `query` | Sahifani boshqasidan ajratadigan parametr (`page`, `date`). Faqat shular canonical'ga tushadi, `?utm_source=` tushmaydi |
| `noindex` | Sahifa ochiladi, lekin indeksga taklif qilinmaydi |

## Qaysi sahifa indeksga taklif qilinmaydi

- kontentsiz sport (`live`, `matches`, `news/sport`, `category`) — kontent paydo bo'lishi bilan o'zi ochiladi;
- bitta maqolali teg (maqolaning nusxasi);
- o'yinsiz kun (`/results?date=…`).

Oxirgi sahifadan keyingi `?page=` — 404. robots.txt'da bular **yopilmagan**: yopilsa,
qidiruv tizimi `noindex` ni o'qiy olmaydi.

## Tuzilmali ma'lumot (JSON-LD)

| Sahifa | Turi |
|---|---|
| Bosh sahifa | `WebSite`, `Organization` |
| O'yin | `SportsEvent`: mezbon, mehmon, vaqt, stadion (ma'lum bo'lsa) |
| Yangilik | `NewsArticle` |
| Jadval | `ItemList` |
| Jamoa | `SportsTeam` |
| Kanal, o'yin, jamoa, jadval, yangilik | `BreadcrumbList` — `<x-breadcrumbs>` ko'rinadigan yo'l bilan birga chiqaradi |

**Qoida: faqat bazada bor narsa yoziladi.** Baho, sharh, uydirma efir vaqti qo'shmang.

> ⚠️ Blade'da `'@context'` emas, `'@@context'` yozing. `@context` — Laravel buyrug'i:
> kalit PHP kodga aylanib qoladi, JSON esa "to'g'ri" ko'rinaveradi. Jadval
> sahifalari shu sababdan belgisiz turgan edi. Qo'riqchi: `SeoAuditFixesTest::schemas()`.

## Sozlash (`backend/.env`)

Hammasi bo'sh — sahifaga hech narsa qo'shilmaydi. Qiymatlarni faqat o'zingiz olasiz:

| Kalit | Qayerdan |
|---|---|
| `GOOGLE_SITE_VERIFICATION` | Search Console → HTML tag → `content` qiymati |
| `BING_SITE_VERIFICATION` | Bing Webmaster Tools → `msvalidate.01` qiymati |
| `GA4_MEASUREMENT_ID` | Google Analytics → Data streams, `G-…` |
| `GTM_CONTAINER_ID` | Tag Manager, `GTM-…`. Yozilsa GA4 qatori e'tiborga olinmaydi |
| `SOCIAL_TELEGRAM` va boshqalar | Rasmiy sahifalar; pastki qismda va `sameAs` da chiqadi |

O'zgartirgach: `php artisan config:clear` (serverda `config:cache`).

- Yevropadan tashrif bo'lsa GA4/GTM dan oldin **rozilik oynasi** kerak. U hali yo'q.
- Konversiya hodisalari sozlanmagan: avval nimani maqsad deb hisoblash aniqlanishi kerak.

## Domen ulangandan keyin

1. `APP_URL=https://…` (canonical va sitemap shundan olinadi).
2. Search Console va Bing'da saytni tasdiqlang, `/sitemap.xml` ni yuboring.
3. [Rich Results Test](https://search.google.com/test/rich-results) da bitta o'yin va bitta yangilikni tekshiring.
4. Havolani Telegram'da oching; eski ko'rinish qolsa `@WebpageBot`.

## Qilinmagan, sababi bilan

- **Local SEO, Product, Review** — sayt do'kon ham, manzilli joy ham emas.
- **Havola (backlink) sotib olish** — Google qoidasiga zid. Tayyorlik uchun rasmiy sahifalar va tashkilot belgisi yetarli.
- **Qisqa description'larni cho'zish** — "Latest sports news on SPORTTV.PRO" kabi 45 ta sahifada ma'no to'liq, sun'iy so'z qo'shilmadi.
