<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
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

        // Sitemap cache auto-invalidation observers
        $observer = \App\Observers\SitemapCacheObserver::class;
        \App\Models\News::observe($observer);
        \App\Models\SportMatch::observe($observer);
        \App\Models\Channel::observe($observer);
        \App\Models\SportsCategory::observe($observer);
    }
}
