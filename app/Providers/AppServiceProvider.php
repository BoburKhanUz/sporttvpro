<?php

namespace App\Providers;

use App\Models\Channel;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Observers\SitemapCacheObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS in production
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Strict mode in non-production: prevent lazy loading, silently discarding attributes, etc.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Always prevent lazy loading (even in production — log instead of throwing)
        Model::preventLazyLoading();
        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
                $class = get_class($model);
                logger()->warning("Lazy loading detected: {$class}::{$relation}");
            });
        }

        Paginator::useTailwind();

        // "api" nomli limiter — bootstrap/app.php dagi throttleApi() aynan shu nomni qidiradi.
        // DIQQAT: bu yerda, provider boot() ichida aniqlanishi SHART. bootstrap/app.php dagi
        // withMiddleware() closure'i facade root o'rnatilishidan oldin ishlaydi, shuning uchun
        // u yerda RateLimiter facade'ini chaqirish "A facade root has not been set" bilan yiqiladi.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        // Sitemap cache auto-invalidation observers
        $observer = SitemapCacheObserver::class;
        News::observe($observer);
        SportMatch::observe($observer);
        Channel::observe($observer);
        SportsCategory::observe($observer);
    }
}
