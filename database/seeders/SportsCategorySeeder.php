<?php

namespace Database\Seeders;

use App\Models\SportsCategory;
use Illuminate\Database\Seeder;

class SportsCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'football',   'name' => 'Football',     'icon' => 'fa-futbol',             'sort_order' => 1],
            ['slug' => 'basketball', 'name' => 'Basketball',   'icon' => 'fa-basketball',         'sort_order' => 2],
            ['slug' => 'tennis',     'name' => 'Tennis',       'icon' => 'fa-baseball',           'sort_order' => 3],
            ['slug' => 'hockey',     'name' => 'Hockey',       'icon' => 'fa-hockey-puck',        'sort_order' => 4],
            ['slug' => 'boxing',     'name' => 'Boxing / MMA', 'icon' => 'fa-hand-fist',          'sort_order' => 5],
            ['slug' => 'cricket',    'name' => 'Cricket',      'icon' => 'fa-baseball-bat-ball',  'sort_order' => 6],
            ['slug' => 'motorsport', 'name' => 'Motorsport',   'icon' => 'fa-flag-checkered',     'sort_order' => 7],
            ['slug' => 'esports',    'name' => 'Esports',      'icon' => 'fa-gamepad',            'sort_order' => 8],
        ];

        foreach ($categories as $cat) {
            SportsCategory::updateOrCreate(['slug' => $cat['slug']], $cat);
        }
    }
}
