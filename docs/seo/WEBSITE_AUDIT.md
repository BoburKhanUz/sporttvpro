# Texnik audit — 2026-12-29

Kodga tegilmasdan oldin o'tkazilgan. Sayt production rejimiga yaqin nusxada
(nginx + PHP-FPM + OPcache, `docker/nginx` sozlamasi, Postgres 16, namuna baza)
ko'tarilib o'lchangan. **Ommaviy domen hali yo'q**, shuning uchun haqiqiy
tashrifchi (CrUX) ma'lumoti, Search Console va indekslanish holati tekshirilmagan.

| Usul | Qamrov |
|---|---|
| O'z crawler'imiz | 2237 sahifa (sitemap'dagi hammasi) va 2598 ichki havola |
| Lighthouse, mobil | 6 sahifa turi, har biri 1 marta |
| axe-core (WCAG 2.0–2.2 A/AA) | 15 sahifa × `uz` 390px, `ar` 390px, `uz` 1280px |
| `composer audit`, `npm audit` | hamma paket |

## Loyiha

Laravel 12 (PHP 8.2+), Blade'da serverda render, Alpine.js, Tailwind v4, Vite.
Postgres 16, Redis, Docker + nginx, Cloudflare orqasida. Barcha ommaviy sahifa
`/{locale}/…` ostida (en, uz, ru, es, ar). JavaScript'siz ham matn HTML'da bor.

## Yaxshi holatda (o'zgartirilmaydi)

- Sitemap'dagi hamma URL 200, bitta ham siniq ichki havola yoki yetim sahifa yo'q.
- Har sahifada bitta H1, o'ziga xos title, canonical, to'liq hreflang va `x-default`.
- Yangilik slug'i noto'g'ri bo'lsa 301; 404 sahifasi haqiqiy 404 va `noindex`.
- robots.txt admin, API va oqim proksisini yopadi.
- X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, HSTS bor. `.env` 403.
- CLS 0–0,001; rasmlarda `alt` bor; gorizontal siljish yo'q.

## Muammolar

**Critical: topilmadi.**

| # | Daraja | Muammo | Fayllar | Yechim | Kutilgan ta'sir |
|---|---|---|---|---|---|
| 1 | High | O'yin sahifalarining (855 URL) `SportsEvent` belgisi noto'g'ri: joyi "bizning sayt", tashkilotchisi "SPORTTV.PRO", o'yin "onlayn". Google qoidasiga zid | `pages/match/show` | Haqiqiy stadion, mezbon/mehmon; tashkilotchi olib tashlanadi | Jarima xavfi yo'qoladi |
| 2 | High | O'yin title/description'i oqim bo'lmasa ham "jonli translyatsiya" va'da qiladi | `MatchController` | Oqim bor-yo'qligiga qarab ikki xil matn | Aldangan tashrifchi va tez chiqib ketish kamayadi |
| 3 | High | Kanal sahifalarida (275 URL) `BroadcastEvent`: sanasi yo'q, "HD" tasdiqlanmagan; description ham "HD" deydi | `pages/channel/show`, `ChannelController` | Olib tashlab, o'rniga breadcrumb | Yaroqsiz belgi yo'qoladi |
| 4 | High | PHP paketlarida yuqori darajali zaifliklar (email-validator, html5 va b.) | `composer.lock` | Shu paketlarni patch versiyaga ko'tarish | Ma'lum zaifliklar yopiladi; CI ham shunda yiqilardi |
| 5 | High | Matn kontrasti past: 1483 element, 2,4–4,2 (kerak 4,5) | ommaviy view'lar | `slate-500/600/700` matnini bir pog'ona ochartirish | WCAG 1.4.3 |
| 6 | High | `favicon.ico` 0 bayt | `public/` | Mavjud kubok belgisidan ikonka to'plami | Qidiruv natijasi va yorliqda belgi |
| 7 | Medium | Sahifalashda `?page=2` canonical'i 1-sahifaga qaraydi; `?page=99` bo'sh sahifani 200 bilan beradi | `LiveController`, `NewsController` | O'z canonical'i; chegaradan tashqarisi 404 | Eski maqolalar topiladi |
| 8 | Medium | Kontentsiz sport sahifalari (`/category/swimming` …) indeksga ochiq, sitemap'da ham bor | kontrollerlar, `SitemapController` | `noindex` va sitemap'dan chiqarish | Bo'sh sahifalar kamayadi |
| 9 | Medium | Jadvalda bor, o'yini yo'q 233 jamoa sitemap'da yo'q; indeks `lastmod` doim "bugun" | `SitemapController` | Qo'shish; yolg'on sanani olib tashlash | To'liqroq qamrov |
| 10 | Medium | `BreadcrumbList` yo'q; tashkilot logosi o'rnida 1200×630 banner; `sameAs` yo'q | view'lar | Umumiy breadcrumb komponenti, kvadrat logo | Aniq brend va iyerarxiya |
| 11 | Medium | `og:locale` noto'g'ri formatda; jamoa/kanal logosi 1200×630 deb e'lon qilingan; standart rasmda Twitter kartasi kichik | `SeoService`, `layouts/app` | Tuzatish | To'g'ri ijtimoiy ko'rinish |
| 12 | Medium | 16–80px logolar 500px'da yuklanadi: jadval sahifasi 2070 KiB | `Team`, `SportMatch` | ESPN'ning o'z kichraytirgichi | Sahifa ancha yengillashadi |
| 13 | Medium | Shrift va ikonkalar Google/cdnjs'dan, render'ni to'xtatadi (taxminan 0,8–1,2 s) | `layouts/app` | O'z serverimizdan | LCP va maxfiylik |
| 14 | Medium | Nginx `webp` ni keshlamaydi, statik faylda xavfsizlik sarlavhasi yo'q, versiyani oshkor qiladi | `docker/nginx` | Tuzatish | Takroriy tashrif tez |
| 15 | Medium | GA4/GTM va Google/Bing tasdiqlash uchun joy yo'q | `config/services`, `layouts/app` | `.env` orqali, bo'sh bo'lsa chiqmaydi | O'lchash imkoni |
| 16 | Medium | Nomsiz havolalar (sahifalash, uycha ikonkasi), klaviatura yetmaydigan jadval, "kontentga o'tish" yo'q, FAQ tugmasida holat yo'q | view'lar | Tuzatish | WCAG 2.1.1, 2.4.1, 2.4.4 |
| 17 | Low | Sarlavha tartibi sakraydi (h1→h3), ko'p nuqtada | view'lar | Tartiblash | Tuzilma |
| 18 | Low | Ba'zi title'lar 65 belgidan uzun | `lang/*` | Brend qo'shimchasini uzun title'da tushirish | Kesilmaydi |
| 19 | Low | npm: 2 ta moderate, faqat build vositasida | — | Kutiladi: tuzatish yo'li buzuvchi yangilanish | Brauzerga bormaydi |

## Tegishli emas

- **Local SEO, Product schema, to'lov:** sayt do'kon ham, jismoniy joy ham emas.
- **FAQPage schema:** savol-javob bor, lekin Google bu natijani faqat davlat va tibbiyot saytlariga ko'rsatadi.
- **llms.txt:** qidiruv tizimlari ishlatishi tasdiqlanmagan; matn shundoq ham HTML'da ochiq.
- **301 xaritasi:** sayt hali ochilmagan, eski URL yo'q.

## Reja

1. **High:** 1–6. 2. **Medium:** 7–16. 3. **Low:** 17–18. 4. Qayta o'lchash va hujjat.

## Natija: oldin va keyin

Bir xil baza va bir xil vositalar bilan ikki nusxa yonma-yon o'lchangan. 1–18 bandlar
tuzatildi, 19-band ataylab qoldirildi.

| Ko'rsatkich | Oldin | Keyin |
|---|---|---|
| Crawler tekshirgan sahifalar | 2237 | 3312 (jadvaldagi jamoalar qo'shildi) |
| Siniq ichki havola | 0 | 0 |
| Sitemap'dagi xato yoki yetim sahifa | 75\* | 0 |
| Boshqa sahifaga qaragan canonical | 3 | 0 |
| Sarlavha tartibi sakraydigan sahifa | 1172 | 0 |
| 65 belgidan uzun title | 637 | 66 (uzun nomlar; sayt nomi allaqachon tushirilgan) |
| `@context` buzilgan jadval sahifasi | 90 | 0 |
| axe: buzilgan qoidalar | 6 | 0 |
| PHP paketlaridagi ma'lum zaifliklar | bor | yo'q |

\* Audit paytidagi bazada o'chirilgan kanallar keshdagi sitemap'da qolgan edi; birinchi
o'tishda bunday sahifa yo'q edi. Ya'ni bu kod xatosi emas, sinov muhitining izi.

**Birinchi auditda o'tkazib yuborilgan, ish davomida topilgan:**

- 20\. *High* — jadval sahifalarida JSON-LD `@context` kaliti PHP kodga aylanib qolgan
  (Blade buyrug'i bilan nomdosh). Tuzatildi, endi hamma turda tekshiriladi.
- 21\. *Medium* — bosh sahifadagi jonli hisoblar faqat JavaScript bilan chizilardi. Endi HTML'da bor.

axe avtomatik tekshiruvi WCAG talablarining bir qismini qamraydi. Ekran o'quvchi bilan
qo'lda sinov o'tkazilmagan, shuning uchun "WCAG 2.2 AA ga to'liq mos" deb aytib bo'lmaydi.
