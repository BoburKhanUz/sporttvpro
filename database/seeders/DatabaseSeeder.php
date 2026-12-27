<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        /*
         * TARTIB MUHIM:
         *   1. SportsCategorySeeder  — asosiy 8 ta sport turi (ID 1-8).
         *   2. SportsCategoriesSeeder — qolgan sport turlarini qo'shadi
         *      (american-football, baseball, rugby...). ILGARI RO'YXATDA
         *      YO'Q EDI, natijada yangi o'rnatishda bu kategoriyalar umuman
         *      yaratilmasdi va `config('sports_data.sport_keys')` dagi
         *      ID → sport xaritasi (12 = american_football, 17 = baseball)
         *      hech qachon mos kelmasdi. LeaguesSeeder undan OLDIN turmasligi
         *      kerak — aks holda kategoriyalarni o'zi, boshqa ID bilan
         *      yaratib qo'yadi.
         *   3. RolePermissionSeeder  — HAM ro'yxatda yo'q edi: yangi
         *      o'rnatishda roles/permissions bo'm-bo'sh qolib, butun RBAC
         *      qatlami (Role/Permission modellari, givePermission) o'lik
         *      kod bo'lib turardi.
         *   4. NewsTagsSeeder        — xuddi shu sabab: teglarsiz yangilik
         *      teglash interfeysi bo'sh ochilardi.
         *   5. LeaguesSeeder         — sport turlari TAYYOR bo'lgandan keyin.
         *   6. NewsSourcesSeeder     — HAM ro'yxatda yo'q edi: manbalarsiz
         *      `news:parse` xato bermay, hech narsa yig'masdi. Sport
         *      turini slug bo'yicha izlaydi, shuning uchun ulardan keyin.
         *   7. DemoDataSeeder        — oxirida: u kategoriya va teglarni
         *      slug bo'yicha izlaydi. Production'da YO'Q: soxta "ESPN Sports"
         *      kanali va namuna maqolalar haqiqiy saytda chiqib qolardi.
         */
        $this->call([
            LanguageSeeder::class,
            SportsCategorySeeder::class,
            SportsCategoriesSeeder::class,
            RolePermissionSeeder::class,
            NewsTagsSeeder::class,
            NewsCategoriesSeeder::class,
            AdSlotSeeder::class,
            LeaguesSeeder::class,
            NewsSourcesSeeder::class,
        ]);

        if (! app()->isProduction()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
