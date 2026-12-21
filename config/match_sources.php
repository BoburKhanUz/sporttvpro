<?php

/*
 * TheSportsDB API (https://www.thesportsdb.com)
 *
 * DIQQAT — bepul kalit "3" BUTUNLAY O'CHIRILGAN (jonli tekshirildi, API javobi:
 * "The old '3' Free Sports API key is permanently disabled"). Yangi test kaliti — "123",
 * lekin bepul tarif qattiq kesilgan: jadval javoblari 5 qator bilan cheklangan,
 * eventsnextleague esa atigi 1 ta match qaytaradi.
 *
 * Shuning uchun TheSportsDB endi ASOSIY manba EMAS — u faqat logo/metadata uchun
 * zaxira sifatida ishlatiladi. Matchlarning asosiy manbasi ESPN public JSON
 * (app/Services/SportsData/) bo'ladi.
 *
 * Kalitni env orqali almashtirish mumkin: THESPORTSDB_BASE
 * (pulli kalit olinsa — faqat .env dagi URL ni yangilash kifoya).
 *
 * League ID larni: https://www.thesportsdb.com/api/v1/json/123/all_leagues.php dan topish mumkin
 *
 * sports_category_id — bizning DB dagi SportsCategory.id lari:
 *   1=Football, 2=Basketball, 3=Tennis, 4=Hockey,
 *   5=Boxing/MMA, 6=Cricket, 7=Motorsport, 8=Esports,
 *   9=Formula1, 10=Rugby, 11=Golf, 12=AmericanFootball,
 *   13=Athletics, 14=Wrestling, 15=Volleyball, 16=Cycling,
 *   17=Baseball, 18=Swimming, 19=WinterSports, 20=TableTennis
 */

return [

    'api_base' => env('THESPORTSDB_BASE', 'https://www.thesportsdb.com/api/v1/json/123'),
    'fetch_days' => 7,   // bugundan necha kun oldinga fixture olish
    'timeout' => 15,

    'leagues' => [

        // ── Football ──────────────────────────────────────────────────────────
        ['id' => 4328, 'name' => 'Premier League',     'sports_category_id' => 1],
        ['id' => 4335, 'name' => 'La Liga',             'sports_category_id' => 1],
        ['id' => 4331, 'name' => 'Bundesliga',          'sports_category_id' => 1],
        ['id' => 4332, 'name' => 'Serie A',             'sports_category_id' => 1],
        ['id' => 4334, 'name' => 'Ligue 1',             'sports_category_id' => 1],
        ['id' => 4480, 'name' => 'UEFA Champions League', 'sports_category_id' => 1],
        ['id' => 4481, 'name' => 'UEFA Europa League',  'sports_category_id' => 1],

        // ── Basketball ────────────────────────────────────────────────────────
        ['id' => 4387, 'name' => 'NBA',                 'sports_category_id' => 2],
        ['id' => 4422, 'name' => 'EuroLeague',          'sports_category_id' => 2],

        // ── Tennis ────────────────────────────────────────────────────────────
        ['id' => 4658, 'name' => 'ATP Tour',            'sports_category_id' => 3],
        ['id' => 4659, 'name' => 'WTA Tour',            'sports_category_id' => 3],

        // ── Hockey (Ice) ──────────────────────────────────────────────────────
        ['id' => 4380, 'name' => 'NHL',                 'sports_category_id' => 4],

        // ── American Football ─────────────────────────────────────────────────
        ['id' => 4391, 'name' => 'NFL',                 'sports_category_id' => 12],

        // ── Baseball ─────────────────────────────────────────────────────────
        ['id' => 4424, 'name' => 'MLB',                 'sports_category_id' => 17],

        // ── Rugby ─────────────────────────────────────────────────────────────
        ['id' => 4515, 'name' => 'Six Nations',         'sports_category_id' => 10],
        ['id' => 4711, 'name' => 'Rugby Championship',  'sports_category_id' => 10],

        // ── Cricket ───────────────────────────────────────────────────────────
        ['id' => 4450, 'name' => 'IPL',                 'sports_category_id' => 6],
        ['id' => 4451, 'name' => 'ICC World Cup',       'sports_category_id' => 6],

        // ── Formula 1 ─────────────────────────────────────────────────────────
        ['id' => 4370, 'name' => 'Formula 1',           'sports_category_id' => 9],

        // ── MMA / Boxing ──────────────────────────────────────────────────────
        ['id' => 4443, 'name' => 'UFC',                 'sports_category_id' => 5],

        // ── Golf ──────────────────────────────────────────────────────────────
        ['id' => 4453, 'name' => 'PGA Tour',            'sports_category_id' => 11],

    ],
];
