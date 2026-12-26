<?php

namespace App\Observers;

use App\Http\Controllers\HomeController;
use App\Models\Channel;
use App\Models\League;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use App\Services\Live\LiveScoreboard;
use Illuminate\Support\Facades\Cache;

class SitemapCacheObserver
{
    /**
     * Cache keys to clear per model type.
     */
    protected static array $modelCacheMap = [
        News::class => [
            'sitemap.news', 'sitemap.index',
            'home.news.*', 'home.featured.*',
            // AUDIT: HomeController kategoriyalarni 3600s cache'laydi. Yangi
            // maqola chiqqanda uning sport kategoriyasi bosh sahifada bir
            // soatgacha ko'rinmay turardi — shuning uchun bu kalit ham tozalanadi.
            'home.categories',
        ],
        SportMatch::class => [
            'sitemap.matches', 'sitemap.index',
            'home.matches',
            // Admin hisobni tuzatganda skorbord TTL kutmasin.
            LiveScoreboard::CACHE_KEY,
            // Yangi o'yin qo'shilganda jamoa sitemap'ga kirishi mumkin —
            // u faqat O'YINI BOR jamoalarni ro'yxatlaydi.
            // DIQQAT: "team.*" YOZIB BO'LMAYDI — wildcard kengaytirish faqat
            // LOCALE bo'yicha ishlaydi ("home.news.en"), jamoa kalitlari esa
            // SLUG bo'yicha ("team.aston-villa"). Shuning uchun aniq slug'lar
            // teamCacheKeys() da hisoblanadi.
            'sitemap.teams',
        ],
        Channel::class => [
            'sitemap.channels', 'sitemap.index',
            'home.live.*', 'home.categories',
        ],
        SportsCategory::class => [
            'sitemap.pages', 'sitemap.index',
            'home.categories',
        ],
        // Liga o'zgarsa (is_active / has_standings / slug / nom) sitemap'dagi
        // URL ro'yxati ham, ro'yxat sahifasi ham eskiradi.
        //
        // `home.standings` — bosh sahifadagi mini-jadval. U "jadvali bo'sh
        // BO'LMAGAN birinchi faol liga" ni tanlaydi, ya'ni `is_active` yoki
        // `has_standings` o'zgarishi vidjet QAYSI ligani ko'rsatishini
        // butunlay o'zgartiradi.
        League::class => [
            'sitemap.standings', 'sitemap.index',
            'standings.index', HomeController::CACHE_KEY_STANDINGS,
        ],
        // Standing qatorlari sitemap URL ro'yxatiga ta'sir qilmaydi (u League'ning
        // has_standings ustuniga tayanadi), faqat jadval sahifalari eskiradi.
        //
        // `home.standings` SHU YERDA HAM kerak: vidjet top-5 qatorni chiqaradi,
        // ya'ni har bir ochko o'zgarishi unga tegishli.
        //
        // JONLI SINOVDA TOPILGAN: ilgari bu kalit HECH QAYERDA tozalanmasdi.
        // Birinchi `standings:sync` dan keyin bosh sahifada vidjet 5 daqiqa
        // davomida umuman chiqmasdi — kesh undan oldingi "liga topilmadi"
        // javobini ushlab turardi.
        Standing::class => [
            'standings.index', HomeController::CACHE_KEY_STANDINGS,
        ],
    ];

    /**
     * All possible locale-specific cache keys.
     */
    protected static array $localePrefixes = [
        'home.live.', 'home.news.', 'home.featured.',
    ];

    public function created($model): void
    {
        $this->clearFor($model);
    }

    public function updated($model): void
    {
        $this->clearFor($model);
    }

    public function deleted($model): void
    {
        $this->clearFor($model);
    }

    protected function clearFor($model): void
    {
        $keys = static::$modelCacheMap[get_class($model)] ?? [];
        $localeCodes = Cache::get('languages.enabled_codes', ['en', 'uz', 'ru', 'es', 'ar']);

        foreach ($keys as $key) {
            if (str_ends_with($key, '.*')) {
                // Clear for all locales
                $prefix = rtrim($key, '.*');
                Cache::forget($prefix);
                foreach ($localeCodes as $code) {
                    Cache::forget("{$prefix}.{$code}");
                }
            } else {
                Cache::forget($key);
            }
        }

        foreach ($this->leagueStandingKeys($model) as $key) {
            Cache::forget($key);
        }

        foreach ($this->teamCacheKeys($model) as $key) {
            Cache::forget($key);
        }
    }

