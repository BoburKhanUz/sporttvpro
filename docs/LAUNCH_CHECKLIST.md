# Ishga tushirish ro'yxati

Server o'rnatish: [DEPLOYMENT.md](DEPLOYMENT.md). Bu yerda qidiruv, previewlar va kuzatuv.

## Ochishdan oldin

- [ ] Efir huquqi bo'yicha qaror: [CONTENT_RIGHTS.md](CONTENT_RIGHTS.md)
- [ ] Namuna 10 yangilik o'chirilgan
- [ ] `APP_URL=https://sporttv.pro`, `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `www` va `http` asosiy manzilga 301 bilan o'tadi
- [ ] `/.env` 403, `/admin` kirish sahifasiga o'tadi, yo'q sahifa 404
- [ ] `robots.txt` va `sitemap.xml` da manzillar `https://sporttv.pro` bilan
- [ ] Aloqa formasi xat yuboradi (DMCA shikoyatlari shu orqali keladi)
- [ ] Cloudflare: AI Crawler policies "Allow" (Security → Settings)

## Google Search Console

1. Domain turidagi xususiyat qo'shib, DNS TXT orqali tasdiqlang (yoki `.env` da `GOOGLE_SITE_VERIFICATION`).
2. Sitemaps → `https://sporttv.pro/sitemap.xml`.
3. URL Inspection → Live test: bosh sahifa, o'yin, jadval, jamoa, maqola, kanal.
4. [Rich Results Test](https://search.google.com/test/rich-results): shu sahifalar. **Hali o'tkazilmagan**, ommaviy manzil kerak.
   Belgilar schema.org validatorida toza, lekin bu Google natijasi o'rnini bosmaydi. SportsEvent'da manzil
   to'liq emas ogohlantirishi chiqishi mumkin: bazada faqat stadion nomi bor.
5. 2–4 hafta o'tib: Pages (indekslanmaganlar sababi), Core Web Vitals, Manual actions.

## Bing Webmaster Tools

1. "Import from Google Search Console" yoki `BING_SITE_VERIFICATION`.
2. Sitemap yuborish, URL Inspection bilan 3–4 sahifani tekshirish.

## Previewlar

Botlar nomi bilan so'ralganda sahifa ochiladi, sarlavha va rasm sahifaning boshida, standart rasm 1200×630.
Haqiqiy ko'rinishi faqat domen bilan tekshiriladi:

| Tarmoq | Qanday |
|---|---|
| Telegram | Havolani "Saved Messages" ga yuboring; keshni [@WebpageBot](https://t.me/WebpageBot) yangilaydi |
| Facebook, WhatsApp | [Sharing Debugger](https://developers.facebook.com/tools/debug/) → Scrape Again; WhatsApp'da o'zingizga yuboring |
| X | Havolani qoralama postga qo'ying |

Har birida: bosh sahifa, bitta o'yin, bitta maqola, bitta arabcha sahifa.

## Google News va Discover

**News sitemap ataylab qo'shilmagan.** U oxirgi 2 kunlik o'z maqolalari uchun; bizda yangiliklar tarjima.
Original material muntazam chiqa boshlagach qo'shiladi.

Discover uchun alohida belgi shart emas, indekslanish yetarli, lekin chiqish kafolati yo'q. Katta rasmga ruxsat
(`max-image-preview:large`) bor. Maqola rasmi kamida 1200 px bo'lsin: RSS rasmlari ko'pincha kichik.

## Kuzatuv

| Nima | Buyruq | Qachon |
|---|---|---|
| Haqiqiy tezlik (LCP, INP, CLS) | `php artisan vitals:report` | haftada bir |
| CSP yig'gan domenlar | `php artisan csp:report` | reklama ulangach 1–2 hafta |
| Oqimlar | `php artisan stream:health-check` | avtomatik ishlaydi |

`vitals:report` p75 ni ko'rsatadi: har to'rt tashrifdan uchtasi shundan tez. Yaxshi chegaralar: LCP 2,5 s, INP 200 ms,
CLS 0,1. O'lchov soni kam bo'lsa (yuzdan past) xulosa chiqarmang. Safari va Firefox'ning eski versiyalari INP bermaydi.

## CSP ni yoqish tartibi

Namuna `.env` da kuzatuv yoqilgan: hech narsa to'silmaydi, faqat yig'iladi.

1. Reklama va analitikani ulang, 1–2 hafta kuting.
2. `csp:report` dagi **tanish** domenlarni `CSP_EXTRA_SCRIPT_SRC`, `CSP_EXTRA_FRAME_SRC` va hokazoga yozing. Hisobotni istalgan kishi
   yuborishi mumkin, notanish domenni qo'shmang.
3. Yangi domen chiqmay qolgach `CSP_REPORT_ONLY=false`, bir necha kundan keyin `CSP_STRICT=true`.

Shundan keyin ham `'unsafe-inline'` qoladi, ya'ni CSP sahifa ichiga kiritilgan skriptni to'xtatmaydi, faqat begona domenni.
