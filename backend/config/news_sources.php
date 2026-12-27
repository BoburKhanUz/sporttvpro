<?php

/*
 | sport — sports_categories.slug. ID emas: raqam bazadan bazaga farq qiladi va
 | maqolalar begona sportga tushib qolardi (yoki seeder FK xatosi berardi).
 |
 | news_category_id — DB (news_categories.id):
 |  1=Transfers  2=MatchResults  3=Interviews  4=BreakingNews
 */

return [

    'sources' => [

        // ══════════════════════════════════════════════════════════════════════
        // ARALASH SPORT — `sport` null: bitta lentada futbol, xokkey, basketbol
        // aralash keladi, bittasiga bog'lansa qolgani noto'g'ri bo'limga tushardi
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Sports.ru',
            'rss' => 'https://www.sports.ru/rss/all_news.xml',
            'language' => 'ru',
            'sport' => null,
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // FOOTBALL  (sport: football)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Tribuna.uz – Futbol',
            'rss' => 'https://tribuna.uz/rss.xml',
            'language' => 'uz',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'The Guardian – Football',
            'rss' => 'https://www.theguardian.com/football/rss',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'AS – Soccer',
            'rss' => 'https://feeds.as.com/mrss-s/pages/as/site/en.as.com/section/soccer/portada/',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Football Italia',
            'rss' => 'https://football-italia.net/feed/',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Football365',
            'rss' => 'https://www.football365.com/feed',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'TeamTalk',
            'rss' => 'https://www.teamtalk.com/feed',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Mundo Deportivo – Fútbol',
            'rss' => 'https://www.mundodeportivo.com/rss/futbol.xml',
            'language' => 'es',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'BBC Sport – Football',
            'rss' => 'https://feeds.bbci.co.uk/sport/football/rss.xml',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Soccer',
            'rss' => 'https://www.espn.com/espn/rss/soccer/news',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Sky Sports – Football',
            'rss' => 'https://www.skysports.com/rss/12040',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Goal.com – Football',
            'rss' => 'https://www.goal.com/feeds/en/news',
            'language' => 'en',
            'sport' => 'football',
            'news_category_id' => null,
            'enabled' => false, // intermittent — check before enabling
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // FORMULA 1  (sport: formula-1)   ← Alohida kategoriya
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Formula1.com',
            'rss' => 'https://www.formula1.com/en/latest/all.xml',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['formula-1'],
        ],
        [
            'name' => 'Motorsport.com – F1',
            'rss' => 'https://www.motorsport.com/rss/f1/news/',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['formula-1'],
        ],
        [
            'name' => 'The Race',
            'rss' => 'https://www.the-race.com/rss/',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'BBC Sport – Formula 1',
            'rss' => 'https://feeds.bbci.co.uk/sport/formula1/rss.xml',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['formula-1'],
        ],
        [
            'name' => 'ESPN – F1',
            'rss' => 'https://www.espn.com/espn/rss/f1/news',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['formula-1'],
        ],
        [
            'name' => 'Autosport – F1',
            'rss' => 'https://www.autosport.com/rss/f1/news/',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['formula-1'],
        ],
        [
            'name' => 'RaceFans – F1',
            'rss' => 'https://www.racefans.net/feed/',
            'language' => 'en',
            'sport' => 'formula-1',
            'news_category_id' => null,
            'enabled' => false, // lenta XML i buzuq (2026-12-26)
            'default_tags' => ['formula-1'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // RUGBY  (sport: rugby)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Rugby Union',
            'rss' => 'https://feeds.bbci.co.uk/sport/rugby-union/rss.xml',
            'language' => 'en',
            'sport' => 'rugby',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['rugby-union'],
        ],
        [
            'name' => 'BBC Sport – Rugby League',
            'rss' => 'https://feeds.bbci.co.uk/sport/rugby-league/rss.xml',
            'language' => 'en',
            'sport' => 'rugby',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['rugby-league'],
        ],
        [
            'name' => 'ESPN – Rugby',
            'rss' => 'https://www.espn.com/espn/rss/rugby/news',
            'language' => 'en',
            'sport' => 'rugby',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Sky Sports – Rugby',
            'rss' => 'https://www.skysports.com/rss/12124',
            'language' => 'en',
            'sport' => 'rugby',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // BASKETBALL  (sport: basketball)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'ESPN – NBA',
            'rss' => 'https://www.espn.com/espn/rss/nba/news',
            'language' => 'en',
            'sport' => 'basketball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nba'],
        ],
        [
            'name' => 'BBC Sport – Basketball',
            'rss' => 'https://feeds.bbci.co.uk/sport/basketball/rss.xml',
            'language' => 'en',
            'sport' => 'basketball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            // ⚠ O'CHIRILGAN — URL NOTO'G'RI.
            // 'https://www.skysports.com/rss/12040' — bu Sky Sports'ning
            // FUTBOL lentasi ("Sky Sports – Football" bilan bir xil URL).
            // Nusxa-ko'chirishda URL almashtirilmagan: basketbol maqolalari
            // HECH QACHON kelmagan, futbol maqolalari esa ikki marta
            // so'ralib, "Basketball" deb teglanardi.
            // To'g'ri URL topilgandan keyin enabled => true qilinsin.
            'name' => 'Sky Sports – Basketball',
            'rss' => 'https://www.skysports.com/rss/12040-BROKEN',
            'language' => 'en',
            'sport' => 'basketball',
            'news_category_id' => null,
            'enabled' => false, // Football bilan overlap bo'lishi mumkin
            'default_tags' => ['nba'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // TENNIS  (sport: tennis)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Tennis',
            'rss' => 'https://feeds.bbci.co.uk/sport/tennis/rss.xml',
            'language' => 'en',
            'sport' => 'tennis',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Tennis',
            'rss' => 'https://www.espn.com/espn/rss/tennis/news',
            'language' => 'en',
            'sport' => 'tennis',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'TennisWorld USA',
            'rss' => 'https://www.tennisworldusa.org/feeds/news/',
            'language' => 'en',
            'sport' => 'tennis',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // GOLF  (sport: golf)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Golf',
            'rss' => 'https://feeds.bbci.co.uk/sport/golf/rss.xml',
            'language' => 'en',
            'sport' => 'golf',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Golf',
            'rss' => 'https://www.espn.com/espn/rss/golf/news',
            'language' => 'en',
            'sport' => 'golf',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Sky Sports – Golf',
            'rss' => 'https://www.skysports.com/rss/12178',
            'language' => 'en',
            'sport' => 'golf',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // AMERICAN FOOTBALL / NFL  (sport: american-football)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'ProFootballTalk',
            'rss' => 'https://profootballtalk.nbcsports.com/feed/',
            'language' => 'en',
            'sport' => 'american-football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nfl'],
        ],
        [
            'name' => 'ESPN – NFL',
            'rss' => 'https://www.espn.com/espn/rss/nfl/news',
            'language' => 'en',
            'sport' => 'american-football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nfl'],
        ],
        [
            'name' => 'BBC Sport – American Football',
            'rss' => 'https://feeds.bbci.co.uk/sport/american-football/rss.xml',
            'language' => 'en',
            'sport' => 'american-football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nfl'],
        ],
        [
            'name' => 'CBS Sports – NFL',
            'rss' => 'https://www.cbssports.com/rss/headlines/nfl/',
            'language' => 'en',
            'sport' => 'american-football',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nfl'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // ATHLETICS  (sport: athletics)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Athletics',
            'rss' => 'https://feeds.bbci.co.uk/sport/athletics/rss.xml',
            'language' => 'en',
            'sport' => 'athletics',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Athletics',
            'rss' => 'https://www.espn.com/espn/rss/athletics/news',
            'language' => 'en',
            'sport' => 'athletics',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'RunnerSpace – Athletics',
            'rss' => 'https://www.runnerspace.com/feed/',
            'language' => 'en',
            'sport' => 'athletics',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['world-athletics'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // WRESTLING  (sport: wrestling)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Flo Wrestling',
            'rss' => 'https://www.flowrestling.org/rss',
            'language' => 'en',
            'sport' => 'wrestling',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['freestyle-wrestling'],
        ],
        [
            'name' => 'WrestlingNews.co',
            'rss' => 'https://wrestlingnews.co/feed/',
            'language' => 'en',
            'sport' => 'wrestling',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Wrestling',
            'rss' => 'https://www.espn.com/espn/rss/wrestling/news',
            'language' => 'en',
            'sport' => 'wrestling',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // VOLLEYBALL  (sport: volleyball)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'VolleyballMag',
            'rss' => 'https://volleyballmag.com/feed/',
            'language' => 'en',
            'sport' => 'volleyball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['fivb'],
        ],
        [
            'name' => 'VolleyCountry',
            'rss' => 'https://www.volleycountry.com/feed/',
            'language' => 'en',
            'sport' => 'volleyball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['fivb'],
        ],
        [
            'name' => 'VolleyCountry Nations',
            'rss' => 'https://www.volleyballworld.com/feed/',
            'language' => 'en',
            'sport' => 'volleyball',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['fivb', 'nations-league'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // CYCLING  (sport: cycling)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Cycling',
            'rss' => 'https://feeds.bbci.co.uk/sport/cycling/rss.xml',
            'language' => 'en',
            'sport' => 'cycling',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'CyclingNews',
            'rss' => 'https://www.cyclingnews.com/rss.xml',
            'language' => 'en',
            'sport' => 'cycling',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'VeloNews',
            'rss' => 'https://www.velonews.com/feed/',
            'language' => 'en',
            'sport' => 'cycling',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // BASEBALL  (sport: baseball)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'ESPN – MLB',
            'rss' => 'https://www.espn.com/espn/rss/mlb/news',
            'language' => 'en',
            'sport' => 'baseball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['mlb'],
        ],
        [
            'name' => 'BBC Sport – Baseball',
            'rss' => 'https://feeds.bbci.co.uk/sport/baseball/rss.xml',
            'language' => 'en',
            'sport' => 'baseball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['mlb'],
        ],
        [
            'name' => 'CBS Sports – MLB',
            'rss' => 'https://www.cbssports.com/rss/headlines/mlb/',
            'language' => 'en',
            'sport' => 'baseball',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['mlb'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // BOXING / MMA  (sport: boxing)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'MMA Fighting',
            'rss' => 'https://www.mmafighting.com/rss/index.xml',
            'language' => 'en',
            'sport' => 'boxing',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Sherdog',
            'rss' => 'https://www.sherdog.com/rss/news.xml',
            'language' => 'en',
            'sport' => 'boxing',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'BBC Sport – Boxing',
            'rss' => 'https://feeds.bbci.co.uk/sport/boxing/rss.xml',
            'language' => 'en',
            'sport' => 'boxing',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['boxing'],
        ],
        [
            'name' => 'ESPN – MMA',
            'rss' => 'https://www.espn.com/espn/rss/mma/news',
            'language' => 'en',
            'sport' => 'boxing',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['ufc'],
        ],
        [
            'name' => 'LowKick MMA',
            'rss' => 'https://www.lowkickmma.com/feed/',
            'language' => 'en',
            'sport' => 'boxing',
            'news_category_id' => null,
            'enabled' => false, // sayt 403 qaytaradi (2026-12-26)
            'default_tags' => ['ufc'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // CRICKET  (sport: cricket)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Cricket',
            'rss' => 'https://feeds.bbci.co.uk/sport/cricket/rss.xml',
            'language' => 'en',
            'sport' => 'cricket',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – Cricket (Cricinfo)',
            'rss' => 'https://www.espncricinfo.com/rss/content/story/feeds/0.xml',
            'language' => 'en',
            'sport' => 'cricket',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Cricket Australia',
            'rss' => 'https://www.cricket.com.au/feed/',
            'language' => 'en',
            'sport' => 'cricket',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // MOTORSPORT (MotoGP, NASCAR, WRC)  (sport: motorsport)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Crash.net – Motorsport',
            'rss' => 'https://www.crash.net/rss',
            'language' => 'en',
            'sport' => 'motorsport',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'ESPN – MotoGP',
            'rss' => 'https://www.espn.com/espn/rss/rpm/news',
            'language' => 'en',
            'sport' => 'motorsport',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['motogp'],
        ],
        [
            'name' => 'MotoGP.com',
            'rss' => 'https://www.motogp.com/en/rss/news',
            'language' => 'en',
            'sport' => 'motorsport',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['motogp'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // HOCKEY  (sport: hockey)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'ESPN – NHL',
            'rss' => 'https://www.espn.com/espn/rss/nhl/news',
            'language' => 'en',
            'sport' => 'hockey',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nhl'],
        ],
        [
            // ⚠ O'CHIRILGAN — URL NOTO'G'RI.
            // Bu BBC'ning QISHKI SPORT lentasi ("BBC Sport – Winter Sports"
            // bilan bir xil URL). Xokkey maqolalari hech qachon kelmagan.
            // To'g'ri URL topilgandan keyin enabled => true qilinsin.
            'name' => 'BBC Sport – Ice Hockey',
            'rss' => 'https://feeds.bbci.co.uk/sport/winter-sports/rss.xml-BROKEN',
            'language' => 'en',
            'sport' => 'hockey',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => [],
        ],
        [
            'name' => 'CBS Sports – NHL',
            'rss' => 'https://www.cbssports.com/rss/headlines/nhl/',
            'language' => 'en',
            'sport' => 'hockey',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['nhl'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // SWIMMING  (sport: swimming)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Swimming',
            'rss' => 'https://feeds.bbci.co.uk/sport/swimming/rss.xml',
            'language' => 'en',
            'sport' => 'swimming',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'SwimSwam',
            'rss' => 'https://swimswam.com/feed/',
            'language' => 'en',
            'sport' => 'swimming',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['fina'],
        ],
        [
            'name' => 'Swimming World Magazine',
            'rss' => 'https://www.swimmingworldmagazine.com/news/feed/',
            'language' => 'en',
            'sport' => 'swimming',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // WINTER SPORTS  (sport: winter-sports)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'BBC Sport – Winter Sports',
            'rss' => 'https://feeds.bbci.co.uk/sport/winter-sports/rss.xml',
            'language' => 'en',
            'sport' => 'winter-sports',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'SkiMag',
            'rss' => 'https://www.skimag.com/feed/',
            'language' => 'en',
            'sport' => 'winter-sports',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['alpine-skiing'],
        ],
        [
            'name' => 'Biathlon World',
            'rss' => 'https://biathlonworld.com/news/feed/',
            'language' => 'en',
            'sport' => 'winter-sports',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['biathlon'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // TABLE TENNIS  (sport: table-tennis)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'Butterfly Online – TT News',
            'rss' => 'https://www.butterflyonline.com/feed/',
            'language' => 'en',
            'sport' => 'table-tennis',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['ittf'],
        ],
        [
            'name' => 'Table Tennis England',
            'rss' => 'https://www.tabletennisengland.co.uk/feed/',
            'language' => 'en',
            'sport' => 'table-tennis',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['wtt'],
        ],
        [
            'name' => 'WTT Official',
            'rss' => 'https://www.wtt.com/en/news/rss/',
            'language' => 'en',
            'sport' => 'table-tennis',
            'news_category_id' => null,
            'enabled' => false,
            'default_tags' => ['ittf', 'wtt'],
        ],

        // ══════════════════════════════════════════════════════════════════════
        // ESPORTS  (sport: esports)
        // ══════════════════════════════════════════════════════════════════════

        [
            'name' => 'HLTV',
            'rss' => 'https://www.hltv.org/rss/news',
            'language' => 'en',
            'sport' => 'esports',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => ['cs2'],
        ],
        [
            'name' => 'ESPN – Esports',
            'rss' => 'https://www.espn.com/espn/rss/esports/news',
            'language' => 'en',
            'sport' => 'esports',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],
        [
            'name' => 'Dot Esports',
            'rss' => 'https://dotesports.com/feed',
            'language' => 'en',
            'sport' => 'esports',
            'news_category_id' => null,
            'enabled' => false, // sayt 403 qaytaradi (2026-12-26)
            'default_tags' => [],
        ],
        [
            'name' => 'Dexerto – Esports',
            'rss' => 'https://www.dexerto.com/feed/',
            'language' => 'en',
            'sport' => 'esports',
            'news_category_id' => null,
            'enabled' => true,
            'default_tags' => [],
        ],

    ],

    // ──────────────────────────────────────────────────────────────────────────

    'max_items_per_source' => 5,
    'fetch_timeout' => 20,
    'min_content_length' => 300,
    'user_agent' => 'Mozilla/5.0 (compatible; SportTVBot/1.0; +https://sporttv.pro)',

    // ── Kalit so'z → Tag slug mapping ─────────────────────────────────────────

    'keyword_tags' => [
        // Football
        'premier league' => 'premier-league',
        'epl' => 'premier-league',
        'champions league' => 'champions-league',
        'ucl' => 'champions-league',
        'la liga' => 'la-liga',
        'bundesliga' => 'bundesliga',
        'serie a' => 'serie-a',
        'ligue 1' => 'ligue-1',
        'ligue un' => 'ligue-1',
        'europa league' => 'europa-league',
        'conference league' => 'conference-league',
        'fa cup' => 'fa-cup',
        'euro 20' => 'euro',
        'euros' => 'euro',
        'world cup' => 'world-cup',
        'fifa world cup' => 'world-cup',
        'mls' => 'mls',
        'transfer' => 'transfer-news',
        'signing' => 'transfer-news',
        'deal agreed' => 'transfer-news',
        'fee agreed' => 'transfer-news',

        // Formula 1
        'formula 1' => 'formula-1',
        'formula one' => 'formula-1',
        'grand prix' => 'grand-prix',
        'f1 championship' => 'f1-championship',

        // Rugby
        'six nations' => 'six-nations',
        'rugby world cup' => 'rugby-world-cup',
        'rugby union' => 'rugby-union',
        'rugby league' => 'rugby-league',
        'premiership rugby' => 'premiership-rugby',
        'super rugby' => 'rugby-union',

        // Basketball
        'nba' => 'nba',
        'euroleague' => 'euroleague',
        'ncaa' => 'ncaa',
        'fiba' => 'fiba',

        // Tennis
        'wimbledon' => 'wimbledon',
        'us open tennis' => 'us-open-tennis',
        'us open women' => 'us-open-tennis',
        'us open men' => 'us-open-tennis',
        'french open' => 'french-open',
        'roland garros' => 'french-open',
        'australian open' => 'australian-open',
        'grand slam tennis' => 'grand-slam',
        'atp tour' => 'atp',
        'wta tour' => 'wta',
        'tennis grand slam' => 'grand-slam',

        // Golf
        'the masters' => 'masters',
        'augusta national' => 'masters',
        'ryder cup' => 'ryder-cup',
        'pga tour' => 'pga-tour',
        'the open championship' => 'open-championship',
        'british open' => 'open-championship',
        'liv golf' => 'liv-golf',
        'us pga' => 'pga-tour',
        'us open golf' => 'pga-tour',

        // American Football
        'nfl' => 'nfl',
        'super bowl' => 'super-bowl',
        'nfl playoffs' => 'nfl-playoffs',

        // Athletics
        'olympics' => 'olympics',
        'olympic games' => 'olympics',
        'world athletics' => 'world-athletics',
        'marathon' => 'marathon',
        'diamond league' => 'diamond-league',

        // Wrestling
        'freestyle wrestling' => 'freestyle-wrestling',
        'greco-roman' => 'greco-roman',
        'uww' => 'uww',

        // Volleyball
        'fivb' => 'fivb',
        'nations league' => 'nations-league',
        'beach volleyball' => 'beach-volleyball',

        // Cycling
        'tour de france' => 'tour-de-france',
        'giro d\'italia' => 'giro-ditalia',
        'la vuelta' => 'vuelta',
        'uci world' => 'uci',

        // Baseball
        'mlb' => 'mlb',
        'world series' => 'world-series',

        // Boxing / MMA
        'ufc' => 'ufc',
        'boxing' => 'boxing',
        'heavyweight' => 'heavyweight',
        'mma' => 'ufc',

        // Cricket
        'ipl' => 'ipl',
        'test match' => 'test-cricket',
        'ashes' => 'ashes',
        't20' => 't20',

        // Hockey
        'nhl' => 'nhl',
        'iihf' => 'iihf',

        // Swimming
        'world aquatics' => 'fina',
        'swimming championship' => 'swimming-worlds',

        // Winter Sports
        'alpine skiing' => 'alpine-skiing',
        'biathlon' => 'biathlon',
        'ski jumping' => 'ski-jumping',
        'winter olympics' => 'winter-olympics',

        // Table Tennis
        'ittf' => 'ittf',
        'world table tennis' => 'wtt',

        // Motorsport
        'motogp' => 'motogp',
        'nascar' => 'nascar',
        'rally' => 'rally',
        'wrc' => 'rally',

        // Esports
        'league of legends' => 'league-of-legends',
        'counter-strike' => 'cs2',
        'dota 2' => 'dota2',
        'valorant' => 'valorant',
    ],

];