    /**
     * O'yinda qatnashgan jamoalarning sahifa kalitlari.
     *
     * `TeamController` "team.{slug}" kaliti bilan cache'laydi — slug bo'yicha,
     * locale bo'yicha EMAS (sahifa mazmuni tilga bog'liq emas, faqat matnlar
     * tarjima qilinadi). Shuning uchun wildcard kengaytirish bu yerda
     * ishlamaydi va aniq slug'lar hisoblanadi.
     *
     * @return array<int, string>
     */
    protected function teamCacheKeys($model): array
    {
        if (! $model instanceof SportMatch) {
            return [];
        }

        $ids = array_filter([
            $model->home_team_id,
            $model->away_team_id,
            // O'yin boshqa jamoaga ko'chirilgan bo'lsa eski sahifa ham eskiradi
            $model->getOriginal('home_team_id'),
            $model->getOriginal('away_team_id'),
        ]);

        if ($ids === []) {
            return [];
        }

        return Team::query()
            ->whereIn('id', array_unique($ids))
            ->pluck('slug')
            ->map(fn (string $slug) => "team.{$slug}")
            ->all();
    }

    /**
     * Liga sahifasining "standings.{slug}.{season}" kalitlarini hisoblab beradi.
     *
     * DIQQAT: preventLazyLoading() yoqilgani uchun $standing->league ni O'QIMAYMIZ —
     * slug va mavsumlar to'g'ridan-to'g'ri so'rov bilan olinadi.
     * Shuni ham bilib qo'ying: Standing qatorlari ko'pincha upsert() bilan
     * yoziladi, upsert esa model eventlarini UMUMAN ishga tushirmaydi. Shuning
     * uchun sinxronizatsiya buyrug'i o'zi ham cache'ni tozalashi kerak.
     *
     * @return array<int, string>
     */
    protected function leagueStandingKeys($model): array
    {
        if ($model instanceof League) {
            $leagueId = $model->getKey();
            $slugs = array_filter([
                $model->slug,
                // slug o'zgargan bo'lsa eski kalit ham tozalanishi kerak
                $model->getOriginal('slug'),
            ]);
        } elseif ($model instanceof Standing) {
            $leagueId = $model->league_id;
            $slugs = array_filter([League::whereKey($leagueId)->value('slug')]);
        } else {
            return [];
        }

        if (! $leagueId || ! $slugs) {
            return [];
        }

        $seasons = Standing::where('league_id', $leagueId)
            ->distinct()
            ->pluck('season')
            ->all();

        if ($model instanceof Standing && $model->season) {
            $seasons[] = $model->season;
        }
        if ($model instanceof League && $model->current_season) {
            $seasons[] = $model->current_season;
        }

        $keys = [];
        foreach (array_unique($slugs) as $slug) {
            // mavsumsiz (standart) kalit
            $keys[] = "standings.{$slug}";
            foreach (array_unique($seasons) as $season) {
                $keys[] = "standings.{$slug}.{$season}";
            }
        }

        return $keys;
    }

    /**
     * Clear all sitemap + page caches.
     *
     * ESLATMA: hozircha hech qayerdan chaqirilmaydi. Ataylab saqlanmoqda —
     * FinishMatchesCommand (va boshqa ommaviy sinxronizatsiya buyruqlari)
     * uni ishlatishi rejalashtirilgan, chunki ular yozuvlarni ommaviy
     * (upsert/update) yangilaydi va model eventlari ishga tushmaydi.
     * O'CHIRMANG.
     */
    public static function clearAll(): void
    {
        $keys = ['sitemap.index', 'sitemap.pages', 'sitemap.channels', 'sitemap.matches', 'sitemap.news',
            'sitemap.standings', 'home.matches', 'home.categories', 'standings.index'];

        $localeCodes = Cache::get('languages.enabled_codes', ['en', 'uz', 'ru', 'es', 'ar']);
        foreach ($localeCodes as $code) {
            $keys[] = "home.live.{$code}";
            $keys[] = "home.news.{$code}";
            $keys[] = "home.featured.{$code}";
        }

        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }
}
