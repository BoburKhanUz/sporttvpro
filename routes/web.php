<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StandingsController;
use App\Http\Controllers\StreamProxyController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StreamCors;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Redirect root to default locale
|--------------------------------------------------------------------------
*/
Route::get('/', function (Request $request) {
    $langService = app(LanguageService::class);
    $locale = $langService->detectFromRequest($request);

    return redirect()->route('home', ['locale' => $locale]);
});

/*
|--------------------------------------------------------------------------
| SEO: Sitemap & Robots
|--------------------------------------------------------------------------
*/
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap-pages.xml', [SitemapController::class, 'pages'])->name('sitemap.pages');
Route::get('/sitemap-channels.xml', [SitemapController::class, 'channels'])->name('sitemap.channels');
Route::get('/sitemap-matches.xml', [SitemapController::class, 'matches'])->name('sitemap.matches');
Route::get('/sitemap-news.xml', [SitemapController::class, 'news'])->name('sitemap.news');
Route::get('/sitemap-standings.xml', [SitemapController::class, 'standings'])->name('sitemap.standings');
Route::get('/sitemap-teams.xml', [SitemapController::class, 'teams'])->name('sitemap.teams');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

/*
|--------------------------------------------------------------------------
| Stream Proxy (non-localized)
|--------------------------------------------------------------------------
*/
Route::prefix('stream-proxy')
    ->middleware(['throttle:120,1', StreamCors::class])
    ->group(function () {
        Route::get('/{stream}/manifest.m3u8', [StreamProxyController::class, 'manifest'])->name('stream.proxy.manifest');
        Route::get('/{stream}/segment', [StreamProxyController::class, 'segment'])->name('stream.proxy.segment');
    });

/*
|--------------------------------------------------------------------------
| Analytics API (non-localized)
|--------------------------------------------------------------------------
*/
// Uchinchi parametr — alohida hisoblagich. Usiz Laravel barcha throttle'larni
// bitta IP hisobiga qo'shadi va pleyerning segment so'rovlari shu limitni yeb
// qo'yardi. Limit IP bo'yicha, NAT ortida esa ko'p tomoshabin bo'ladi: signal
// daqiqasiga 1 ta, viewers 2 ta — bitta IP dan 300 va 150 tomoshabin sig'adi.
Route::prefix('api/analytics')->group(function () {
    Route::post('/track', [AnalyticsController::class, 'track'])
        ->middleware('throttle:60,1,analytics-track')->name('analytics.track');
    Route::post('/beat', [AnalyticsController::class, 'beat'])
        ->middleware('throttle:300,1,analytics-beat')->name('analytics.beat');
    Route::get('/viewers', [AnalyticsController::class, 'activeViewers'])
        ->middleware('throttle:300,1,analytics-viewers')->name('analytics.viewers');
});

/*
|--------------------------------------------------------------------------
| Localized public routes
|--------------------------------------------------------------------------
*/
Route::prefix('{locale}')
    ->where(['locale' => '[a-z]{2}'])
    ->middleware([SetLocale::class])
    ->group(function () {

        Route::get('/', HomeController::class)->name('home');

        // Category
        Route::get('/category/{category:slug}', [CategoryController::class, 'show'])->name('category.show');

        // Live TV
        Route::get('/live/{sport?}', [LiveController::class, 'index'])->name('live.index');
        Route::get('/channel/{channel:slug}', [ChannelController::class, 'show'])->name('channel.show');

        // Matches
        Route::get('/matches/{sport?}', [MatchController::class, 'index'])->name('matches.index');
        Route::get('/match/{match:slug}', [MatchController::class, 'show'])->name('matches.show');

        // Standings (turnir jadvallari)
        Route::get('/standings', [StandingsController::class, 'index'])->name('standings.index');
        Route::get('/standings/{league:slug}', [StandingsController::class, 'show'])->name('standings.show');

        // Jamoa sahifasi — o'yinlar, natijalar, jadvaldagi o'rni.
        // Ma'lumot to'liq o'z bazamizdan (matches + standings), tashqi so'rov yo'q.
        Route::get('/team/{team:slug}', [TeamController::class, 'show'])->name('team.show');

        // News
        Route::get('/news', [NewsController::class, 'index'])->name('news.index');
        Route::get('/news/sport/{sport}', [NewsController::class, 'index'])->name('news.bySport');
        Route::get('/news/tag/{tag:slug}', [NewsController::class, 'byTag'])->name('news.byTag');
        Route::get('/news/{news}-{slug}.html', [NewsController::class, 'show'])
            ->whereNumber('news')
            ->name('news.show');

        // Static pages
        Route::get('/privacy', function () {
            return view('pages.static.privacy', [
                'seo' => ['metaTitle' => 'Privacy Policy — SPORTTV.PRO', 'metaDescription' => 'Read our privacy policy to understand how SPORTTV.PRO collects and uses data.'],
                'hreflangs' => [],
                'canonicalUrl' => url()->current(),
            ]);
        })->name('privacy');
        Route::get('/terms', function () {
            return view('pages.static.terms', [
                'seo' => ['metaTitle' => 'Terms of Service — SPORTTV.PRO', 'metaDescription' => 'Terms and conditions for using SPORTTV.PRO live sports streaming service.'],
                'hreflangs' => [],
                'canonicalUrl' => url()->current(),
            ]);
        })->name('terms');
        Route::get('/dmca', function () {
            return view('pages.static.dmca', [
                'seo' => ['metaTitle' => 'DMCA Policy — SPORTTV.PRO', 'metaDescription' => 'SPORTTV.PRO DMCA takedown policy and copyright information.'],
                'hreflangs' => [],
                'canonicalUrl' => url()->current(),
            ]);
        })->name('dmca');
        Route::get('/help', function () {
            return view('pages.static.help', [
                'seo' => ['metaTitle' => 'Help Center — SPORTTV.PRO', 'metaDescription' => 'Find answers to common questions about live sports streaming on SPORTTV.PRO.'],
                'hreflangs' => [],
                'canonicalUrl' => url()->current(),
            ]);
        })->name('help');
        Route::get('/contact', function () {
            return view('pages.static.contact', [
                'seo' => ['metaTitle' => 'Contact Us — SPORTTV.PRO', 'metaDescription' => 'Get in touch with SPORTTV.PRO support team for help or to report issues.'],
                'hreflangs' => [],
                'canonicalUrl' => url()->current(),
            ]);
        })->name('contact');
        Route::post('/contact', [ContactController::class, 'send'])->middleware('throttle:5,10')->name('contact.send');
    });

