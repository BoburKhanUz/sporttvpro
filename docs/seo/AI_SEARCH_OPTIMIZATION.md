# AI qidiruv (ChatGPT, Gemini, Perplexity, Google AI)

Botlar bo'yicha to'liq tekshiruv: [AI_SEARCH_AUDIT.md](AI_SEARCH_AUDIT.md).

Alohida "AI uchun" kontent yaratilmagan. AI tizimlar saytni oddiy qidiruv botlari kabi
o'qiydi, shuning uchun foyda aniq, ochiq va rost ma'lumotdan keladi.

## Bor

- **Matn HTML'da.** Hisob, jadval, tarkib va maqola serverda chiziladi, JavaScript shart emas.
- **Botlar yopilmagan.** robots.txt faqat admin, API va oqim proksisini yopadi.
- **Aniq faktlar.** O'yin tavsifida jamoalar, turnir, sana va holat bor:
  "Arsenal vs Chelsea, Premier League, …: final score and match details."
- **Kimligi.** Hamma yangilik bitta `Organization` ga bog'langan; `.env` dagi rasmiy
  sahifalar `sameAs` ga tushadi.
- **Ierarxiya.** Sarlavhalar pog'onama-pog'ona, `BreadcrumbList` ko'rinadigan yo'l bilan bir xil.
- **Savol-javob.** `/help` dagi 8 ta haqiqiy savol HTML'da to'liq turadi.

## Ataylab qo'shilmagan

| Nima | Nega |
|---|---|
| `llms.txt` | Yirik qidiruv tizimlari undan foydalanishini tasdiqlamagan; sitemap shu vazifani bajaradi |
| `FAQPage` | Google bu natijani faqat davlat va tibbiyot saytlariga ko'rsatadi |
| AI uchun yozilgan savol-javoblar | Tashrifchiga foydasi yo'q, spam hisoblanishi mumkin |

## Sizdan kerak bo'lgani

Eng katta foyda kontentdan keladi: o'z tahliliy maqolalaringiz, muallif nomi, "Biz haqimizda"
sahifasi. Hozir yangiliklar tarjima, namuna maqolalar esa ishga tushirishdan oldin o'chirilishi kerak.
Biror AI tizimda chiqishga **kafolat yo'q**.
