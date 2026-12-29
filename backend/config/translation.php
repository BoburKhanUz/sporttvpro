<?php

/*
|--------------------------------------------------------------------------
| Yangilik tarjimasi (Claude) konfiguratsiyasi
|--------------------------------------------------------------------------
|
| NEGA BU FAYL BOR: ilgari `news:parse` → `news_imports(status=pending)` dan
| keyingi bo'g'in TASHQI n8n workflow'ida edi va repoda umuman yo'q edi.
| n8n o'chsa, 'pending' qatorlar jimgina to'planaverardi. Shu qatlam tarjimani
| Laravel ichiga qaytaradi, sozlamalar esa — kod emas — shu faylda turadi.
|
| DIQQAT — KESHLASH UCHUN ENG MUHIM QOIDA:
| `glossary` va `style` system prompt'ga kiradi va system prompt HAR SO'ROVDA
| BAYT-MA-BAYT BIR XIL bo'lishi shart, aks holda prompt keshi o'qilmaydi.
| Shuning uchun bu fayldagi qiymatlarni MAQOLAGA QARAB o'zgartirmang; ular
| statik lug'at bo'lib qolsin. Maqolaga xos narsalar (target tillar, sport
| konteksti) user xabariga boradi — ClaudeTranslator shuni ta'minlaydi.
|
*/

