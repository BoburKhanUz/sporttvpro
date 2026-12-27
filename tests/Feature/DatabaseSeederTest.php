<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Language;
use App\Models\League;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsSource;
use App\Models\SportsCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Yangi o'rnatish: seeder'da unutilgan narsa xato bermaydi, bo'lim jimgina bo'sh qoladi. */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAs(string $environment): void
    {
        $this->app['env'] = $environment;
        // `db:seed` production'da tasdiq so'raydi, seeder'ning o'zi emas
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_productionda_kerakli_malumot_bor_demo_yoq(): void
    {
        $this->seedAs('production');

        $this->assertGreaterThan(0, Language::enabled()->count());
        $this->assertGreaterThan(0, League::active()->count());
        $this->assertGreaterThan(0, NewsSource::where('enabled', true)->count());
        $this->assertSame(4, NewsCategory::count());

        $this->assertSame(0, Channel::count());
        $this->assertSame(0, News::count());
    }

    public function test_dev_muhitida_demo_yoziladi(): void
    {
        $this->seedAs('local');

        $this->assertGreaterThan(0, Channel::count());
        $this->assertGreaterThan(0, News::whereNotNull('news_category_id')->count());
    }

    /** Sport ID si bazadan bazaga farq qiladi — NFL maqolasi tennisga tushmasin. */
    public function test_manbalar_oz_sportiga_boglanadi(): void
    {
        SportsCategory::create(['name' => 'Oldindan bor sport']); // ID lar 1 dan boshlanmaydi
        $this->seedAs('production');

        // Sportsiz faqat ataylab aralash deb belgilangan lenta qolsin
        $this->assertSame(['Sports.ru'], NewsSource::whereNull('sports_category_id')->pluck('name')->all());

        foreach (['BBC Sport – Football' => 'football', 'ESPN – NBA' => 'basketball', 'ESPN – NFL' => 'american-football', 'ESPN – MLB' => 'baseball', 'Tribuna.uz – Futbol' => 'football'] as $source => $sport) {
            $this->assertSame(
                SportsCategory::where('slug', $sport)->value('id'),
                NewsSource::where('name', $source)->firstOrFail()->sports_category_id,
                $source,
            );
        }
    }

    public function test_qayta_seed_ochirilgan_manbani_yoqmaydi(): void
    {
        $this->seedAs('production');
        $count = NewsSource::count();
        $source = NewsSource::where('enabled', true)->firstOrFail();
        $source->update(['enabled' => false]);

        $this->seedAs('production');

        $this->assertFalse((bool) $source->fresh()->enabled);
        $this->assertSame($count, NewsSource::count());
    }
}
