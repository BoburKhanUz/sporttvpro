<?php

namespace Database\Seeders;

use App\Models\SportsCategory;
use Illuminate\Database\Seeder;

class SportsCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // ── Mavjudlarni yangilash (sort_order qo'shish) ──────────────────
            ['id' => 1, 'slug' => 'football',        'name' => 'Football',         'icon' => 'fa-futbol',                 'sort_order' => 1],
            ['id' => 2, 'slug' => 'basketball',      'name' => 'Basketball',       'icon' => 'fa-basketball',             'sort_order' => 2],
            ['id' => 3, 'slug' => 'tennis',          'name' => 'Tennis',           'icon' => 'fa-baseball',               'sort_order' => 3],
            ['id' => 4, 'slug' => 'hockey',          'name' => 'Hockey',           'icon' => 'fa-hockey-puck',            'sort_order' => 7],
            ['id' => 5, 'slug' => 'boxing-mma',      'name' => 'Boxing / MMA',     'icon' => 'fa-hand-fist',              'sort_order' => 8],
            ['id' => 6, 'slug' => 'cricket',         'name' => 'Cricket',          'icon' => 'fa-baseball-bat-ball',      'sort_order' => 9],
            ['id' => 7, 'slug' => 'motorsport',      'name' => 'Motorsport',       'icon' => 'fa-flag-checkered',         'sort_order' => 6],
            ['id' => 8, 'slug' => 'esports',         'name' => 'Esports',          'icon' => 'fa-gamepad',                'sort_order' => 20],

            // ── Yangi sport turlari ──────────────────────────────────────────
            ['slug' => 'formula-1',       'name' => 'Formula 1',       'icon' => 'fa-gauge-high',            'sort_order' => 5],
            ['slug' => 'rugby',           'name' => 'Rugby',           'icon' => 'fa-football',              'sort_order' => 4],
            ['slug' => 'golf',            'name' => 'Golf',            'icon' => 'fa-golf-ball-tee',         'sort_order' => 10],
            ['slug' => 'american-football','name' => 'American Football','icon' => 'fa-football',            'sort_order' => 11],
            ['slug' => 'athletics',       'name' => 'Athletics',       'icon' => 'fa-person-running',        'sort_order' => 12],
            ['slug' => 'wrestling',       'name' => 'Wrestling',       'icon' => 'fa-dumbbell',              'sort_order' => 13],
            ['slug' => 'volleyball',      'name' => 'Volleyball',      'icon' => 'fa-volleyball',            'sort_order' => 14],
            ['slug' => 'cycling',         'name' => 'Cycling',         'icon' => 'fa-person-biking',         'sort_order' => 15],
            ['slug' => 'baseball',        'name' => 'Baseball',        'icon' => 'fa-baseball',              'sort_order' => 16],
            ['slug' => 'swimming',        'name' => 'Swimming',        'icon' => 'fa-person-swimming',       'sort_order' => 17],
            ['slug' => 'winter-sports',   'name' => 'Winter Sports',   'icon' => 'fa-snowflake',             'sort_order' => 18],
            ['slug' => 'table-tennis',    'name' => 'Table Tennis',    'icon' => 'fa-table-tennis-paddle-ball','sort_order' => 19],
        ];

        foreach ($categories as $cat) {
            if (isset($cat['id'])) {
                SportsCategory::where('id', $cat['id'])->update([
                    'sort_order' => $cat['sort_order'],
                    'icon'       => $cat['icon'],
                ]);
            } else {
                SportsCategory::firstOrCreate(
                    ['slug' => $cat['slug']],
                    [
                        'name'       => $cat['name'],
                        'icon'       => $cat['icon'],
                        'sort_order' => $cat['sort_order'],
                        'is_active'  => true,
                    ]
                );
            }
        }
    }
}