return [

    /*
    | Butun tarjima qatlamini o'chirish tugmasi. false bo'lsa job hech kimga
    | so'rov yubormaydi — API kaliti tugaganda yoki xarajat shiddat bilan
    | oshganda deploy kutmasdan to'xtatish uchun.
    */
    'enabled' => (bool) env('TRANSLATION_ENABLED', true),

    /*
    | Qaysi driver ishlatiladi: 'claude', 'openrouter' yoki 'local' (o'z serverimizdagi
    | ochiq model, pastdagi `local` bo'limi).
    | SportsData qatlamidagi `leagues.provider` bilan bir xil naqsh.
    */
    'driver' => env('TRANSLATION_DRIVER', 'claude'),

    /*
    | 'local' driver — Hy-MT3 7B, alohida VPS'dagi llama.cpp
    | (docker/translator/docker-compose.yml). API puli yo'q, lekin sekin: oddiy
    | CPU'da bitta maqola 4 tilga ~25 daqiqa. Shuning uchun u alohida
    | `translation` navbatida, alohida worker'da ishlaydi.
    */
    'local' => [
        'base_url' => (string) env('TRANSLATION_LOCAL_URL', ''),
        'key' => (string) env('TRANSLATION_LOCAL_KEY', ''),
        'model' => (string) env('TRANSLATION_LOCAL_MODEL', 'hy-mt3-7b'),

        // BITTA bo'lak (segment_chars) uchun kutish, butun maqola uchun emas.
        'timeout' => (int) env('TRANSLATION_LOCAL_TIMEOUT', 600),
        'segment_chars' => 800,

        // Uzunroq maqola serverni soatlab band qiladi. 0 — chegara yo'q.
        'max_source_chars' => (int) env('TRANSLATION_LOCAL_MAX_CHARS', 8000),

        // Job'ning umumiy vaqti (s). `translation` ulanishining retry_after
        // (config/queue.php) BUNDAN KATTA bo'lsin, aks holda ishlayotgan
        // maqolani ikkinchi worker ham boshlaydi.
        'job_timeout' => 7200,

        // Navbatda shundan ortiq kutmaydi: server kelgan maqolalardan sekinroq,
        // navbat chuqur bo'lsa yangi xabar kechagi xabarlarni kutib qolardi.
        'queue_depth' => 3,

        // Bundan eski maqola avtomatik tarjima qilinmaydi (`--import` bilan bo'ladi).
        'max_age_hours' => (int) env('TRANSLATION_LOCAL_MAX_AGE_HOURS', 24),
    ],

    /*
    | 'openrouter' driver — modellar zanjiri. Prefikssiz nom OpenRouter'dan, `gemini:` Google
    | AI Studio'dan, `claude:` o'z Anthropic kalitimizdan ishlaydi; kaliti yo'g'i o'tkazib yuboriladi.
    | Modellar TARTIB BILAN sinaladi: bepuli ishlamasa keyingisi.
    */
    'openrouter' => [
        'base_url' => env('TRANSLATION_OPENROUTER_URL', 'https://openrouter.ai/api/v1'),

        'gemini_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',

        // Model JSON sxemani (structured outputs) qo'llashi shart.
        // Ro'yxat: https://openrouter.ai/models — bepullari `:free` bilan tugaydi.
        'models' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'TRANSLATION_OPENROUTER_MODELS',
            'z-ai/glm-5.3:free,gemini:gemini-4-hydrogen,deepseek/deepseek-v4.1-flash,claude:claude-haiku-5-5',
        ))))),

        // 1 million token uchun eng yuqori narx ($). Bundan qimmat provayder yoki model
        // umuman chaqirilmaydi — ro'yxatga adashib qimmat model yozilsa ham pul ketmaydi.
        'max_price' => ['prompt' => 0.5, 'completion' => 1.5],

        // O'ylash tokenlari ham shu ichida, shuning uchun umumiy max_tokens dan katta.
        'max_tokens' => 24000,

        // Bitta model / hamma model birga (s). job_timeout total_timeout dan katta,
        // navbatning retry_after (config/queue.php, 360) idan KICHIK bo'lsin: aks holda
        // ishlayotgan maqolani ikkinchi worker ham boshlab, ikki marta pul ketadi.
        'timeout' => 140,
        'total_timeout' => 285,
        'job_timeout' => 300,
    ],

    /*
    | Bir kunda (UTC) ko'pi bilan nechta maqola tarjima qilinadi. 0 — cheklanmagan.
    |
    | Xarajatning qat'iy chegarasi: manbalar birdan ko'p yangilik bersa ham pul shundan
    | oshmaydi. Navbat kun bo'yi teng taqsimlanadi va eng yangi maqola birinchi olinadi.
    | Bepul OpenRouter modellari kuniga 50 so'rov beradi. Lokal modelga taalluqli emas.
    */
    'daily_limit' => (int) env('TRANSLATION_DAILY_LIMIT', 30),

    /*
    | 'claude' driverining modeli. Sukut — Haiku: 5 tilga bitta maqola ~$0.004.
    | Opus'da ~$0.20 chiqardi, buni reklama daromadi qoplamaydi.
    |
    | MODELNI ALMASHTIRSANGIZ prompt keshi butunlay bekor bo'ladi (kesh model bo'yicha
    | ajratilgan) va keshlanadigan minimal prefiks chegarasi boshqacha bo'ladi.
    */
    'model' => env('TRANSLATION_MODEL', 'claude-haiku-5-5'),

    /*
    | Bitta javobdagi maksimal token. BITTA so'rovda BARCHA tillarga tarjima
    | qilamiz, shuning uchun bu qiymat til soniga ko'payadi: 5 til × uzun
    | maqola osongina 8k dan oshadi va javob O'RTASIDA kesiladi
    | (stop_reason = 'max_tokens' → JSON buzuq → TranslationException).
    |
    | 16000 — oqimsiz (non-streaming) so'rov uchun xavfsiz yuqori chegara;
    | bundan kattasida SDK ning HTTP timeout'iga urilish xavfi bor va
    | streaming'ga o'tish kerak bo'ladi.
    */
    'max_tokens' => (int) env('TRANSLATION_MAX_TOKENS', 16000),

    /*
    | Manbaning 1 belgisi BITTA tilda taxminan nechta javob tokeniga aylanadi.
    |
    | NEGA KERAK: javobi `max_tokens` ga sig'maydigan maqola baribir kesiladi —
    | puli to'lanadi, saytga esa chiqmaydi. Shuning uchun u Claude'ga umuman
    | yuborilmaydi. Eng uzun maqola (sarlavha + matn, belgi):
    |
    |     max_tokens / (til soni × shu qiymat)
    |     16000 → 5 tilda 8000 belgi, 2 tilda 20000 belgi
    |
    | Bu TAXMIN, haqiqiy hisob emas. Log'da 'truncated' uchrayversa oshiring;
    | sig'adigan maqolalar rad etilayotgan bo'lsa kamaytiring. 0 — tekshiruv yo'q.
    */
    'output_tokens_per_char' => (float) env('TRANSLATION_OUTPUT_TOKENS_PER_CHAR', 0.4),

    /*
    | HTTP so'rov timeout'i (sekund). Opus uzun maqolani 5 tilga o'girishi
    | bir necha daqiqa olishi mumkin, shuning uchun Laravel'ning odatiy
    | 30s emas, ancha kattaroq. Queue worker'ning --timeout'i BUNDAN KATTA
    | bo'lsin, aks holda worker job'ni so'rov tugashidan oldin o'ldiradi.
    */
    'timeout' => (int) env('TRANSLATION_TIMEOUT', 300),

    /*
    | Qaysi tillarga tarjima qilinadi.
    |
    | BO'SH BO'LSA (tavsiya etilgani) — bazadagi faol tillardan olinadi:
    | LanguageService::getEnabledCodes(). Shunda admin panelda yangi til
    | yoqilganda kod tegmaydi.
    |
    | To'ldirilsa — DB dan qat'i nazar aynan shu ro'yxat ishlatiladi
    | (masalan, qimmat modelni vaqtincha 2 tilga cheklash uchun).
    | Format: vergul bilan ajratilgan ISO kodlar — "uz,ru,es".
    */
    'target_languages' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRANSLATION_TARGET_LANGUAGES', '')),
    ))),

    /*
    | Manba tilini target ro'yxatidan chiqarib tashlash.
    |
    | SUKUT `false` — manba tili ham ro'yxatda QOLADI. Bu ataylab, ikki sababga:
    |
    |  1. HUQUQIY. `news_imports.source_content` — boshqa nashrning (BBC Sport
    |     va h.k.) TAHRIRIY matni. Hisob va jadval — faktlar, erkin ishlatiladi;
    |     tahririy matn esa mualliflik huquqi bilan himoyalangan. Shuning uchun
    |     manba tilida matn QAYTA YOZILADI, nusxa ko'chirilmaydi — buning uchun
    |     ClaudeTranslator::buildUserPrompt() da alohida ko'rsatma bor.
    |
    |  2. MAHSULOT. `en` — `languages` jadvalidagi DEFAULT til. `true` qilinsa
    |     inglizcha NewsTranslation qatori UMUMAN yaratilmaydi, va NewsController,
    |     HomeController, SitemapController hammasi
    |     `whereHas('translations', language_id)` bilan filtrlagani uchun import
    |     qilingan maqolalar ASOSIY tilda ko'rinmay qoladi. 404 bermaydi —
    |     shunchaki yo'q bo'ladi, bu esa battarroq (sezilmaydi).
    |
    | `true` qilish mumkin, lekin shundagina inglizcha versiyani admin panelda
    | QO'LDA yozish kerak.
    |
    | Xarajat ta'siri: manba tili qo'shilgani javob tokenlarini ~25% oshiradi
    | (4 ta chiqish o'rniga 5 ta).
    */
    'skip_source_language' => (bool) env('TRANSLATION_SKIP_SOURCE_LANGUAGE', false),

    /*
    | Prompt keshi (prompt caching) TTL: '5m' yoki '1h'.
    |
    | NEGA '1h': maqolalar oqimi uzluksiz emas — news:parse soatiga bir marta
    | ishlaydi, ya'ni so'rovlar orasida 5 daqiqadan ko'p tanaffus bo'ladi va
    | '5m' kesh har safar sovib qoladi. '1h' yozish 2x qimmat, lekin kamida
    | 3 ta o'qishda o'zini oqlaydi.
    |
    | KRITIK CHEKLOV: keshlanadigan minimal prefiks — Opus 4.8 uchun 4096
    | TOKEN. Undan qisqa system prompt JIMGINA keshlanmaydi: xato bermaydi,
    | shunchaki cache_creation_input_tokens = 0 bo'lib qoladi. Aynan shuning
    | uchun quyidagi `glossary` ataylab to'yintirilgan — u promptni foydali
    | tarzda 4096+ ga chiqaradi VA tarjima sifatini oshiradi.
    | Tekshirish: ClaudeTranslator har so'rovda cache_read ni Log'ga yozadi.
    */
    'cache_ttl' => env('TRANSLATION_CACHE_TTL', '1h'),

    /*
    | Tarjima uslubi — system prompt'ga o'zgarishsiz tushadigan ko'rsatmalar.
    | Qator qo'shsangiz prompt uzayadi (keshga foyda), lekin HAR BIR qator
    | modelga haqiqiy ko'rsatma bo'lib boradi — bo'sh gap yozmang.
    */
    'style' => [
        'Sarlavha qisqa va aniq bo\'lsin: 60-70 belgi, nuqta bilan tugamasin.',
        'Sarlavhada BOSH HARFLAR bilan baqirmang va klikbeyt ishlatmang.',
        'Jamoa, liga, stadion va futbolchi nomlarini o\'sha tildagi RASMIY shaklda yozing (lug\'atga qarang).',
        'Hisobni doim "2:1" ko\'rinishida yozing — "2-1" emas, raqamlar orasida probel qo\'ymang.',
        'Sanani maqsadli tilning odatiy formatida bering, AQSh formatini (oy/kun) ko\'chirmang.',
        'Manba matnida yo\'q faktni, hisobni yoki iqtibosni O\'YLAB TOPMANG.',
        'Manbada yo\'q bo\'lsa ham, matnni boyitish uchun o\'z fikringizni qo\'shmang.',
        'Abzatslarni manbadagidek saqlang; bitta uzun devor matn qilib tashlamang.',
        'HTML teglarini saqlang, agar manba matnida bo\'lsa; yangi teg qo\'shmang.',
        'Maqola oxiriga "manba: ..." qatorini o\'zingiz qo\'shmang — buni tizim qiladi.',
        'Rasmiy, xolis ommaviy axborot uslubi: birinchi shaxs ("men", "biz") ishlatilmaydi.',
        'Ohangda muxlislik yo\'q — biror jamoani maqtamang yoki kamsitmang.',
        'meta_description 150-160 belgi, maqolaning mohiyatini bersin va sarlavhani so\'zma-so\'z takrorlamasin.',
        'slug FAQAT lotin harflari, raqam va defisdan iborat bo\'lsin: kirill/arab yozuvi URL uchun yaroqsiz.',
        'slug ni maqsadli tildagi sarlavhadan TRANSLITERATSIYA qiling (tarjima emas): "Премьер-лига" → "premyer-liga".',
        'slug 80 belgidan oshmasin va defis bilan boshlanmasin/tugamasin.',
    ],

    /*
    | Terminologiya lug'ati. system prompt'ga jadval ko'rinishida tushadi.
    |
    | TUZILMA: 'kategoriya' => ['Manba atamasi' => ['til_kodi' => 'tarjima']]
    | Til kodi `languages.code` bilan bir xil bo'lsin (uz, ru, es, ar ...).
    | Biror til uchun qiymat yo'q bo'lsa — o'sha qator shu tilga chiqmaydi,
    | model o'zi hal qiladi. Bu xato emas.
    |
    | DIQQAT: bu yerga maqolaga xos narsa YOZMANG. Lug'at statik bo'lishi
    | kerak, aks holda system prompt o'zgaradi va kesh buziladi.
    */
    'glossary' => [

        /* ── Ligalar va turnirlar ── */
        'leagues' => [
            'Premier League' => ['uz' => 'Premyer-liga', 'ru' => 'Премьер-лига', 'es' => 'Premier League', 'ar' => 'الدوري الإنجليزي الممتاز'],
            'La Liga' => ['uz' => 'La Liga', 'ru' => 'Ла Лига', 'es' => 'LaLiga', 'ar' => 'الدوري الإسباني'],
            'Serie A' => ['uz' => 'Seriya A', 'ru' => 'Серия А', 'es' => 'Serie A', 'ar' => 'الدوري الإيطالي'],
            'Bundesliga' => ['uz' => 'Bundesliga', 'ru' => 'Бундеслига', 'es' => 'Bundesliga', 'ar' => 'الدوري الألماني'],
            'Ligue 1' => ['uz' => 'Ligue 1', 'ru' => 'Лига 1', 'es' => 'Ligue 1', 'ar' => 'الدوري الفرنسي'],
            'UEFA Champions League' => ['uz' => 'UEFA Chempionlar ligasi', 'ru' => 'Лига чемпионов УЕФА', 'es' => 'Liga de Campeones de la UEFA', 'ar' => 'دوري أبطال أوروبا'],
            'UEFA Europa League' => ['uz' => 'UEFA Yevropa ligasi', 'ru' => 'Лига Европы УЕФА', 'es' => 'Liga Europa de la UEFA', 'ar' => 'الدوري الأوروبي'],
            'UEFA Conference League' => ['uz' => 'UEFA Konferensiya ligasi', 'ru' => 'Лига конференций УЕФА', 'es' => 'Liga de Conferencia de la UEFA', 'ar' => 'دوري المؤتمر الأوروبي'],
            'UEFA Super Cup' => ['uz' => 'UEFA Superkubogi', 'ru' => 'Суперкубок УЕФА', 'es' => 'Supercopa de la UEFA', 'ar' => 'كأس السوبر الأوروبي'],
            'FIFA World Cup' => ['uz' => 'FIFA Jahon chempionati', 'ru' => 'Чемпионат мира по футболу', 'es' => 'Copa Mundial de la FIFA', 'ar' => 'كأس العالم لكرة القدم'],
            'FIFA Club World Cup' => ['uz' => 'FIFA Klublar jahon chempionati', 'ru' => 'Клубный чемпионат мира', 'es' => 'Mundial de Clubes de la FIFA', 'ar' => 'كأس العالم للأندية'],
            'European Championship' => ['uz' => 'Yevropa chempionati', 'ru' => 'Чемпионат Европы', 'es' => 'Eurocopa', 'ar' => 'بطولة أمم أوروبا'],
            'Copa America' => ['uz' => 'Amerika Kubogi', 'ru' => 'Кубок Америки', 'es' => 'Copa América', 'ar' => 'كوبا أمريكا'],
            'Africa Cup of Nations' => ['uz' => 'Afrika Millatlar Kubogi', 'ru' => 'Кубок африканских наций', 'es' => 'Copa Africana de Naciones', 'ar' => 'كأس الأمم الأفريقية'],
            'AFC Champions League' => ['uz' => 'AFC Chempionlar ligasi', 'ru' => 'Лига чемпионов АФК', 'es' => 'Liga de Campeones de la AFC', 'ar' => 'دوري أبطال آسيا'],
            'AFC Asian Cup' => ['uz' => 'Osiyo Kubogi', 'ru' => 'Кубок Азии', 'es' => 'Copa Asiática', 'ar' => 'كأس آسيا'],
            'Uzbekistan Super League' => ['uz' => 'O\'zbekiston Superligasi', 'ru' => 'Суперлига Узбекистана', 'es' => 'Superliga de Uzbekistán', 'ar' => 'الدوري الأوزبكي الممتاز'],
            'FA Cup' => ['uz' => 'FA Kubogi', 'ru' => 'Кубок Англии', 'es' => 'FA Cup', 'ar' => 'كأس الاتحاد الإنجليزي'],
            'EFL Cup' => ['uz' => 'Liga Kubogi', 'ru' => 'Кубок английской лиги', 'es' => 'Copa de la Liga', 'ar' => 'كأس الرابطة الإنجليزية'],
            'Copa del Rey' => ['uz' => 'Qirol Kubogi', 'ru' => 'Кубок Испании', 'es' => 'Copa del Rey', 'ar' => 'كأس ملك إسبانيا'],
            'Coppa Italia' => ['uz' => 'Italiya Kubogi', 'ru' => 'Кубок Италии', 'es' => 'Copa Italia', 'ar' => 'كأس إيطاليا'],
            'DFB-Pokal' => ['uz' => 'Germaniya Kubogi', 'ru' => 'Кубок Германии', 'es' => 'Copa de Alemania', 'ar' => 'كأس ألمانيا'],
            'NBA' => ['uz' => 'NBA', 'ru' => 'НБА', 'es' => 'NBA', 'ar' => 'الدوري الأمريكي للمحترفين'],
            'NFL' => ['uz' => 'NFL', 'ru' => 'НФЛ', 'es' => 'NFL', 'ar' => 'دوري كرة القدم الأمريكية'],
            'NHL' => ['uz' => 'NHL', 'ru' => 'НХЛ', 'es' => 'NHL', 'ar' => 'دوري الهوكي الوطني'],
            'Formula 1' => ['uz' => 'Formula 1', 'ru' => 'Формула-1', 'es' => 'Fórmula 1', 'ar' => 'الفورمولا 1'],
            'Olympic Games' => ['uz' => 'Olimpiya o\'yinlari', 'ru' => 'Олимпийские игры', 'es' => 'Juegos Olímpicos', 'ar' => 'الألعاب الأولمبية'],
        ],

        /* ── Jamoa nomlari (transliteratsiyada eng ko'p xato bo'ladiganlar) ── */
        'teams' => [
            'Manchester United' => ['uz' => 'Manchester Yunayted', 'ru' => 'Манчестер Юнайтед', 'es' => 'Manchester United', 'ar' => 'مانشستر يونايتد'],
            'Manchester City' => ['uz' => 'Manchester Siti', 'ru' => 'Манчестер Сити', 'es' => 'Manchester City', 'ar' => 'مانشستر سيتي'],
            'Liverpool' => ['uz' => 'Liverpul', 'ru' => 'Ливерпуль', 'es' => 'Liverpool', 'ar' => 'ليفربول'],
            'Arsenal' => ['uz' => 'Arsenal', 'ru' => 'Арсенал', 'es' => 'Arsenal', 'ar' => 'أرسنال'],
            'Chelsea' => ['uz' => 'Chelsi', 'ru' => 'Челси', 'es' => 'Chelsea', 'ar' => 'تشيلسي'],
            'Tottenham Hotspur' => ['uz' => 'Tottenxem', 'ru' => 'Тоттенхэм', 'es' => 'Tottenham', 'ar' => 'توتنهام'],
            'Newcastle United' => ['uz' => 'Nyukasl', 'ru' => 'Ньюкасл', 'es' => 'Newcastle', 'ar' => 'نيوكاسل'],
            'Aston Villa' => ['uz' => 'Aston Villa', 'ru' => 'Астон Вилла', 'es' => 'Aston Villa', 'ar' => 'أستون فيلا'],
            'West Ham United' => ['uz' => 'Vest Xem', 'ru' => 'Вест Хэм', 'es' => 'West Ham', 'ar' => 'وست هام'],
            'Everton' => ['uz' => 'Everton', 'ru' => 'Эвертон', 'es' => 'Everton', 'ar' => 'إيفرتون'],
            'Real Madrid' => ['uz' => 'Real Madrid', 'ru' => 'Реал Мадрид', 'es' => 'Real Madrid', 'ar' => 'ريال مدريد'],
            'Barcelona' => ['uz' => 'Barselona', 'ru' => 'Барселона', 'es' => 'Barcelona', 'ar' => 'برشلونة'],
            'Atletico Madrid' => ['uz' => 'Atletiko Madrid', 'ru' => 'Атлетико Мадрид', 'es' => 'Atlético de Madrid', 'ar' => 'أتلتيكو مدريد'],
            'Sevilla' => ['uz' => 'Sevilya', 'ru' => 'Севилья', 'es' => 'Sevilla', 'ar' => 'إشبيلية'],
            'Valencia' => ['uz' => 'Valensiya', 'ru' => 'Валенсия', 'es' => 'Valencia', 'ar' => 'فالنسيا'],
            'Athletic Bilbao' => ['uz' => 'Atletik Bilbao', 'ru' => 'Атлетик Бильбао', 'es' => 'Athletic Club', 'ar' => 'أتلتيك بلباو'],
            'Real Sociedad' => ['uz' => 'Real Sosyedad', 'ru' => 'Реал Сосьедад', 'es' => 'Real Sociedad', 'ar' => 'ريال سوسيداد'],
            'Juventus' => ['uz' => 'Yuventus', 'ru' => 'Ювентус', 'es' => 'Juventus', 'ar' => 'يوفنتوس'],
            'Inter Milan' => ['uz' => 'Inter', 'ru' => 'Интер', 'es' => 'Inter de Milán', 'ar' => 'إنتر ميلان'],
            'AC Milan' => ['uz' => 'Milan', 'ru' => 'Милан', 'es' => 'AC Milan', 'ar' => 'إي سي ميلان'],
            'Napoli' => ['uz' => 'Napoli', 'ru' => 'Наполи', 'es' => 'Nápoles', 'ar' => 'نابولي'],
            'AS Roma' => ['uz' => 'Roma', 'ru' => 'Рома', 'es' => 'AS Roma', 'ar' => 'روما'],
            'Lazio' => ['uz' => 'Latsio', 'ru' => 'Лацио', 'es' => 'Lazio', 'ar' => 'لاتسيو'],
            'Bayern Munich' => ['uz' => 'Bavariya', 'ru' => 'Бавария', 'es' => 'Bayern de Múnich', 'ar' => 'بايرن ميونخ'],
            'Borussia Dortmund' => ['uz' => 'Borussiya Dortmund', 'ru' => 'Боруссия Дортмунд', 'es' => 'Borussia Dortmund', 'ar' => 'بوروسيا دورتموند'],
            'RB Leipzig' => ['uz' => 'RB Leyptsig', 'ru' => 'РБ Лейпциг', 'es' => 'RB Leipzig', 'ar' => 'لايبزيغ'],
            'Bayer Leverkusen' => ['uz' => 'Bayer Leverkuzen', 'ru' => 'Байер Леверкузен', 'es' => 'Bayer Leverkusen', 'ar' => 'باير ليفركوزن'],
            'Paris Saint-Germain' => ['uz' => 'Pari Sen-Jermen', 'ru' => 'Пари Сен-Жермен', 'es' => 'París Saint-Germain', 'ar' => 'باريس سان جيرمان'],
            'Olympique Marseille' => ['uz' => 'Marsel', 'ru' => 'Марсель', 'es' => 'Olympique de Marsella', 'ar' => 'مارسيليا'],
            'Olympique Lyonnais' => ['uz' => 'Lion', 'ru' => 'Лион', 'es' => 'Olympique de Lyon', 'ar' => 'ليون'],
            'Ajax' => ['uz' => 'Ayaks', 'ru' => 'Аякс', 'es' => 'Ajax', 'ar' => 'أياكس'],
            'Benfica' => ['uz' => 'Benfika', 'ru' => 'Бенфика', 'es' => 'Benfica', 'ar' => 'بنفيكا'],
            'FC Porto' => ['uz' => 'Porto', 'ru' => 'Порту', 'es' => 'Oporto', 'ar' => 'بورتو'],
            'Galatasaray' => ['uz' => 'Galatasaray', 'ru' => 'Галатасарай', 'es' => 'Galatasaray', 'ar' => 'غلطة سراي'],
            'Al Hilal' => ['uz' => 'Al-Hilol', 'ru' => 'Аль-Хиляль', 'es' => 'Al-Hilal', 'ar' => 'الهلال'],
            'Al Nassr' => ['uz' => 'Al-Nasr', 'ru' => 'Аль-Наср', 'es' => 'Al-Nassr', 'ar' => 'النصر'],
            'Pakhtakor' => ['uz' => 'Paxtakor', 'ru' => 'Пахтакор', 'es' => 'Pakhtakor', 'ar' => 'باختاكور'],
            'Nasaf' => ['uz' => 'Nasaf', 'ru' => 'Насаф', 'es' => 'Nasaf', 'ar' => 'نسف'],
            'Brighton & Hove Albion' => ['uz' => 'Brayton', 'ru' => 'Брайтон', 'es' => 'Brighton', 'ar' => 'برايتون'],
            'Crystal Palace' => ['uz' => 'Kristal Pelas', 'ru' => 'Кристал Пэлас', 'es' => 'Crystal Palace', 'ar' => 'كريستال بالاس'],
            'Nottingham Forest' => ['uz' => 'Nottingem Forest', 'ru' => 'Ноттингем Форест', 'es' => 'Nottingham Forest', 'ar' => 'نوتنغهام فورست'],
            'Wolverhampton Wanderers' => ['uz' => 'Vulverxempton', 'ru' => 'Вулверхэмптон', 'es' => 'Wolverhampton', 'ar' => 'وولفرهامبتون'],
            'Leeds United' => ['uz' => 'Lids Yunayted', 'ru' => 'Лидс Юнайтед', 'es' => 'Leeds United', 'ar' => 'ليدز يونايتد'],
            'Villarreal' => ['uz' => 'Vilyarreal', 'ru' => 'Вильярреал', 'es' => 'Villarreal', 'ar' => 'فياريال'],
            'Real Betis' => ['uz' => 'Betis', 'ru' => 'Бетис', 'es' => 'Real Betis', 'ar' => 'ريال بيتيس'],
            'Celta Vigo' => ['uz' => 'Selta', 'ru' => 'Сельта', 'es' => 'Celta de Vigo', 'ar' => 'سيلتا فيغو'],
            'Girona' => ['uz' => 'Jirona', 'ru' => 'Жирона', 'es' => 'Girona', 'ar' => 'جيرونا'],
            'Atalanta' => ['uz' => 'Atalanta', 'ru' => 'Аталанта', 'es' => 'Atalanta', 'ar' => 'أتالانتا'],
            'Fiorentina' => ['uz' => 'Fiorentina', 'ru' => 'Фиорентина', 'es' => 'Fiorentina', 'ar' => 'فيورنتينا'],
            'Bologna' => ['uz' => 'Bolonya', 'ru' => 'Болонья', 'es' => 'Bolonia', 'ar' => 'بولونيا'],
            'Torino' => ['uz' => 'Torino', 'ru' => 'Торино', 'es' => 'Torino', 'ar' => 'تورينو'],
            'VfB Stuttgart' => ['uz' => 'Shtutgart', 'ru' => 'Штутгарт', 'es' => 'Stuttgart', 'ar' => 'شتوتغارت'],
            'Eintracht Frankfurt' => ['uz' => 'Ayntraxt Frankfurt', 'ru' => 'Айнтрахт Франкфурт', 'es' => 'Eintracht Fráncfort', 'ar' => 'آينتراخت فرانكفورت'],
            'Borussia Monchengladbach' => ['uz' => 'Borussiya Myonxengladbax', 'ru' => 'Боруссия Мёнхенгладбах', 'es' => 'Borussia Mönchengladbach', 'ar' => 'بوروسيا مونشنغلادباخ'],
            'Werder Bremen' => ['uz' => 'Verder Bremen', 'ru' => 'Вердер Бремен', 'es' => 'Werder Bremen', 'ar' => 'فيردر بريمن'],
            'AS Monaco' => ['uz' => 'Monako', 'ru' => 'Монако', 'es' => 'Mónaco', 'ar' => 'موناكو'],
            'Lille' => ['uz' => 'Lill', 'ru' => 'Лилль', 'es' => 'Lille', 'ar' => 'ليل'],
            'PSV Eindhoven' => ['uz' => 'PSV', 'ru' => 'ПСВ', 'es' => 'PSV Eindhoven', 'ar' => 'بي إس في'],
            'Feyenoord' => ['uz' => 'Feyenord', 'ru' => 'Фейеноорд', 'es' => 'Feyenoord', 'ar' => 'فاينورد'],
            'Sporting CP' => ['uz' => 'Sporting', 'ru' => 'Спортинг', 'es' => 'Sporting de Portugal', 'ar' => 'سبورتينغ لشبونة'],
            'Fenerbahce' => ['uz' => 'Fenerbahche', 'ru' => 'Фенербахче', 'es' => 'Fenerbahce', 'ar' => 'فنربخشة'],
            'Besiktas' => ['uz' => 'Beshiktash', 'ru' => 'Бешикташ', 'es' => 'Besiktas', 'ar' => 'بشيكتاش'],
            'Shakhtar Donetsk' => ['uz' => 'Shaxtyor', 'ru' => 'Шахтёр Донецк', 'es' => 'Shakhtar Donetsk', 'ar' => 'شاختار دونيتسك'],
            'Red Bull Salzburg' => ['uz' => 'Salsburg', 'ru' => 'Ред Булл Зальцбург', 'es' => 'Red Bull Salzburgo', 'ar' => 'ريد بُل سالزبورغ'],
            'Al Ittihad' => ['uz' => 'Al-Ittihod', 'ru' => 'Аль-Иттихад', 'es' => 'Al-Ittihad', 'ar' => 'الاتحاد'],
            'Al Ahli' => ['uz' => 'Al-Ahli', 'ru' => 'Аль-Ахли', 'es' => 'Al-Ahli', 'ar' => 'الأهلي'],
            'Urawa Red Diamonds' => ['uz' => 'Urava Red Dayamonds', 'ru' => 'Урава Ред Даймондс', 'es' => 'Urawa Red Diamonds', 'ar' => 'أوراوا ريد دايموندز'],
            'Navbahor' => ['uz' => 'Navbahor', 'ru' => 'Навбахор', 'es' => 'Navbahor', 'ar' => 'نوبهار'],
            'AGMK' => ['uz' => 'AGMK', 'ru' => 'АГМК', 'es' => 'AGMK', 'ar' => 'أ ج م ك'],
        ],

        /* ── Umumiy sport terminologiyasi ── */
        'terms' => [
            'match' => ['uz' => 'o\'yin', 'ru' => 'матч', 'es' => 'partido', 'ar' => 'مباراة'],
            'goal' => ['uz' => 'gol', 'ru' => 'гол', 'es' => 'gol', 'ar' => 'هدف'],
            'assist' => ['uz' => 'uzatma (assist)', 'ru' => 'голевая передача', 'es' => 'asistencia', 'ar' => 'تمريرة حاسمة'],
            'penalty' => ['uz' => 'penalti', 'ru' => 'пенальти', 'es' => 'penalti', 'ar' => 'ركلة جزاء'],
            'free kick' => ['uz' => 'erkin zarba', 'ru' => 'штрафной удар', 'es' => 'tiro libre', 'ar' => 'ركلة حرة'],
            'corner kick' => ['uz' => 'burchak zarbasi', 'ru' => 'угловой', 'es' => 'saque de esquina', 'ar' => 'ركلة ركنية'],
            'offside' => ['uz' => 'ofsayd', 'ru' => 'офсайд', 'es' => 'fuera de juego', 'ar' => 'تسلل'],
            'yellow card' => ['uz' => 'sariq kartochka', 'ru' => 'жёлтая карточка', 'es' => 'tarjeta amarilla', 'ar' => 'بطاقة صفراء'],
            'red card' => ['uz' => 'qizil kartochka', 'ru' => 'красная карточка', 'es' => 'tarjeta roja', 'ar' => 'بطاقة حمراء'],
            'hat-trick' => ['uz' => 'xet-trik', 'ru' => 'хет-трик', 'es' => 'triplete', 'ar' => 'هاتريك'],
            'clean sheet' => ['uz' => 'quruq hisob', 'ru' => '«сухой» матч', 'es' => 'portería a cero', 'ar' => 'شباك نظيفة'],
            'own goal' => ['uz' => 'o\'z darvozasiga gol', 'ru' => 'автогол', 'es' => 'autogol', 'ar' => 'هدف في مرماه'],
            'draw' => ['uz' => 'durrang', 'ru' => 'ничья', 'es' => 'empate', 'ar' => 'تعادل'],
            'extra time' => ['uz' => 'qo\'shimcha vaqt', 'ru' => 'дополнительное время', 'es' => 'prórroga', 'ar' => 'وقت إضافي'],
            'stoppage time' => ['uz' => 'qo\'shilgan vaqt', 'ru' => 'компенсированное время', 'es' => 'tiempo añadido', 'ar' => 'الوقت بدل الضائع'],
            'penalty shootout' => ['uz' => 'penaltilar seriyasi', 'ru' => 'серия пенальти', 'es' => 'tanda de penaltis', 'ar' => 'ركلات الترجيح'],
            'first half' => ['uz' => 'birinchi bo\'lim', 'ru' => 'первый тайм', 'es' => 'primera parte', 'ar' => 'الشوط الأول'],
            'second half' => ['uz' => 'ikkinchi bo\'lim', 'ru' => 'второй тайм', 'es' => 'segunda parte', 'ar' => 'الشوط الثاني'],
            'goalkeeper' => ['uz' => 'darvozabon', 'ru' => 'вратарь', 'es' => 'portero', 'ar' => 'حارس مرمى'],
            'defender' => ['uz' => 'himoyachi', 'ru' => 'защитник', 'es' => 'defensa', 'ar' => 'مدافع'],
            'midfielder' => ['uz' => 'yarim himoyachi', 'ru' => 'полузащитник', 'es' => 'centrocampista', 'ar' => 'لاعب وسط'],
            'forward' => ['uz' => 'hujumchi', 'ru' => 'нападающий', 'es' => 'delantero', 'ar' => 'مهاجم'],
            'substitute' => ['uz' => 'zaxiradagi o\'yinchi', 'ru' => 'запасной', 'es' => 'suplente', 'ar' => 'بديل'],
            'head coach' => ['uz' => 'bosh murabbiy', 'ru' => 'главный тренер', 'es' => 'entrenador', 'ar' => 'المدرب'],
            'referee' => ['uz' => 'hakam', 'ru' => 'судья', 'es' => 'árbitro', 'ar' => 'حكم'],
            'VAR' => ['uz' => 'VAR', 'ru' => 'ВАР', 'es' => 'VAR', 'ar' => 'تقنية الفيديو'],
            'squad' => ['uz' => 'tarkib', 'ru' => 'состав', 'es' => 'plantilla', 'ar' => 'التشكيلة'],
            'starting lineup' => ['uz' => 'asosiy tarkib', 'ru' => 'стартовый состав', 'es' => 'once inicial', 'ar' => 'التشكيلة الأساسية'],
            'transfer' => ['uz' => 'transfer', 'ru' => 'трансфер', 'es' => 'fichaje', 'ar' => 'انتقال'],
            'transfer window' => ['uz' => 'transfer oynasi', 'ru' => 'трансферное окно', 'es' => 'mercado de fichajes', 'ar' => 'فترة الانتقالات'],
            'contract' => ['uz' => 'shartnoma', 'ru' => 'контракт', 'es' => 'contrato', 'ar' => 'عقد'],
            'loan' => ['uz' => 'ijaraga', 'ru' => 'аренда', 'es' => 'cesión', 'ar' => 'إعارة'],
            'injury' => ['uz' => 'jarohat', 'ru' => 'травма', 'es' => 'lesión', 'ar' => 'إصابة'],
            'standings' => ['uz' => 'turnir jadvali', 'ru' => 'турнирная таблица', 'es' => 'clasificación', 'ar' => 'جدول الترتيب'],
            'matchday' => ['uz' => 'tur', 'ru' => 'тур', 'es' => 'jornada', 'ar' => 'الجولة'],
            'group stage' => ['uz' => 'guruh bosqichi', 'ru' => 'групповой этап', 'es' => 'fase de grupos', 'ar' => 'دور المجموعات'],
            'round of 16' => ['uz' => '1/8 final', 'ru' => '1/8 финала', 'es' => 'octavos de final', 'ar' => 'دور الـ16'],
            'quarter-final' => ['uz' => 'chorak final', 'ru' => 'четвертьфинал', 'es' => 'cuartos de final', 'ar' => 'ربع النهائي'],
            'semi-final' => ['uz' => 'yarim final', 'ru' => 'полуфинал', 'es' => 'semifinal', 'ar' => 'نصف النهائي'],
            'final' => ['uz' => 'final', 'ru' => 'финал', 'es' => 'final', 'ar' => 'النهائي'],
            'derby' => ['uz' => 'derbi', 'ru' => 'дерби', 'es' => 'derbi', 'ar' => 'ديربي'],
            'home match' => ['uz' => 'uydagi o\'yin', 'ru' => 'домашний матч', 'es' => 'partido en casa', 'ar' => 'مباراة على أرضه'],
            'away match' => ['uz' => 'mehmondagi o\'yin', 'ru' => 'выездной матч', 'es' => 'partido a domicilio', 'ar' => 'مباراة خارج أرضه'],
            'stadium' => ['uz' => 'stadion', 'ru' => 'стадион', 'es' => 'estadio', 'ar' => 'ملعب'],
            'season' => ['uz' => 'mavsum', 'ru' => 'сезон', 'es' => 'temporada', 'ar' => 'الموسم'],
            'title' => ['uz' => 'chempionlik', 'ru' => 'чемпионство', 'es' => 'título', 'ar' => 'اللقب'],
            'relegation' => ['uz' => 'pastki ligaga tushish', 'ru' => 'вылет', 'es' => 'descenso', 'ar' => 'الهبوط'],
            'promotion' => ['uz' => 'yuqori ligaga chiqish', 'ru' => 'выход в высший дивизион', 'es' => 'ascenso', 'ar' => 'الصعود'],
            'top scorer' => ['uz' => 'eng yaxshi bombardir', 'ru' => 'лучший бомбардир', 'es' => 'máximo goleador', 'ar' => 'الهداف'],
            'live broadcast' => ['uz' => 'jonli efir', 'ru' => 'прямая трансляция', 'es' => 'transmisión en directo', 'ar' => 'بث مباشر'],
            'highlights' => ['uz' => 'eng qizizqarli lahzalar', 'ru' => 'обзор матча', 'es' => 'resumen', 'ar' => 'أبرز اللقطات'],
            'friendly match' => ['uz' => 'o\'rtoqlik uchrashuvi', 'ru' => 'товарищеский матч', 'es' => 'partido amistoso', 'ar' => 'مباراة ودية'],
            'qualifier' => ['uz' => 'saralash o\'yini', 'ru' => 'отборочный матч', 'es' => 'partido de clasificación', 'ar' => 'مباراة تصفيات'],
            'national team' => ['uz' => 'terma jamoa', 'ru' => 'сборная', 'es' => 'selección', 'ar' => 'المنتخب'],
            'captain' => ['uz' => 'kapitan', 'ru' => 'капитан', 'es' => 'capitán', 'ar' => 'قائد الفريق'],
            'fans' => ['uz' => 'muxlislar', 'ru' => 'болельщики', 'es' => 'aficionados', 'ar' => 'الجماهير'],
            'possession' => ['uz' => 'to\'p nazorati', 'ru' => 'владение мячом', 'es' => 'posesión', 'ar' => 'الاستحواذ'],
            'shot on target' => ['uz' => 'darvoza tomon zarba', 'ru' => 'удар в створ', 'es' => 'tiro a puerta', 'ar' => 'تسديدة على المرمى'],
            'save' => ['uz' => 'to\'xtatilgan zarba', 'ru' => 'сейв', 'es' => 'parada', 'ar' => 'تصدٍ'],
            'foul' => ['uz' => 'qoida buzish', 'ru' => 'фол', 'es' => 'falta', 'ar' => 'مخالفة'],
            'injury time goal' => ['uz' => 'qo\'shilgan vaqtdagi gol', 'ru' => 'гол в компенсированное время', 'es' => 'gol en el descuento', 'ar' => 'هدف في الوقت بدل الضائع'],
            'comeback' => ['uz' => 'orqadan qaytish', 'ru' => 'камбэк', 'es' => 'remontada', 'ar' => 'ريمونتادا'],
            'winning streak' => ['uz' => 'g\'alabalar seriyasi', 'ru' => 'победная серия', 'es' => 'racha de victorias', 'ar' => 'سلسلة انتصارات'],
            'playoff' => ['uz' => 'pley-off', 'ru' => 'плей-офф', 'es' => 'eliminatoria', 'ar' => 'الأدوار الإقصائية'],
            'aggregate score' => ['uz' => 'ikki o\'yin yakuni', 'ru' => 'по сумме двух матчей', 'es' => 'marcador global', 'ar' => 'مجموع المباراتين'],
            'away goals' => ['uz' => 'mehmonda urilgan gollar', 'ru' => 'голы на выезде', 'es' => 'goles de visitante', 'ar' => 'أهداف خارج الأرض'],
            'free agent' => ['uz' => 'erkin agent', 'ru' => 'свободный агент', 'es' => 'agente libre', 'ar' => 'لاعب حر'],
            'release clause' => ['uz' => 'shartnomani bekor qilish bandi', 'ru' => 'отступные', 'es' => 'cláusula de rescisión', 'ar' => 'الشرط الجزائي'],
            'medical' => ['uz' => 'tibbiy ko\'rik', 'ru' => 'медосмотр', 'es' => 'reconocimiento médico', 'ar' => 'الفحص الطبي'],
            'suspension' => ['uz' => 'diskvalifikatsiya', 'ru' => 'дисквалификация', 'es' => 'sanción', 'ar' => 'الإيقاف'],
            'youth academy' => ['uz' => 'navqiron akademiya', 'ru' => 'молодёжная академия', 'es' => 'cantera', 'ar' => 'أكاديمية الشباب'],
            'pre-season' => ['uz' => 'mavsumoldi', 'ru' => 'предсезонка', 'es' => 'pretemporada', 'ar' => 'الإعداد للموسم'],
            'matchweek' => ['uz' => 'tur hafta', 'ru' => 'игровая неделя', 'es' => 'jornada', 'ar' => 'أسبوع المباريات'],
            'goal difference' => ['uz' => 'gollar farqi', 'ru' => 'разница мячей', 'es' => 'diferencia de goles', 'ar' => 'فارق الأهداف'],
            'points' => ['uz' => 'ochko', 'ru' => 'очки', 'es' => 'puntos', 'ar' => 'نقاط'],
            'league leader' => ['uz' => 'liga yetakchisi', 'ru' => 'лидер чемпионата', 'es' => 'líder de la liga', 'ar' => 'متصدر الدوري'],
        ],
    ],

    /*
    | Xatolikdan keyin qayta urinish. Job (keyingi faza) shu qiymatlarni
    | o'qiydi: TranslationException::isRetryable() true bo'lsa release(),
    | max_attempts ga yetganda fail().
    |
    | backoff — urinish raqamiga mos kutish (sekund). 429 holatida API ning
    | Retry-After sarlavhasi USTUNLIK qiladi; bu massiv faqat zaxira.
    | Oraliqlar ataylab katta: rate limit bir necha daqiqada tiklanadi va
    | tez-tez urinish faqat limitni yana yeb qo'yadi.
    */
    'retry' => [
        'max_attempts' => (int) env('TRANSLATION_RETRY_ATTEMPTS', 3),
        'backoff' => [60, 300, 900],
    ],

    /*
    | `imports:reap` — 'processing' holatida qotib qolgan qatorlarni
    | qaytaruvchi buyruq sozlamalari.
    |
    | Bu kalit `ReapStuckImportsCommand` tomonidan O'QILADI, lekin config'da
    | YO'Q edi: ya'ni `REAP_ALERT_THRESHOLD` ni qancha qo'ymang, kod baribir
    | o'zidagi zaxira qiymatni (5) ishlatardi. Aynan shu turdagi "yolg'on
    | ishonch" bu loyihada bir necha marta uchragan — shuning uchun kodda
    | o'qiladigan har bir kalit shu faylda ham bo'lishi SHART.
    */
    'reaper' => [
        /*
        | Bir yurishda shuncha yoki undan ko'p qotgan qator topilsa,
        | ogohlantirish yuboriladi (Telegram + log).
        |
        | Past qo'ysangiz shovqin ko'payadi, baland qo'ysangiz worker butunlay
        | o'lgani bilinmay qolishi mumkin.
        */
        'alert_threshold' => (int) env('TRANSLATION_REAPER_ALERT_THRESHOLD', 5),
    ],

    /*
    | Bitta `news:translate` yurishida navbatga qo'yiladigan maqsimal import.
    |
    | XARAJATNI CHEKLAYDIGAN ASOSIY TUTQICH. Dispatcher har 10 daqiqada
    | ishlaydi, demak sutkalik yuqori chegara = limit × 144.
    |
    | Bu kalit `TranslateImportsCommand` tomonidan o'qiladi. Ilgari u faqat
    | ikkinchi argumentdagi zaxira qiymatga tushardi (config'da kalit YO'Q edi),
    | ya'ni `.env` dagi TRANSLATION_DISPATCH_LIMIT HECH NARSAGA ta'sir
    | qilmasdi — operator "cheklab qo'ydim" deb o'ylab, aslida 20 da qolaverardi.
    */
    'dispatch_limit' => (int) env('TRANSLATION_DISPATCH_LIMIT', 20),

    /*
    | Tarjima qilingan maqola qaysi holatda yaratilsin.
    |
    | 'published' — darhol saytda ko'rinadi (sukut, n8n yo'li ham shunday edi).
    | 'draft'     — admin qo'lda tasdiqlamaguncha ko'rinmaydi. Yangi manba
    |               qo'shganda yoki prompt o'zgartirganda shu bilan sinab ko'ring:
    |               sifatsiz tarjima to'g'ridan-to'g'ri saytga chiqib ketmaydi.
    |
    | `TranslateNewsImportJob::persist()` o'qiydi.
    */
    'publish_status' => (string) env('TRANSLATION_PUBLISH_STATUS', 'published'),

    /*
    | Tashqi (to'liq URL) rasm manzili `news.image_path` ga yozilsinmi.
    |
    | SUKUT `true` — News::getImageUrlAttribute() TUZATILGANDAN KEYIN.
    |
    | Ilgari sukut `false` edi, chunki accessor qiymatni shart tekshirmasdan
    | `asset('storage/'.$this->image_path)` ga uzatardi va to'liq URL yozilsa
    | sahifada `https://sporttv.pro/storage/https://cdn.../photo.jpg` degan
    | SINGAN havola chiqardi. Endi accessor `str_starts_with($path, 'http')`
    | ni tekshiradi va tashqi URL'ni o'zgartirmasdan qaytaradi.
    |
    | `false` qilish MUMKIN — unda URL `news_imports.metadata.source_image_url`
    | da saqlanib qoladi va maqola rasmsiz chiqadi.
    |
    | KELAJAK: eng to'g'ri yechim — rasmni hotlink qilish emas, storage'ga
    | yuklab olish (DownloadImageJob). Hotlink manba sayti rasmni o'chirsa
    | yoki referer bo'yicha bloklasa sinadi, va ularning trafigini sarflaydi.
    |
    | `TranslateNewsImportJob::imagePathFor()` o'qiydi.
    */
    'store_remote_image_url' => (bool) env('TRANSLATION_STORE_REMOTE_IMAGE_URL', true),

    /*
    |--------------------------------------------------------------------------
    | Batch API — 50% arzon tarjima
    |--------------------------------------------------------------------------
    |
    | Batch barcha token narxini YARMIGA tushiradi. Evaziga natija darhol
    | kelmaydi (odatda 1 soat, kafolat — 24 soat); bizda bu muhim emas,
    | chunki `news:parse` baribir davriy ishlaydi.
    |
    |   php artisan news:translate --batch        → yuboradi
    |   php artisan translation:collect-batches   → natijani yozadi (cron)
    |
    | OGOHLANTIRISH: `enabled = true` qilsangiz `translation:collect-batches`
    | cron'da ishlayotgan bo'lishi SHART. Ishlamasa batch yuboriladi, PULI
    | TO'LANADI, lekin natija saytga hech qachon chiqmaydi. Jadval
    | `routes/console.php` da — har 15 daqiqada.
    */
    'batch' => [
        /*
        | true  → `news:translate` bayroqsiz ham batch yo'lidan yuboradi.
        | false → sync yo'l; `--batch` bayrog'i baribir ishlayveradi.
        |
        | Sukut false: to'g'ri ishlashi uchun collect cron'i kerak, shuning
        | uchun operator uni ONGLI ravishda yoqsin.
        */
        'enabled' => (bool) env('TRANSLATION_BATCH_ENABLED', false),

        /*
        | Bitta batch'ga nechta maqola kiradi (`--limit` berilmaganda).
        | Batch yo'lida `dispatch_limit` emas, aynan shu ishlatiladi: batch
        | ikki barobar arzon bo'lgani uchun partiya kattaroq bo'lishi mantiqiy.
        */
        'size' => (int) env('TRANSLATION_BATCH_SIZE', 20),
    ],

];