/*
|--------------------------------------------------------------------------
| Admin routes
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware(['web'])->group(function () {

    // Guest routes (login)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [Admin\AuthController::class, 'showLogin'])->name('login');
        // Brute-force'ga qarshi: login urinishlari daqiqasiga 5 ta bilan cheklanadi
        Route::post('/login', [Admin\AuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login.submit');
    });

    // Protected routes (admin only)
    Route::middleware(['auth', EnsureUserIsAdmin::class])->group(function () {
        Route::post('/logout', [Admin\AuthController::class, 'logout'])->name('logout');
        Route::post('/locale/{locale}', function (string $locale) {
            if (in_array($locale, ['en', 'uz', 'ru', 'es', 'ar'])) {
                session(['admin_locale' => $locale]);
            }

            return back();
        })->name('locale');

        Route::get('/', Admin\DashboardController::class)->name('dashboard');

        Route::resource('languages', Admin\LanguageController::class)->except('show');
        Route::resource('sports-categories', Admin\SportsCategoryController::class)->except('show');
        Route::resource('channels', Admin\ChannelController::class)->except('show');
        Route::resource('streams', Admin\StreamController::class)->except('show');
        Route::resource('news-categories', Admin\NewsCategoryController::class)->except('show');

        // RSS manbalar — ilgari config/news_sources.php da qattiq yozilgan edi,
        // ya'ni manba qo'shish yoki URL tuzatish uchun deploy kerak bo'lardi.
        Route::resource('news-sources', Admin\NewsSourceController::class)->except('show');
        Route::post('news-sources/{newsSource}/reset-health', [Admin\NewsSourceController::class, 'resetHealth'])
            ->name('news-sources.reset-health');

        Route::resource('news', Admin\NewsController::class)->except('show');
        Route::resource('matches', Admin\MatchController::class)->except('show');
        Route::resource('users', Admin\UserController::class)->except('show');
        Route::post('users/{user}/ban', [Admin\UserController::class, 'ban'])->name('users.ban');
        Route::post('users/{user}/unban', [Admin\UserController::class, 'unban'])->name('users.unban');

        Route::post('/upload-image', [Admin\NewsController::class, 'uploadImage'])->name('upload-image');

        // Ad Management
        Route::prefix('ads')->name('ads.')->group(function () {
            Route::get('/', [Admin\AdController::class, 'index'])->name('index');

            // Slots management
            Route::get('/slots', [Admin\AdController::class, 'slots'])->name('slots');
            Route::post('/slots', [Admin\AdController::class, 'storeSlot'])->name('store-slot');
            Route::delete('/slots/{adSlot}', [Admin\AdController::class, 'destroySlot'])->name('destroy-slot');

            // Networks CRUD
            Route::get('/create', [Admin\AdController::class, 'create'])->name('create');
            Route::post('/', [Admin\AdController::class, 'store'])->name('store');
            Route::get('/{adNetwork}', [Admin\AdController::class, 'show'])->name('show');
            Route::get('/{adNetwork}/edit', [Admin\AdController::class, 'edit'])->name('edit');
            Route::put('/{adNetwork}', [Admin\AdController::class, 'update'])->name('update');
            Route::delete('/{adNetwork}', [Admin\AdController::class, 'destroy'])->name('destroy');
            Route::patch('/{adNetwork}/toggle', [Admin\AdController::class, 'toggle'])->name('toggle');

            // Preview (AJAX)
            Route::get('/{adNetwork}/preview', [Admin\AdController::class, 'preview'])->name('preview');

            // Placements (nested under network)
            // scopeBindings(): {placement} endi global emas, faqat $adNetwork->placements()
            // ichidan topiladi — boshqa network URL'i orqali begona placement tahrirlanmaydi.
            Route::scopeBindings()->group(function () {
                Route::get('/{adNetwork}/placements/create', [Admin\AdController::class, 'createPlacement'])->name('create-placement');
                Route::post('/{adNetwork}/placements', [Admin\AdController::class, 'storePlacement'])->name('store-placement');
                Route::get('/{adNetwork}/placements/{placement}/edit', [Admin\AdController::class, 'editPlacement'])->name('edit-placement');
                Route::put('/{adNetwork}/placements/{placement}', [Admin\AdController::class, 'updatePlacement'])->name('update-placement');
                Route::delete('/{adNetwork}/placements/{placement}', [Admin\AdController::class, 'destroyPlacement'])->name('destroy-placement');
            });
        });
    });
});
