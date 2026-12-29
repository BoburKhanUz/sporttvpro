# SPORTTV.PRO — optimizatsiya hisoboti

2026-12-29 · topshiriqdagi 10 bosqich bo'yicha

## Xulosa

Audit 21 ta muammo topdi: Critical yo'q, 7 tasi High. 20 tasi tuzatildi, bittasi ataylab
qoldirildi. Sahifalar ikki baravar tezroq ochiladi, avtomatik qulaylik tekshiruvida xato
qolmadi, qidiruv tizimlariga beriladigan ma'lumot haqiqatga moslandi.

**Sayt hali ommaviy domenda emas.** Shuning uchun Google'dagi o'rin, indekslanish va haqiqiy
tashrifchilardagi tezlik haqida hech narsa deyib bo'lmaydi. Bu hisobot ularni va'da qilmaydi.

| Ko'rsatkich | Oldin | Keyin |
|---|---|---|
| LCP, mobil, 6 sahifa turi | 1,65–1,80 s | 0,61–0,83 s |
| Bosh sahifa / jadval hajmi | 1385 / 2069 KiB | 553 / 509 KiB |
| Lighthouse Accessibility | 88–95 | 100 |
| Lighthouse Performance | 98–99 | 98–99 |
| JavaScript yuki (TBT) | 25–72 ms | 101–168 ms (sababi topildi, sayt sekinlashmagan) |
| Sarlavha tartibi buzilgan sahifa | 1172 | 0 |
| Ma'lum zaifligi bor PHP paketlar | 4 | 0 |

O'lchov joyi: sinov kompyuteridagi production'ga yaqin nusxa.

## Bosqichlar

| # | Bosqich | Holat |
|---|---|---|
| 1 | Audit | Bajarildi, kodga tegishdan oldin |
| 2 | SEO | Bajarildi |
| 3 | AI qidiruv | Bajarildi; muallif va "Biz haqimizda" kontenti sizdan |
| 4 | Ijtimoiy tarmoqlar | Kod tayyor; haqiqiy ko'rinish domen bilan tekshiriladi |
| 5 | Tezlik | LCP va CLS laboratoriyada maqsadda; INP o'lchanmagan |
| 6 | Mobil va qulaylik | Avtomatik tekshiruv toza; qo'lda sinov qilinmagan |
| 7 | Xavfsizlik | Asosiy sarlavhalar bor; CSP kuzatuv rejimida |
| 8 | Analitika | Joyi tayyor; kalitlar sizdan |
| 9 | Amalga oshirish | Bajarildi; serverga joylanmagan |
| 10 | Tekshirish | Bajarildi; istisnolar quyida |

### 1. Audit
Laravel 12, Blade (serverda chiziladi), Alpine.js, Tailwind, PostgreSQL, 5 til. 2237 sahifa
tekshirildi. Muammolar, darajasi va fayllari: [WEBSITE_AUDIT.md](WEBSITE_AUDIT.md).

### 2. SEO
- **O'yin sahifalari:** oqim bo'lmasa "jonli translyatsiya" va'da qilinmaydi.
- **Belgilar (JSON-LD):** uydirma efir va tashkilotchi olib tashlandi, jadval sahifalaridagi buzilgani tuzatildi.
- **Sahifalash:** 2-sahifaning o'z canonical'i bor, mavjud bo'lmagan sahifa 404.
- **Bo'sh sahifalar** indeksga taklif qilinmaydi, kontent chiqsa o'zi ochiladi.
- **Sitemap'ga** jadvaldagi jamoalar qo'shildi; ichki sahifalarga yo'l ko'rsatkichi (breadcrumb) qo'yildi.
- Hreflang, robots.txt va 404 sahifasi oldindan to'g'ri edi.

### 3. AI qidiruv
Matn va hisoblar JavaScript'siz ham o'qiladi, tashkilot ma'lumoti bir xil. Sun'iy savol-javob
yozilmadi. [AI_SEARCH_OPTIMIZATION.md](AI_SEARCH_OPTIMIZATION.md).

### 4. Ijtimoiy tarmoqlar
Har sahifada sarlavha, tavsif, rasm, manzil va X kartasi bor, standart rasm 1200×630.

### 5. Tezlik
Shriftlar o'z serverimizdan, logolar kerakli o'lchamda, fayllar brauzerda uzoq saqlanadi. TBT
oshgani va kanal sahifasi hamon 3,5 MB ekani ochiq qoldi: [PERFORMANCE_REPORT.md](PERFORMANCE_REPORT.md).

### 6. Mobil va qulaylik
Matn kontrasti, klaviatura bilan yurish, tugma nomlari tuzatildi. 390 va 1280 pikselda, arabcha
ko'rinishda ham tekshirildi; planshet o'lchami alohida ko'rilmadi. Dizayn saqlangan.

