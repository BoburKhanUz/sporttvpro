<?php

namespace Database\Seeders;

use App\Models\NewsCategory;
use Illuminate\Database\Seeder;

/**
 * Demo ma'lumotdan ajratilgan: production'da demo yozilmaydi, kategoriyasiz esa
 * admin yangilik formasidagi ro'yxat bo'sh ochilardi.
 */
class NewsCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'transfers' => 'Transfers',
            'match-results' => 'Match Results',
            'interviews' => 'Interviews',
            'breaking' => 'Breaking News',
        ] as $slug => $name) {
            NewsCategory::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }
}
