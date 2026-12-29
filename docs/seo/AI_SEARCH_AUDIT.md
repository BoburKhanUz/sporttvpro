# AI qidiruv auditi

2026-12-29 · production rejimidagi mahalliy nusxada (Postgres, nginx, 3312 sahifa) tekshirilgan.
Sayt hali ommaviy domenda emas: **birorta haqiqiy AI bot uni ko'rmagan.** Hech bir tizim saytni
indekslashi yoki javobda ko'rsatishi kafolatlanmaydi.

## Xulosa

Texnik to'siq topilmadi: hamma tekshirilgan bot ruxsat oladi va to'liq matnni o'qiydi. Jamoa va
ligalar o'zaro bog'lanmagan edi, tuzatildi. Asosiy cheklov texnik emas: **original kontent deyarli yo'q.**

## 1–2. Botlar va robots.txt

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

## 3. Matn JavaScript'siz

12 sahifa JavaScript bilan va usiz solishtirildi. Hisob, jadval, tarkib, maqola, sana va havolalar
HTML'ning o'zida bor. Faqat JavaScript bilan chiqadigani: pleyer xabarlari va vaqtni mahalliy
soatga o'tkazish.

## 4–5. Belgilar (JSON-LD), muallif va sanalar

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

## 6. Jamoa va ligalar aloqasi

- Jamoaning o'yin, jadval va o'z sahifasidagi yozuvi hamma tilda bitta `@id` ga ega.
- O'yin → turnir jadvali, jamoa → liga (jadvalda haqiqatan bo'lsa) bog'landi.
- Turnir jadvalida jamoa nomi endi havola: tashrifchi ham, bot ham jamoa sahifasiga o'tadi.

## 7. Indekslanish

3312 sahifa va sitemap: siniq havola yo'q, yetim sahifa yo'q. Hreflang 3305 sahifada xatosiz
(5 til o'zaro bog'langan, `x-default` — inglizcha). Bo'sh sahifalar `noindex`.

## 8. llms.txt — qo'shilmadi

Google hujjati ochiq aytadi: Search, jumladan AI imkoniyatlari bu faylni ishlatmaydi. OpenAI va
Perplexity'ning o'z hujjatlarida shunday fayl bor, lekin botlari boshqa saytlarnikini o'qishi bot
sahifalarida aytilmagan (Anthropic'nikida ham). Tasdiq chiqsa, keyin qo'shish oson.

## 9. Kontent bahosi

| Kontent | Baho |
|---|---|
| O'yin, natija, jadval | Foydali va aniq, lekin manbasi ochiq (ESPN), boshqalarda ham bor |
| 5 tildagi versiya | Texnik jihatdan to'liq; tarjima sifatini ona tilida so'zlashuvchi tekshirmagan |
| Yangiliklar | **Zaif:** boshqa saytlar xabarining tarjimasi. Google ko'p sonli, qiymat qo'shilmagan tarjimani spam deb hisoblashi mumkin |
| Namuna 10 maqola | Ishga tushirishdan oldin o'chirilsin |
| Ishonch | "Biz haqimizda", tahririyat va muallif ma'lumoti yo'q |

**Eng foydali qadamlar:** haftasiga bir nechta o'z maqolangiz (o'yin tahlili, O'zbekiston Superligasi),
haqiqiy muallif ismi va "Biz haqimizda" sahifasi.

## 10. Haqiqiy tekshirish usullari (domen ochilgach)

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

## Manbalar

[OpenAI](https://developers.openai.com/api/docs/bots) ·
[Anthropic](https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler) ·
[Perplexity](https://docs.perplexity.ai/docs/resources/perplexity-crawlers) ·
[Google AI](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) ·
[Google spam qoidalari](https://developers.google.com/search/docs/essentials/spam-policies) ·
[Google Video](https://developers.google.com/search/docs/appearance/structured-data/video) ·
[Cloudflare](https://developers.cloudflare.com/bots/additional-configurations/block-ai-bots/)
