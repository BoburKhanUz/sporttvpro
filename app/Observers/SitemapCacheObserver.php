<?php

namespace App\Observers;

use App\Models\Channel;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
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
        ],
        SportMatch::class => [
            'sitemap.matches', 'sitemap.index',
            'home.matches',
        ],
        Channel::class => [
            'sitemap.channels', 'sitemap.index',
            'home.live.*', 'home.categories',
        ],
        SportsCategory::class => [
            'sitemap.pages', 'sitemap.index',
            'home.categories',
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
    }

    /**
     * Clear all sitemap + page caches.
     */
    public static function clearAll(): void
    {
        $keys = ['sitemap.index', 'sitemap.pages', 'sitemap.channels', 'sitemap.matches', 'sitemap.news',
            'home.matches', 'home.categories'];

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
