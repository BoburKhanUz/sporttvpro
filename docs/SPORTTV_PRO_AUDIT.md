# SPORTTV.PRO — to'liq audit

2026-12-29 · SEO, AI qidiruv, tezlik, qulaylik, xavfsizlik, huquqlar va ishga tushirish bitta hujjatda.

**Sayt hali ommaviy domenda emas.** O'lchovlar sinov kompyuteridagi production'ga yaqin nusxada olingan. Google'dagi o'rin,
indekslanish va haqiqiy tashrifchilar tezligi noma'lum, bu hujjat ularni va'da qilmaydi.

1. [Xulosa](#1-xulosa)
2. [Sizdan kerak bo'lgan qarorlar](#2-sizdan-kerak-bolgan-qarorlar)
3. [Topilgan muammolar](#3-topilgan-muammolar)
4. [Efir va kontent huquqlari](#4-efir-va-kontent-huquqlari)
5. [AI qidiruv](#5-ai-qidiruv)
6. [Tezlik](#6-tezlik)
7. [Xavfsizlik](#7-xavfsizlik)
8. [Tekshiruvlar](#8-tekshiruvlar)
9. [Ishga tushirish ro'yxati](#9-ishga-tushirish-royxati)
10. [Dasturchi uchun: SEO qanday ishlaydi](#10-dasturchi-uchun-seo-qanday-ishlaydi)

## 1. Xulosa

Audit 21 ta muammo topdi: Critical yo'q, 7 tasi High. 20 tasi tuzatildi, bittasi ataylab qoldirildi. Texnik tomondan sayt
tayyor. Ishga tushirishga to'siq kodda emas: **efir huquqlari va original kontent yo'qligi.**

| Yo'nalish | Holat | Ochiq qolgani |
|---|---|---|
| Texnik SEO, 5 til | Tuzatildi, hreflang 3305 sahifada xatosiz | Search Console (domen kerak) |
| AI qidiruv | Botlar ruxsat oladi, matn to'liq o'qiladi | Original maqola, muallif, "Biz haqimizda" |
| Tezlik | LCP 1,65–1,80 → 0,61–0,91 s | INP: haqiqiy tashrifchi kerak |
| Qulaylik | Avtomatik tekshiruvda 0 buzilish | Ekran o'quvchi bilan qo'lda sinov |
| Xavfsizlik | Zaif PHP paketlar yangilandi | CSP hali faqat kuzatadi |
| Analitika | Joyi tayyor | Kalitlar, rozilik oynasi, konversiyalar |
| Ijtimoiy tarmoqlar | Sarlavha va rasm hamma sahifada | Haqiqiy ko'rinish (domen kerak) |
| Efir huquqlari | **Hal qilinmagan** | 40 kanaldan birortasiga yozma ruxsat yo'q |

| Ko'rsatkich | Oldin | Keyin |
|---|---|---|
| Bosh sahifa / jadval hajmi | 1385 / 2069 KiB | 535 / 488 KiB |
| Asosiy JavaScript (siqilgan) | 43 KB | 20 KB |
| Lighthouse Accessibility | 88–95 | 100 |
| Sarlavha tartibi buzilgan sahifa | 1172 | 0 |
| Ma'lum zaifligi bor PHP paketlar | 4 | 0 |

## 2. Sizdan kerak bo'lgan qarorlar

**Ishga tushirishdan oldin**
1. Huquqi noaniq kanallarni o'chirish yoki ruxsat olish. Eng katta xavf shu.
2. Namuna 10 yangilikni o'chirish.
3. Domen, HTTPS va `APP_URL`.

**Keyin**
1. Google va Bing'da tasdiqlash, sitemap yuborish.
2. Yevropadan tashrif bo'lsa, analitikadan oldin rozilik oynasi.
3. O'z maqolalaringiz, haqiqiy muallif ismi va "Biz haqimizda" sahifasi.
4. Yig'ilgan domenlarga qarab CSP ni majburiy qilish.
5. Taxminan bir oydan keyin haqiqiy LCP, INP va indekslanishni ko'rish.

## 3. Topilgan muammolar

Jadval kodga tegilmasdan oldingi holatni ko'rsatadi. 1–18, 20 va 21 tuzatildi, 19 ataylab qoldirildi.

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

Ish davomida qo'shimcha topilgan:

| # | Daraja | Muammo | Holat |
|---|---|---|---|
| 20 | High | Jadval sahifalarida JSON-LD `@context` kaliti PHP kodga aylanib qolgan | Tuzatildi |
| 21 | Medium | Bosh sahifadagi jonli hisoblar faqat JavaScript bilan chizilardi | Tuzatildi, HTML'da bor |

Ikkinchi bosqichda yana tuzatildi:
- CSP kuzatuvi hech narsa yig'masdi.
- Maqola "yangilangan" sanasi matn o'zgarmasa ham yangilanardi.
- DMCA, shartlar va maxfiylik sahifalari har kuni "bugun yangilangan" deb chiqardi.
- Jamoa va ligalar sahifalararo bog'lanmagan edi.

### Oldindan yaxshi bo'lgani

- Sitemap'dagi hamma URL 200, bitta ham siniq ichki havola yoki yetim sahifa yo'q.
- Har sahifada bitta H1, o'ziga xos title, canonical, to'liq hreflang va `x-default`.
- Yangilik slug'i noto'g'ri bo'lsa 301; 404 sahifasi haqiqiy 404 va `noindex`.
- robots.txt admin, API va oqim proksisini yopadi.
- X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, HSTS bor. `.env` 403.
- CLS 0–0,001; rasmlarda `alt` bor; gorizontal siljish yo'q.

### Ataylab qilinmagan

| Nima | Nega |
|---|---|
| Local SEO, Product, Review | Do'kon ham, manzilli joy ham emas |
| FAQPage | Google bu natijani faqat davlat va tibbiyot saytlariga ko'rsatadi |
| VideoObject, Person, llms.txt | Sababi 5-bo'limda |
| News sitemap | Yangiliklar original emas, 9-bo'limda |
| 301 xaritasi | Sayt ochilmagan, eski manzil yo'q |
| Havola sotib olish | Google qoidasiga zid |
| npm'dagi 2 ta o'rtacha zaiflik | Faqat yig'ish vositasida; majburiy yangilash uni buzishi mumkin |

## 4. Efir va kontent huquqlari

Texnik holat bayoni, **yuridik xulosa emas**. Ishga tushirishdan oldin mualliflik huquqi bo'yicha yurist bilan gaplashing.

### Asosiy xavf: TV kanallar

40 ta faol kanal. Oqimlari ochiq internetda bepul turadi, lekin **"bepul ochiladi" degani "o'z saytingizga joylash mumkin"
degani emas.** Repozitoriyda birorta kanaldan yozma ruxsat yo'q.

Ko'p oqim manzilining nomida platforma turibdi: `samsung`, `rakuten`, `vizio`, `lg`, `firetv`. Bu oqim o'sha platforma
uchun chiqarilganidan darak beradi; shartlarini tekshirmaganman.

| Guruh | Kanallar | Tavsiya |
|---|---|---|
| Yuqori xavf | UFC, WWE Superstar Central, beIN SPORTS XTRA, PFL MMA, GLORY Kickboxing, Tennis Channel, PGA TOUR, Real Madrid TV | Ruxsat bo'lmaguncha o'chirish |
| O'rta xavf | Qolgan tijorat kanallari (FloHockey, FUEL TV, MMA-TV, Red Bull TV, Eurovision Sport va boshqalar) | Egasiga yozib ruxsat so'rash |
| Hududiy | Jordan Sport, TVR Sport, TyC Sports | Efir ko'pincha faqat o'z davlati uchun; shartini tekshirish |

Guruhlash brendning ma'lumligiga qarab qilingan taxmin, huquqiy baho emas. Kanalni admin panelda "faol emas" qilish yetarli:
sahifasi 404 bo'ladi va sitemap'dan chiqadi.

### Boshqa xavflar

| Nima | Holat | Xavf |
|---|---|---|
| Oqim proksisi | Hozir hamma oqim brauzerga to'g'ridan-to'g'ri; proksi zaxira | Proksi ishlaganda video **bizning serverdan** o'tadi, bu "faqat havola beramiz" degan himoyani kuchsizlantiradi |
| DMCA matni | "Biz video saqlamaymiz, faqat ochiq oqimlarni ko'rsatamiz" deydi | Proksi haqida aytmaydi; yurist ko'rsin. 48 soatda javob berish va'da qilingan, buni bajaradigan odam kerak |
| Superliga YouTube efiri | Rasmiy kanalning YouTube pleyeri | Past: egasi joylashni o'zi o'chira oladi |
| Yangilik matni | RSS maqolalarining AI tarjimasi, manba havolasi bilan | Tarjima ham asl muallif huquqiga kiradi; manba ko'rsatish ruxsat o'rnini bosmaydi |
| Yangilik rasmlari | Manba serveridan to'g'ridan-to'g'ri | Agentlik rasmlari (Getty, AFP) bo'yicha da'vo kelishi mumkin |
| Klub va liga logolari | ESPN serveridan | Savdo belgisi; "rasmiy hamkor" taassurotini bermang |
| ESPN ma'lumotlari | Hujjatlashtirilmagan ochiq API | Istalgan kuni yopilishi mumkin; shartlarini tekshiring |

### SEO'ga ta'siri

Google haqiqiy DMCA so'rovi bo'yicha sahifani natijalardan olib tashlaydi, ko'p shikoyat butun saytning o'rniga ta'sir qilishi
mumkin. Reklama tarmoqlari va hosting ham shikoyat bilan xizmatni to'xtatishi mumkin.

### Bajariladigan ishlar

1. Yuqori xavfli kanallarni o'chirish yoki yozma ruxsat olish.
2. Har kanal uchun yozib borish: egasi, ruxsat turi, sana, xat nusxasi.
3. DMCA xatlarini o'qiydigan odam va manzil (`MAIL_CONTACT_ADDRESS`).
4. Yangiliklarni to'liq tarjima o'rniga qisqa xabar + o'z izohingiz + manba havolasi ko'rinishiga o'tkazish.
5. Shikoyat kelsa: avval kanal yoki maqolani o'chirish, keyin tekshirish.

## 5. AI qidiruv

**Birorta haqiqiy AI bot saytni hali ko'rmagan.** Hech bir tizim uni indekslashi yoki javobda ko'rsatishi kafolatlanmaydi.

Texnik to'siq topilmadi: hamma tekshirilgan bot ruxsat oladi va to'liq matnni o'qiydi. Jamoa va
ligalar o'zaro bog'lanmagan edi, tuzatildi. Asosiy cheklov texnik emas: **original kontent deyarli yo'q.**

### Botlar va robots.txt

robots.txt da bitta umumiy qoida (`User-agent: *`): sayt ochiq, `/admin`, `/api/`,
`/stream-proxy/` va `?sport=` yopiq. Bu cheklovlar qoldirildi.

| Bot | Vazifasi (egasining hujjati bo'yicha) | Ruxsat | Sahifa ochildi |
|---|---|---|---|
| OAI-SearchBot | ChatGPT **qidiruvida** ko'rsatish. Yopilsa qidiruv javoblarida chiqmaydi | bor | 7/7 |
| GPTBot | OpenAI modellarini **o'qitish**. Qidiruvga ta'siri yo'q | bor | 7/7 |
| ChatGPT-User | Foydalanuvchi so'raganda sahifani ochish; robots.txt qo'llanmasligi mumkin | bor | 7/7 |
| ClaudeBot | Claude modellarini o'qitish | bor | 7/7 |
| Claude-SearchBot / Claude-User | Claude qidiruvi / foydalanuvchi so'rovi | bor | 7/7 |
| PerplexityBot | Perplexity qidiruvi, o'qitish uchun emas | bor | 7/7 |
| Googlebot | Google Search, jumladan AI Overviews | bor | 7/7 |
| Google-Extended | Alohida bot emas, faqat robots.txt belgisi | bor | — |
| Bingbot | Bing qidiruvi | bor | 7/7 |

- "Sahifa ochildi": 7 xil sahifa shu bot nomi bilan so'ralgan, javob 200 va matn brauzerdagi bilan bir xil.
  Bu nom taqlidi, haqiqiy bot emas.
- **OAI-SearchBot va GPTBot mustaqil.** O'qitishga qarshi bo'lsangiz GPTBot va ClaudeBot'ni yopish
  mumkin, ChatGPT qidiruvi bundan zarar ko'rmaydi. Bu sizning qaroringiz, hozir ikkalasi ochiq.
- **Cloudflare robots.txt dan ustun.** Unda AI botlar uchun alohida sozlama bor (Security → Settings →
  AI Crawler and Agent access policies). Yangi domenda sukut "Allow", lekin ulangandan keyin tekshiring:
  u yerda bloklansa, robots.txt dagi ruxsat yordam bermaydi.

### Matn JavaScript'siz

12 sahifa JavaScript bilan va usiz solishtirildi. Hisob, jadval, tarkib, maqola, sana va havolalar
HTML'ning o'zida bor. Faqat JavaScript bilan chiqadigani: pleyer xabarlari va vaqtni mahalliy
soatga o'tkazish.

### Belgilar (JSON-LD), muallif va sanalar

schema.org validatorida: 0 xato, 0 ogohlantirish.

| Tur | Holat |
|---|---|
| Organization | Bosh sahifa va maqolalarda, bitta `@id` |
| NewsArticle | Muallif va noshir — SPORTTV.PRO (shaxs emas, chunki bazada muallif yo'q) |
| SportsEvent | Jamoalar, sana, turnir, bor bo'lsa stadion |
| SportsTeam, SportsOrganization | Jamoa va jadval sahifalari |
| Person | **Qo'shilmadi:** sportchi sahifalari ham, mualliflar ham yo'q |
| VideoObject | **Qo'shilmadi:** Google `thumbnailUrl` va `uploadDate` talab qiladi, 24/7 kanalda ular yo'q; uydirib bo'lmaydi |

Tuzatilgan:
- `dateModified` maqola matni o'zgarmasa ham yangilanardi (masalan, "tanlangan" belgisi qo'yilganda). Endi
  faqat o'sha tildagi matn o'zgarganda; sitemap'da ham.
- Muallif faqat ichki havola edi, endi nomi ham yozilgan.
- Tarjima maqolada asl manba (`isBasedOn`) ko'rsatiladi.
- Shartlar, maxfiylik va DMCA sahifalarida "Yangilangan" har kuni bugungi sanani chiqarardi. Endi haqiqiy sana.

### Jamoa va ligalar aloqasi

- Jamoaning o'yin, jadval va o'z sahifasidagi yozuvi hamma tilda bitta `@id` ga ega.
- O'yin → turnir jadvali, jamoa → liga (jadvalda haqiqatan bo'lsa) bog'landi.
- Turnir jadvalida jamoa nomi endi havola: tashrifchi ham, bot ham jamoa sahifasiga o'tadi.

### Indekslanish

3312 sahifa va sitemap: siniq havola yo'q, yetim sahifa yo'q. Hreflang 3305 sahifada xatosiz
(5 til o'zaro bog'langan, `x-default` — inglizcha). Bo'sh sahifalar `noindex`.

### llms.txt — qo'shilmadi

Google hujjati ochiq aytadi: Search, jumladan AI imkoniyatlari bu faylni ishlatmaydi. OpenAI va
Perplexity'ning o'z hujjatlarida shunday fayl bor, lekin botlari boshqa saytlarnikini o'qishi bot
sahifalarida aytilmagan (Anthropic'nikida ham). Tasdiq chiqsa, keyin qo'shish oson.

### Kontent bahosi

| Kontent | Baho |
|---|---|
| O'yin, natija, jadval | Foydali va aniq, lekin manbasi ochiq (ESPN), boshqalarda ham bor |
| 5 tildagi versiya | Texnik jihatdan to'liq; tarjima sifatini ona tilida so'zlashuvchi tekshirmagan |
| Yangiliklar | **Zaif:** boshqa saytlar xabarining tarjimasi. Google ko'p sonli, qiymat qo'shilmagan tarjimani spam deb hisoblashi mumkin |
| Namuna 10 maqola | Ishga tushirishdan oldin o'chirilsin |
| Ishonch | "Biz haqimizda", tahririyat va muallif ma'lumoti yo'q |

**Eng foydali qadamlar:** haftasiga bir nechta o'z maqolangiz (o'yin tahlili, O'zbekiston Superligasi),
haqiqiy muallif ismi va "Biz haqimizda" sahifasi.

### Haqiqiy tekshirish usullari (domen ochilgach)

1. **Server jurnali — eng ishonchli dalil.** `grep -E "OAI-SearchBot|GPTBot|ChatGPT-User|ClaudeBot|Claude-SearchBot|PerplexityBot|bingbot" access.log`.
   Nomni istalgan kishi yozishi mumkin, IP'ni rasmiy ro'yxat bilan solishtiring:
   `openai.com/searchbot.json`, `openai.com/gptbot.json`, `perplexity.ai/perplexitybot.json`.
2. **Tashqaridan ochilishi:** `curl -A "OAI-SearchBot" -I https://sporttv.pro/uz` → 200. 403 bo'lsa Cloudflare to'sgan.
3. **Google:** Search Console → URL Inspection → Live test; Rich Results Test.
4. **Bing:** Webmaster Tools → URL Inspection.
5. **Qo'lda so'rov.** Oyiga bir marta 10 ta bir xil savolni ChatGPT (qidiruv yoqilgan), Perplexity, Gemini va
   Copilot'ga bering, havola chiqqan-chiqmaganini yozib boring. Javoblar o'zgaruvchan, bitta sinov dalil emas.
6. **Tashriflar:** GA4 da manba bo'yicha `chatgpt.com`, `perplexity.ai`, `copilot.microsoft.com`, `gemini.google.com`.

robots.txt o'zgarsa, OpenAI va Perplexity uni 24 soatgacha hisobga oladi.

### Manbalar

[OpenAI](https://developers.openai.com/api/docs/bots) ·
[Anthropic](https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler) ·
[Perplexity](https://docs.perplexity.ai/docs/resources/perplexity-crawlers) ·
[Google AI](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) ·
[Google spam qoidalari](https://developers.google.com/search/docs/essentials/spam-policies) ·
[Google Video](https://developers.google.com/search/docs/appearance/structured-data/video) ·
[Cloudflare](https://developers.cloudflare.com/bots/additional-configurations/block-ai-bots/)

## 6. Tezlik

Lighthouse, mobil (sekin 4G va sekin protsessor taqlidi). Har sahifa 3 marta, mediana.
Eski va yangi nusxa navbatma-navbat, bitta kompyuterda, bir xil baza bilan.

| Sahifa | LCP oldin → keyin | TBT, ms | CLS keyin | Hajm, KiB | Performance | Accessibility |
|---|---|---|---|---|---|---|
| Bosh sahifa | 1,66 → **0,77 s** | 69 → 166 | 0,002 | 1385 → **553** | 99 → 98 | 94 → 100 |
| Jonli efir | 1,66 → **0,61 s** | 31 → 101 | 0 | 534 → 540 | 99 → 99 | 94 → 100 |
| O'yin | 1,80 → **0,77 s** | 52 → 112 | 0,002 | 1190 → **510** | 98 → 99 | 92 → 100 |
| Maqola | 1,65 → **0,62 s** | 55 → 156 | 0,001 | 498 → 502 | 99 → 98 | 95 → 100 |
| Kanal (UFC) | 1,65 → **0,83 s** | 72 → 168 | 0,004 | 3516 → 3530 | 99 → 98 | 88 → 100 |
| Turnir jadvali | 1,66 → **0,61 s** | 25 → 107 | 0 | 2069 → **509** | 99 → 99 | 94 → 100 |

SEO va Best Practices hamma sahifada 100 (oldin ham). Jadval 1-bosqich natijasi; 2-bosqichdan keyin
hajm yana kamaydi (bosh sahifa 535, o'yin 489, jadval 488 KiB).

### Maqsadlar

- **LCP ≤ 2,5 s va CLS ≤ 0,1:** laboratoriyada bajarildi. Server shu kompyuterning o'zida
  edi, haqiqiy serverda javob vaqti qo'shiladi.
- **INP ≤ 200 ms: haqiqiy tashrifchilarda hali noma'lum.** O'lchov tayyor, natija: `php artisan vitals:report`.
- **TBT oshgan, lekin sayt sekinlashmagan.** Isboti pastda.

### TBT nega oshgan

TBT faqat birinchi chizilishdan **keyingi** ishni sanaydi. Avval sahifa 1,65 s da chizilardi va JavaScript undan oldin
ulgurardi, hisobga kirmasdi. Endi 0,6–0,8 s da chiziladi, o'sha ish hisobga tushadi.

Isboti: yangi kodga faqat eski tashqi shrift havolalari qaytarildi. Chizilish yana ~1,65 s ga, TBT ham eski qiymatga
qaytdi (maqola 52–57 ms, jadval 25–28 ms). JavaScript ishining o'zi deyarli o'zgarmagan (bosh sahifa 149 → 138 ms).

### Ikkinchi bosqich

Ishlatilmaydigan `axios` olib tashlandi: asosiy JavaScript 43 → 20 KB (siqilgan). 5 martadan navbatma-navbat o'lchov, mediana:

| Sahifa | TBT, ms (tarqalishi) | LCP, s |
|---|---|---|
| Bosh sahifa | 124 (48–248) → 176 (46–187) | 0,77 → 0,77 |
| O'yin | 136 (128–190) → 31 (26–154) | 0,77 → 0,91 |

Farqlar o'lchov shovqini darajasida: regressiya ham, aniq tezlashish ham yo'q. Aniq foyda — yuklanadigan hajm.

### Nima qilindi

- Shrift va ikonkalar Google/cdnjs o'rniga o'z serverimizdan.
- Jamoa logolari ESPN kichraytirgichi orqali kerakli o'lchamda.
- Bosh sahifadagi hisoblar serverda chiziladi. Oraliq o'lchovda aynan shu joy LCP'ni 3,5 s,
  CLS'ni 0,115 qilib qo'ygan edi: qatorlarni JavaScript kech chizardi.
- Nginx: `/build/` 1 yil, boshqa rasmlar 30 kun keshlanadi (`webp`, `avif` ham).

### Qolgan

- **Kanal sahifasi 3,5 MB:** og'irligi tashqi yangilik rasmlaridan. Yechimi — rasmni o'zimizda
  saqlab kichraytirish; bu mualliflik huquqi va disk masalasi, alohida qaror kerak.
- **ESPN kichraytirgichi hujjatlashtirilmagan.** To'xtasa logolar chiqmay qoladi; qaytarish joyi bitta: `LogoUrl::at()`.
- Ikonka shrifti (157 KB) to'liq yuklanadi. Kesish mumkin, lekin admin yangi ikonka tanlasa ko'rinmay qoladi.

## 7. Xavfsizlik

- 4 ta PHP paket yangilandi, `composer audit` toza.
- `.env` va jurnallar tashqaridan yopiq (403), xato sahifasi ichki ma'lumot chiqarmaydi.
- Asosiy xavfsizlik sarlavhalari bor. HSTS kodda bor, faqat HTTPS bilan ishlaydi.
- **CSP majburiy emas.** Kod sukutida o'chiq, production `.env` namunasida kuzatuv rejimida: hech narsani to'smaydi,
  tashqi domenlarni yig'adi. Yoqish tartibi 9-bo'limda.

## 8. Tekshiruvlar

| Tekshiruv | Natija |
|---|---|
| Testlar, SQLite va Postgres 16 | har birida 797 o'tdi, 1 o'tkazildi (DNS kerak) |
| Mutatsiya: tuzatish olib tashlansa test qulaydimi | 1-bosqichda 31/31, 2-bosqichda 32/32 |
| Crawler | 3312 sahifa, 3673 ichki havola, siniq yoki yetim sahifa 0 |
| Rasmlar (1-bosqichda) | 666 sahifada 1225 ta noyob rasm, hammasi ochiladi |
| axe, 15 sahifa × 3 ko'rinish | 0 buzilish |
| JSON-LD, schema.org validatori | 0 xato, 0 ogohlantirish |
| Migratsiya | orqaga qaytarish sinalgan |
| Yig'ish, Pint, `composer audit` | toza |

**Tekshirilmagan:** Google Rich Results, Search Console, Bing, ijtimoiy tarmoqlardagi haqiqiy ko'rinish, haqiqiy INP, haqiqiy
AI botlar, ekran o'quvchi, Safari va Firefox. INP o'lchovining brauzer qismi qo'lda sinalgan, avtomatik testi yo'q.
axe WCAG talablarining bir qismini qamraydi, shuning uchun "WCAG 2.2 AA ga to'liq mos" deb bo'lmaydi.

## 9. Ishga tushirish ro'yxati

Server o'rnatish: [DEPLOYMENT.md](DEPLOYMENT.md).

### Ochishdan oldin

- [ ] Efir huquqi bo'yicha qaror: [4-bo'lim](#4-efir-va-kontent-huquqlari)
- [ ] Namuna 10 yangilik o'chirilgan
- [ ] `APP_URL=https://sporttv.pro`, `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `www` va `http` asosiy manzilga 301 bilan o'tadi
- [ ] `/.env` 403, `/admin` kirish sahifasiga o'tadi, yo'q sahifa 404
- [ ] `robots.txt` va `sitemap.xml` da manzillar `https://sporttv.pro` bilan
- [ ] Aloqa formasi xat yuboradi (DMCA shikoyatlari shu orqali keladi)
- [ ] Cloudflare: AI Crawler policies "Allow" (Security → Settings)

### Google Search Console

1. Domain turidagi xususiyat qo'shib, DNS TXT orqali tasdiqlang (yoki `.env` da `GOOGLE_SITE_VERIFICATION`).
2. Sitemaps → `https://sporttv.pro/sitemap.xml`.
3. URL Inspection → Live test: bosh sahifa, o'yin, jadval, jamoa, maqola, kanal.
4. [Rich Results Test](https://search.google.com/test/rich-results): shu sahifalar. **Hali o'tkazilmagan**, ommaviy manzil kerak.
   Belgilar schema.org validatorida toza, lekin bu Google natijasi o'rnini bosmaydi. SportsEvent'da manzil
   to'liq emas ogohlantirishi chiqishi mumkin: bazada faqat stadion nomi bor.
5. 2–4 hafta o'tib: Pages (indekslanmaganlar sababi), Core Web Vitals, Manual actions.

### Bing Webmaster Tools

1. "Import from Google Search Console" yoki `BING_SITE_VERIFICATION`.
2. Sitemap yuborish, URL Inspection bilan 3–4 sahifani tekshirish.

### Previewlar

Botlar nomi bilan so'ralganda sahifa ochiladi, sarlavha va rasm sahifaning boshida, standart rasm 1200×630.
Haqiqiy ko'rinishi faqat domen bilan tekshiriladi:

| Tarmoq | Qanday |
|---|---|
| Telegram | Havolani "Saved Messages" ga yuboring; keshni [@WebpageBot](https://t.me/WebpageBot) yangilaydi |
| Facebook, WhatsApp | [Sharing Debugger](https://developers.facebook.com/tools/debug/) → Scrape Again; WhatsApp'da o'zingizga yuboring |
| X | Havolani qoralama postga qo'ying |

Har birida: bosh sahifa, bitta o'yin, bitta maqola, bitta arabcha sahifa.

### Google News va Discover

**News sitemap ataylab qo'shilmagan.** U oxirgi 2 kunlik o'z maqolalari uchun; bizda yangiliklar tarjima.
Original material muntazam chiqa boshlagach qo'shiladi.

Discover uchun alohida belgi shart emas, indekslanish yetarli, lekin chiqish kafolati yo'q. Katta rasmga ruxsat
(`max-image-preview:large`) bor. Maqola rasmi kamida 1200 px bo'lsin: RSS rasmlari ko'pincha kichik.

### Kuzatuv

| Nima | Buyruq | Qachon |
|---|---|---|
| Haqiqiy tezlik (LCP, INP, CLS) | `php artisan vitals:report` | haftada bir |
| CSP yig'gan domenlar | `php artisan csp:report` | reklama ulangach 1–2 hafta |
| Oqimlar | `php artisan stream:health-check` | avtomatik ishlaydi |

`vitals:report` p75 ni ko'rsatadi: har to'rt tashrifdan uchtasi shundan tez. Yaxshi chegaralar: LCP 2,5 s, INP 200 ms,
CLS 0,1. O'lchov soni kam bo'lsa (yuzdan past) xulosa chiqarmang. Safari va Firefox'ning eski versiyalari INP bermaydi.

### CSP ni yoqish tartibi

Namuna `.env` da kuzatuv yoqilgan: hech narsa to'silmaydi, faqat yig'iladi.

1. Reklama va analitikani ulang, 1–2 hafta kuting.
2. `csp:report` dagi **tanish** domenlarni `CSP_EXTRA_SCRIPT_SRC`, `CSP_EXTRA_FRAME_SRC` va hokazoga yozing. Hisobotni istalgan kishi
   yuborishi mumkin, notanish domenni qo'shmang.
3. Yangi domen chiqmay qolgach `CSP_REPORT_ONLY=false`, bir necha kundan keyin `CSP_STRICT=true`.

Shundan keyin ham `'unsafe-inline'` qoladi, ya'ni CSP sahifa ichiga kiritilgan skriptni to'xtatmaydi, faqat begona domenni.

## 10. Dasturchi uchun: SEO qanday ishlaydi

### Bitta nuqta — `SeoService::meta()`

Har bir ommaviy kontroller shu orqali o'tadi, `layouts/app.blade.php` esa natijani chizadi.

| Parametr | Vazifasi |
|---|---|
| `title` | Sayt nomi qo'shiladi; jami 65 belgidan oshsa sayt nomi tushib qoladi |
| `description` | 165 belgidan so'ng so'z chegarasida qirqiladi |
| `query` | Sahifani boshqasidan ajratadigan parametr (`page`, `date`). Faqat shular canonical'ga tushadi, `?utm_source=` tushmaydi |
| `noindex` | Sahifa ochiladi, lekin indeksga taklif qilinmaydi |

### Qaysi sahifa indeksga taklif qilinmaydi

- kontentsiz sport (`live`, `matches`, `news/sport`, `category`) — kontent paydo bo'lishi bilan o'zi ochiladi;
- bitta maqolali teg (maqolaning nusxasi);
- o'yinsiz kun (`/results?date=…`).

Oxirgi sahifadan keyingi `?page=` — 404. robots.txt'da bular **yopilmagan**: yopilsa,
qidiruv tizimi `noindex` ni o'qiy olmaydi.

### Tuzilmali ma'lumot (JSON-LD)

| Sahifa | Turi |
|---|---|
| Bosh sahifa | `WebSite`, `Organization` |
| O'yin | `SportsEvent`: mezbon, mehmon, vaqt, turnir, stadion (ma'lum bo'lsa) |
| Yangilik | `NewsArticle` |
| Jadval | `ItemList`, `SportsOrganization` |
| Jamoa | `SportsTeam`, ligasi bilan |
| Kanal, o'yin, jamoa, jadval, yangilik | `BreadcrumbList` — `<x-breadcrumbs>` ko'rinadigan yo'l bilan birga chiqaradi |

**Qoida: faqat bazada bor narsa yoziladi.** Baho, sharh, uydirma efir vaqti qo'shmang.

> ⚠️ Blade'da `'@context'` emas, `'@@context'` yozing. `@context` — Laravel buyrug'i:
> kalit PHP kodga aylanib qoladi, JSON esa "to'g'ri" ko'rinaveradi. Jadval
> sahifalari shu sababdan belgisiz turgan edi. Qo'riqchi: `SeoAuditFixesTest::schemas()`.

### Sozlash (`backend/.env`)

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
