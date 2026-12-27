<?php

namespace App\Providers;

use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\SportsDataManager;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

/**
 * Sport ma'lumotlari qatlamini konteynerga ulaydi.
 *
 * NEGA SINGLETON: SportsDataManager ichida qurilgan driverlarni (va ular
 * bilan birga har bir host uchun sozlangan PoliteClient'ni) keshlaydi.
 * Har safar yangi manager yaratilsa, bitta komanda ichida o'nlab ortiqcha
 * obyekt qurilardi va rate limiter sozlamalari takror-takror o'qilardi.
 *
 * DeferrableProvider: bu qatlam faqat sinxron komandalari va jadval
 * sahifalarida kerak. Oddiy sahifa so'rovida umuman yuklanmasin.
 */
class SportsDataServiceProvider extends ServiceProvider implements DeferrableProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SportsDataManager::class, fn ($app) => new SportsDataManager($app));

        // Qulaylik uchun qisqa alias: app('sports-data')
        $this->app->alias(SportsDataManager::class, 'sports-data');

        /*
         * SportsDataProvider type-hint qilingan joyga sukut bo'yicha driver
         * tushadi. DIQQAT: bu FAQAT ligaga bog'liq bo'lmagan holatlar uchun.
         * Ligaga tegishli ish bo'lsa, HAR DOIM $manager->forLeague($league)
         * ishlatilsin — aks holda O'zbekiston Superligasi ham ESPN'dan
         * so'raladi va hech narsa topilmaydi.
         */
        $this->app->bind(
            SportsDataProvider::class,
            fn ($app) => $app->make(SportsDataManager::class)->driver(),
        );
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array<int, string>
     */
    public function provides(): array
    {
        return [
            SportsDataManager::class,
            SportsDataProvider::class,
            'sports-data',
        ];
    }
}
