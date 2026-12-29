# Bajarilgan ishlar — 2026-12-29

Audit: [WEBSITE_AUDIT.md](WEBSITE_AUDIT.md) · SEO: [SEO_IMPLEMENTATION.md](SEO_IMPLEMENTATION.md) ·
AI qidiruv: [AI_SEARCH_OPTIMIZATION.md](AI_SEARCH_OPTIMIZATION.md) · Tezlik: [PERFORMANCE_REPORT.md](PERFORMANCE_REPORT.md)

Migratsiya yo'q. Kirish, ruxsatlar va biznes mantiqi o'zgarmagan. Serverga hech narsa joylanmagan.

## O'zgargan fayllar (`backend/` ichida)

| Qism | Fayllar |
|---|---|
| Meta, canonical, noindex | `SeoService`, `Live/News/Match/Channel/CategoryController` |
| Sitemap | `SitemapController` |
| JSON-LD | `pages/{home,match,news,channel,standings,team}`, `components/breadcrumbs` |
| Ijtimoiy tarmoq kartasi, tasdiqlash, analitika | `layouts/app`, `components/analytics`, `config/services`, `.env*.example` |
| Logo va ikonkalar | `Support/LogoUrl`, `components/logo`, `public/favicon.ico`, `public/images/*` |
| Shrift, kontrast, fokus | `resources/css/app.css`, `package.json`, `layouts/admin` |
| Jonli hisoblar | `components/live-scoreboard`, `resources/js/live-scoreboard.js` |
| Qulaylik | header, til tanlash, sahifalash, jadval, yordam sahifasi, sarlavhalar |
| Server | `docker/nginx/default.conf` |
| Xavfsizlik | `composer.lock`: 4 paket yangilandi |

Yangi npm paketlar ikkita: `@fontsource-variable/inter`, `@fortawesome/fontawesome-free`.
Ular tashqi serverlardan yuklanadigan fayllarning o'rnini bosdi.

## Tekshiruvlar

| Tekshiruv | Natija |
|---|---|
| Testlar, SQLite | 784 o'tdi, 1 o'tkazildi |
| Testlar, Postgres 16 | 784 o'tdi, 1 o'tkazildi |
| Mutatsiya: tuzatish olib tashlanganda test qulaydimi | 31 tadan 31 tasida quladi |
| `npm run build`, Pint, `composer audit` | toza |
| Crawler, 3312 sahifa | siniq havola 0 |
| Lighthouse, 6 sahifa × 3 | hisobotda |
| axe, 15 sahifa × 3 ko'rinish | 0 buzilish |

O'tkazilgan 1 test haqiqiy DNS talab qiladi, sinov muhitida DNS yo'q.

O'zgargan eski testlar:
- `HomePageLayoutTest` — yaqin o'yinni faqat JavaScript chizishini talab qilardi. Endi har
  o'yin aynan bir marta chiqishini va katta kartadagisi takrorlanmasligini tekshiradi.
- `LogoAndTeamIdentityTest` — logo manzili kichraytirilgan ko'rinishda kutiladi.

**Tekshirilmagan:** Google Rich Results Test, Telegram/Facebook'da havola ko'rinishi, Search
Console, INP (hammasiga ommaviy domen kerak); ekran o'quvchi bilan qo'lda sinov; Safari va Firefox.

## Sizdan kerak

1. Domen va HTTPS, so'ng `.env` dagi tasdiqlash va analitika kalitlari (`SEO_IMPLEMENTATION.md`).
2. Yevropadan tashrif kutilsa, analitika yoqishdan oldin rozilik oynasi.
3. Ishga tushirishdan oldin namuna yangiliklarni o'chirish.
4. Efir huquqi noaniq kanallar bo'yicha qaror: qidiruvdan chiqarilish xavfi SEO'dan kattaroq.

## Ataylab qilinmagan

- **npm'dagi 2 ta o'rtacha zaiflik:** faqat yig'ish vositasida, brauzerga bormaydi; `--force` dizayn vositasini buzishi mumkin.
- **CSP bloklash rejimi:** hozir faqat kuzatadi, reklama kodlari aniqlanmasdan yoqilsa ular ishlamaydi.
- llms.txt, FAQPage, Local SEO, 301 xaritasi: sabablari audit va AI hujjatlarida.
