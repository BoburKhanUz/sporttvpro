<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Models\Channel;
use App\Models\League;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Observers\SitemapCacheObserver;
use App\Services\Translation\ClaudeTranslator;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\LocalTranslator;
use App\Services\Translation\OpenRouterTranslator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ── Tarjima qatlami ──
        // SINGLETON EMAS, bind: har bir job (va har bir test) yangi nusxa
        // oladi. Uzoq ishlaydigan queue worker'da singleton bo'lsa, bitta
        // ClaudeTranslator obyekti maqoladan maqolaga holat olib yurardi.
        $this->app->bind(Translator::class, fn () => match (config('translation.driver', 'claude')) {
            'claude' => new ClaudeTranslator(
                client: $this->app->make(AnthropicClient::class),
                config: (array) config('translation', []),
            ),
            'openrouter' => new OpenRouterTranslator((array) config('translation', []), (string) config('services.openrouter.key')),
            'local' => new LocalTranslator((array) config('translation.local', [])),
            // Xato yozilgan nom jimgina Claude'ga tushib, pul ketkazmasin.
            default => throw new InvalidArgumentException('TRANSLATION_DRIVER noma\'lum: '.config('translation.driver')),
        });

        // SDK klienti alohida bog'lanadi, chunki ClaudeTranslator uni
        // KONSTRUKTOR orqali oladi — testda shu bitta bindingni almashtirib
        // tarmoqqa umuman chiqmaslik mumkin.
        //
        // apiKey ATAYLAB har doim uzatiladi (bo'sh bo'lsa ham): parametrsiz
        // chaqirilsa SDK `DefaultCredentials::resolve()` ga tushadi va
        // kalitni tashqaridan qidira boshlaydi — bu testda keraksiz.
        //
        // DIQQAT — KALIT FAQAT CONFIG'DAN O'QILADI, `env()` DAN EMAS.
        // Bu yer `register()` ichida, ya'ni config fayllaridan TASHQARIDA.
        // `php artisan config:cache` ishlatilgan production'da bunday joydagi
        // `env()` DOIM null qaytaradi — ilgari shu sababli kalit bo'sh ketib,
        // har bir tarjima 401 (AuthenticationException) bilan yiqilardi.
        // Kalit endi config/services.php da (`ANTHROPIC_API_KEY`) va keshga
        // birga tushadi.
        //
        // Kalit umuman yo'q bo'lsa ham konteyner BUZILMAYDI: binding lazy va
        // bo'sh kalit bilan klient muammosiz quriladi. Tarjima o'chirilgan
        // loyiha (TRANSLATION_ENABLED=false) normal ishlayveradi.
        $this->app->bind(AnthropicClient::class, fn () => new AnthropicClient(
            apiKey: (string) (config('services.anthropic.key') ?? ''),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS in production
        if ($this->app->isProduction()) {
            URL::forceScheme('https');

            // Havolalar so'rovdagi Host'dan emas, APP_URL dan yasaladi: sitemap
            // kesh'lanadi, ya'ni bitta soxta Host hammaga begona domen berardi.
            URL::useOrigin(config('app.url'));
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
        // DIQQAT: Standing qatorlari `standings:sync` da upsert() bilan yoziladi,
        // upsert esa model eventlarini ISHGA TUSHIRMAYDI. Shuning uchun bu kuzatuv
        // faqat admin paneli / qo'lda tahrirlash uchun; ommaviy sinxronizatsiyada
        // cache'ni SyncStandingsCommand o'zi tozalaydi.
        League::observe($observer);
        Standing::observe($observer);
    }
}