### 7. Xavfsizlik
4 ta PHP paket yangilandi, `.env` va `.git` tashqaridan yopiq (403). HSTS kodda bor, HTTPS bilan ishlaydi.
**CSP kuzatuv rejimida** (production `.env` namunasida): hech narsani to'smaydi, tashqi domenlarni yig'adi. Domenlar yig'ilmasdan
majburiy qilinsa, reklama ishlamay qoladi.

### 8. Analitika
GA4, Tag Manager, Google va Bing uchun `.env` kalitlari ochildi, bo'sh tursa hech narsa yuklanmaydi.
Konversiya hodisalari sozlanmagan.

### 9. Amalga oshirish
Kirish, ruxsatlar va biznes mantiqi o'zgarmagan, migratsiya yo'q. Fayllar ro'yxati:
[IMPLEMENTATION_REPORT.md](IMPLEMENTATION_REPORT.md).

### 10. Tekshirish

| Tekshiruv | Natija |
|---|---|
| Testlar, SQLite va Postgres | har birida 784 o'tdi, 1 o'tkazildi (DNS kerak) |
| Tuzatish olib tashlansa test qulaydimi | 31 tadan 31 tasida |
| Sahifa va ichki havolalar | 3312 sahifa, siniq havola yo'q |
| Rasmlar | 666 sahifada 1225 ta noyob rasm, hammasi ochiladi |
| axe, 15 sahifa × 3 ko'rinish | 0 buzilish |
| Yig'ish, Pint, `composer audit` | toza |

Loyihada alohida tip tekshiruvi (PHPStan, TypeScript) yo'q, shuning uchun o'tkazilmagan.

**Tekshirilmagan:** INP, Google Rich Results, Search Console, Telegram va boshqa tarmoqlardagi
haqiqiy ko'rinish, ekran o'quvchi, Safari va Firefox.

## Ikkinchi bosqich

| Vazifa | Natija |
|---|---|
| TBT | Sababi isbotlandi: sahifa ertaroq chizilgani uchun ish hisobga kiradi. Ortiqcha JavaScript 43 → 20 KB |
| CSP Report-Only | Kuzatuv ilgari hech narsa yig'masdi, endi yig'adi: `csp:report` |
| INP | Haqiqiy tashrifchilarda o'lchash tayyor, cookie va IP'siz: `vitals:report` |
| Sport, News, Video SEO | Jamoa va ligalar bog'landi, maqola sanasi rostlandi; VideoObject va News sitemap mos kelmadi |
| Google Rich Results | **O'tkazilmagan:** ommaviy manzil kerak. schema.org validatorida toza |
| Previewlar | Botlar nomi bilan tekshirildi; haqiqiy ko'rinish domen bilan |
| 5 til, hreflang | 3305 sahifa, 0 xato |
| AI qidiruv | [AI_SEARCH_AUDIT.md](AI_SEARCH_AUDIT.md) |
| Ishga tushirish | [LAUNCH_CHECKLIST.md](../LAUNCH_CHECKLIST.md) |
| Efir huquqlari | [CONTENT_RIGHTS.md](../CONTENT_RIGHTS.md) |

Yangi migratsiya bor (`web_vitals`, `csp_violations`), orqaga qaytarish sinalgan. Testlar: har bazada 797 o'tdi, 1 o'tkazildi;
32 ta mutatsiyaning hammasi ushlandi. Brauzerdagi o'lchov yuborilishi qo'lda sinalgan, avtomatik testi yo'q.

## Qilinmagan, sababi bilan

| Nima | Nega |
|---|---|
| Local SEO, Product belgisi | Do'kon ham, manzilli joy ham emas |
| FAQPage, llms.txt | Bu sayt uchun qidiruvda tasdiqlangan foydasi yo'q |
| 301 yo'naltirishlar xaritasi | Sayt ochilmagan, eski manzil yo'q |
| npm'dagi 2 ta o'rtacha zaiflik | Faqat yig'ish vositasida; majburiy yangilash uni buzishi mumkin |

## Keyingi qadamlar

**Ishga tushirishdan oldin**
1. Efir huquqi noaniq kanallar bo'yicha qaror (UFC, WWE va boshqalar). Shikoyat tushsa sayt qidiruvdan chiqarilishi mumkin; bu eng katta xavf.
2. Namuna yangiliklarni o'chirish.
3. Domen, HTTPS va `APP_URL`.

**Ishga tushgandan keyin**
1. Google va Bing'da tasdiqlash, sitemap yuborish: [SEO_IMPLEMENTATION.md](SEO_IMPLEMENTATION.md).
2. Yevropadan tashrif bo'lsa, analitikadan oldin rozilik oynasi.
3. Yig'ilgan domenlarga qarab CSP ni majburiy qilish: [LAUNCH_CHECKLIST.md](../LAUNCH_CHECKLIST.md).
4. Taxminan bir oydan keyin haqiqiy LCP, INP va indekslanishni ko'rib chiqish.
