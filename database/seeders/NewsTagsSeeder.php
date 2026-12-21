<?php

namespace Database\Seeders;

use App\Models\NewsTag;
use Illuminate\Database\Seeder;

class NewsTagsSeeder extends Seeder
{
    public function run(): void
    {
        $tags = [
            // ── Formula 1 ─────────────────────────────────────────────────────
            ['slug' => 'formula-1',        'name' => 'Formula 1'],
            ['slug' => 'grand-prix',       'name' => 'Grand Prix'],
            ['slug' => 'f1-championship',  'name' => 'F1 Championship'],

            // ── Rugby ─────────────────────────────────────────────────────────
            ['slug' => 'rugby-union',      'name' => 'Rugby Union'],
            ['slug' => 'rugby-league',     'name' => 'Rugby League'],
            ['slug' => 'six-nations',      'name' => 'Six Nations'],
            ['slug' => 'rugby-world-cup',  'name' => 'Rugby World Cup'],
            ['slug' => 'premiership-rugby', 'name' => 'Premiership Rugby'],

            // ── Golf ─────────────────────────────────────────────────────────
            ['slug' => 'masters',          'name' => 'The Masters'],
            ['slug' => 'ryder-cup',        'name' => 'Ryder Cup'],
            ['slug' => 'pga-tour',         'name' => 'PGA Tour'],
            ['slug' => 'open-championship', 'name' => 'The Open Championship'],
            ['slug' => 'liv-golf',         'name' => 'LIV Golf'],

            // ── American Football ─────────────────────────────────────────────
            ['slug' => 'nfl',              'name' => 'NFL'],
            ['slug' => 'super-bowl',       'name' => 'Super Bowl'],
            ['slug' => 'nfl-playoffs',     'name' => 'NFL Playoffs'],
            ['slug' => 'college-football', 'name' => 'College Football'],

            // ── Athletics ─────────────────────────────────────────────────────
            ['slug' => 'olympics',         'name' => 'Olympics'],
            ['slug' => 'world-athletics',  'name' => 'World Athletics'],
            ['slug' => 'marathon',         'name' => 'Marathon'],
            ['slug' => 'diamond-league',   'name' => 'Diamond League'],

            // ── Wrestling ─────────────────────────────────────────────────────
            ['slug' => 'freestyle-wrestling',   'name' => 'Freestyle Wrestling'],
            ['slug' => 'greco-roman',           'name' => 'Greco-Roman Wrestling'],
            ['slug' => 'uww',                   'name' => 'UWW'],

            // ── Volleyball ────────────────────────────────────────────────────
            ['slug' => 'fivb',             'name' => 'FIVB'],
            ['slug' => 'nations-league',   'name' => 'Volleyball Nations League'],
            ['slug' => 'beach-volleyball', 'name' => 'Beach Volleyball'],

            // ── Cycling ───────────────────────────────────────────────────────
            ['slug' => 'tour-de-france',   'name' => 'Tour de France'],
            ['slug' => 'giro-ditalia',     'name' => "Giro d'Italia"],
            ['slug' => 'vuelta',           'name' => 'La Vuelta'],
            ['slug' => 'uci',              'name' => 'UCI'],

            // ── Baseball ─────────────────────────────────────────────────────
            ['slug' => 'mlb',              'name' => 'MLB'],
            ['slug' => 'world-series',     'name' => 'World Series'],
            ['slug' => 'npb',              'name' => 'NPB (Japan)'],

            // ── Swimming ─────────────────────────────────────────────────────
            ['slug' => 'fina',             'name' => 'World Aquatics'],
            ['slug' => 'swimming-worlds',  'name' => 'World Swimming Championships'],

            // ── Winter Sports ─────────────────────────────────────────────────
            ['slug' => 'alpine-skiing',    'name' => 'Alpine Skiing'],
            ['slug' => 'biathlon',         'name' => 'Biathlon'],
            ['slug' => 'ski-jumping',      'name' => 'Ski Jumping'],
            ['slug' => 'winter-olympics',  'name' => 'Winter Olympics'],

            // ── Table Tennis ─────────────────────────────────────────────────
            ['slug' => 'ittf',             'name' => 'ITTF'],
            ['slug' => 'wtt',              'name' => 'World Table Tennis'],

            // ── Football ──────────────────────────────────────────────────────
            ['slug' => 'premier-league',   'name' => 'Premier League'],
            ['slug' => 'champions-league', 'name' => 'Champions League'],
            ['slug' => 'la-liga',          'name' => 'La Liga'],
            ['slug' => 'bundesliga',       'name' => 'Bundesliga'],
            ['slug' => 'serie-a',          'name' => 'Serie A'],
            ['slug' => 'ligue-1',          'name' => 'Ligue 1'],
            ['slug' => 'europa-league',    'name' => 'Europa League'],
            ['slug' => 'conference-league', 'name' => 'Conference League'],
            ['slug' => 'fa-cup',           'name' => 'FA Cup'],
            ['slug' => 'euro',             'name' => 'UEFA Euro'],
            ['slug' => 'world-cup',        'name' => 'World Cup'],
            ['slug' => 'mls',              'name' => 'MLS'],
            ['slug' => 'transfer-news',    'name' => 'Transfer News'],

            // ── Basketball ────────────────────────────────────────────────────
            ['slug' => 'nba',              'name' => 'NBA'],
            ['slug' => 'euroleague',       'name' => 'EuroLeague'],
            ['slug' => 'ncaa',             'name' => 'NCAA'],
            ['slug' => 'fiba',             'name' => 'FIBA'],

            // ── Tennis ────────────────────────────────────────────────────────
            ['slug' => 'wimbledon',        'name' => 'Wimbledon'],
            ['slug' => 'us-open-tennis',   'name' => 'US Open'],
            ['slug' => 'french-open',      'name' => 'French Open'],
            ['slug' => 'australian-open',  'name' => 'Australian Open'],
            ['slug' => 'grand-slam',       'name' => 'Grand Slam'],
            ['slug' => 'atp',              'name' => 'ATP Tour'],
            ['slug' => 'wta',              'name' => 'WTA Tour'],

            // ── Boxing / MMA ──────────────────────────────────────────────────
            ['slug' => 'ufc',              'name' => 'UFC'],
            ['slug' => 'boxing',           'name' => 'Boxing'],
            ['slug' => 'heavyweight',      'name' => 'Heavyweight'],

            // ── Motorsport ────────────────────────────────────────────────────
            ['slug' => 'formula-1',        'name' => 'Formula 1'],
            ['slug' => 'motogp',           'name' => 'MotoGP'],
            ['slug' => 'nascar',           'name' => 'NASCAR'],
            ['slug' => 'rally',            'name' => 'Rally / WRC'],

            // ── Cricket ───────────────────────────────────────────────────────
            ['slug' => 'ipl',              'name' => 'IPL'],
            ['slug' => 'test-cricket',     'name' => 'Test Cricket'],
            ['slug' => 'ashes',            'name' => 'The Ashes'],
            ['slug' => 't20',              'name' => 'T20'],

            // ── Hockey ────────────────────────────────────────────────────────
            ['slug' => 'nhl',              'name' => 'NHL'],
            ['slug' => 'iihf',             'name' => 'IIHF'],

            // ── Esports ───────────────────────────────────────────────────────
            ['slug' => 'league-of-legends', 'name' => 'League of Legends'],
            ['slug' => 'cs2',              'name' => 'CS2'],
            ['slug' => 'dota2',            'name' => 'Dota 2'],
            ['slug' => 'valorant',         'name' => 'Valorant'],
        ];

        foreach ($tags as $tag) {
            NewsTag::firstOrCreate(['slug' => $tag['slug']], ['name' => $tag['name']]);
        }
    }
}
