<?php

namespace Database\Seeders;

use App\Models\AdSlot;
use Illuminate\Database\Seeder;

class AdSlotSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            ['key' => 'header_banner', 'name' => 'Header Banner',   'description' => 'Sayt yuqorisidagi gorizontal banner',    'type' => 'banner', 'max_width' => 728,  'max_height' => 90,  'sort_order' => 1],
            ['key' => 'footer_banner', 'name' => 'Footer Banner',   'description' => 'Sayt pastki qismidagi gorizontal banner', 'type' => 'banner', 'max_width' => 728,  'max_height' => 90,  'sort_order' => 2],
            ['key' => 'sidebar_ad',    'name' => 'Sidebar',         'description' => 'Yon panel reklama bloki',                 'type' => 'banner', 'max_width' => 300,  'max_height' => 250, 'sort_order' => 3],
            ['key' => 'player_below',  'name' => 'Below Player',    'description' => 'Video pleyerning pastida',                'type' => 'banner', 'max_width' => null,  'max_height' => null, 'sort_order' => 4],
            ['key' => 'in_article',    'name' => 'In-Article',      'description' => 'Yangilik maqola orasida',                 'type' => 'native', 'max_width' => null,  'max_height' => null, 'sort_order' => 5],
            ['key' => 'home_mid',      'name' => 'Home Page Mid',   'description' => 'Bosh sahifa o\'rtasida',                  'type' => 'banner', 'max_width' => null,  'max_height' => null, 'sort_order' => 6],
        ];

        foreach ($slots as $slot) {
            AdSlot::firstOrCreate(
                ['key' => $slot['key']],
                $slot
            );
        }
    }
}
