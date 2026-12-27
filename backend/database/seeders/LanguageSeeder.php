<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        $languages = [
            ['code' => 'en', 'name' => 'English',  'native_name' => 'English',    'direction' => 'ltr', 'status' => true,  'is_default' => true,  'sort_order' => 1],
            ['code' => 'ru', 'name' => 'Russian',  'native_name' => 'Русский',    'direction' => 'ltr', 'status' => true,  'is_default' => false, 'sort_order' => 2],
            ['code' => 'es', 'name' => 'Spanish',  'native_name' => 'Español',    'direction' => 'ltr', 'status' => true,  'is_default' => false, 'sort_order' => 3],
            ['code' => 'ar', 'name' => 'Arabic',   'native_name' => 'العربية',    'direction' => 'rtl', 'status' => true,  'is_default' => false, 'sort_order' => 4],
            ['code' => 'uz', 'name' => 'Uzbek',    'native_name' => "O'zbekcha",  'direction' => 'ltr', 'status' => true,  'is_default' => false, 'sort_order' => 5],
        ];

        foreach ($languages as $lang) {
            Language::updateOrCreate(['code' => $lang['code']], $lang);
        }
    }
}
