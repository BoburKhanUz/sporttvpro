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
- **INP ≤ 200 ms: o'lchanmagan.** U faqat haqiqiy tashrifchilarda o'lchanadi.
- **TBT oshgan.** Hamon 200 ms dan past. Ehtimoliy sababi: sahifa ertaroq chiziladi va
  JavaScript'ning ko'proq qismi shundan keyinga to'g'ri keladi. Bu alohida isbotlanmagan.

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
