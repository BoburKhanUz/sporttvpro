# Tezlik hisoboti — 2026-12-29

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

SEO va Best Practices hamma sahifada 100 (oldin ham).

## Maqsadlar

- **LCP ≤ 2,5 s va CLS ≤ 0,1:** laboratoriyada bajarildi. Server shu kompyuterning o'zida
  edi, haqiqiy serverda javob vaqti qo'shiladi.
- **INP ≤ 200 ms: haqiqiy tashrifchilarda hali noma'lum.** O'lchov tayyor, natija: `php artisan vitals:report`.
- **TBT oshgan, lekin sayt sekinlashmagan.** Pastda isboti.

## TBT nega oshgan

TBT faqat birinchi chizilishdan **keyingi** ishni sanaydi. Avval sahifa 1,65 s da chizilardi va JavaScript undan oldin
ulgurardi, hisobga kirmasdi. Endi 0,6–0,8 s da chiziladi, o'sha ish hisobga tushadi.

Isboti: yangi kodga faqat eski tashqi shrift havolalari qaytarildi. Chizilish yana ~1,65 s ga, TBT ham eski qiymatga
qaytdi (maqola 52–57 ms, jadval 25–28 ms). JavaScript ishining o'zi deyarli o'zgarmagan (bosh sahifa 149 → 138 ms).

## Ikkinchi bosqich

Ishlatilmaydigan `axios` olib tashlandi: asosiy JavaScript 43 → 20 KB (siqilgan). 5 martadan navbatma-navbat o'lchov, mediana:

| Sahifa | TBT, ms (tarqalishi) | LCP, s |
|---|---|---|
| Bosh sahifa | 124 (48–248) → 176 (46–187) | 0,77 → 0,77 |
| O'yin | 136 (128–190) → 31 (26–154) | 0,77 → 0,91 |

Farqlar o'lchov shovqini darajasida: regressiya ham, aniq tezlashish ham yo'q. Aniq foyda — yuklanadigan hajm.

## Nima qilindi

- Shrift va ikonkalar Google/cdnjs o'rniga o'z serverimizdan.
- Jamoa logolari ESPN kichraytirgichi orqali kerakli o'lchamda.
- Bosh sahifadagi hisoblar serverda chiziladi. Oraliq o'lchovda aynan shu joy LCP'ni 3,5 s,
  CLS'ni 0,115 qilib qo'ygan edi: qatorlarni JavaScript kech chizardi.
- Nginx: `/build/` 1 yil, boshqa rasmlar 30 kun keshlanadi (`webp`, `avif` ham).

## Qolgan

- **Kanal sahifasi 3,5 MB:** og'irligi tashqi yangilik rasmlaridan. Yechimi — rasmni o'zimizda
  saqlab kichraytirish; bu mualliflik huquqi va disk masalasi, alohida qaror kerak.
- **ESPN kichraytirgichi hujjatlashtirilmagan.** To'xtasa logolar chiqmay qoladi; qaytarish joyi bitta: `LogoUrl::at()`.
- Ikonka shrifti (157 KB) to'liq yuklanadi. Kesish mumkin, lekin admin yangi ikonka tanlasa ko'rinmay qoladi.
