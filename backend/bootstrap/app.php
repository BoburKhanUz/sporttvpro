<?php

use App\Http\Middleware\ApiTokenAuth;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'api/analytics/*',
        ]);

        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        // Til model qidirilishidan OLDIN o'rnatilsin: aks holda yo'q kanal yoki
        // o'yinning 404 sahifasi har doim inglizcha chiqardi.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetLocale::class);

        $middleware->alias([
            'locale' => SetLocale::class,
            'api.token' => ApiTokenAuth::class,
        ]);

        // api guruhiga throttle qo'shamiz: aks holda /api/* umuman cheklanmagan bo'ladi
        // (masalan /api/health har so'rovda DB ulanishi ochadi va cheksiz urilishi mumkin).
        $middleware->throttleApi();

        // Sayt Cloudflare orqasida ishlaydi (AdService CF-IPCountry sarlavhasini o'qiydi).
        // Proxy'ga ishonmasak $request->ip() Cloudflare edge IP'sini qaytaradi va barcha
        // throttle'lar o'sha bitta IP bo'yicha guruhlanadi, analitika hamda geo-cache ham buziladi.
        //
        // at: '*' EMAS: u faqat eng yaqin ulanishga ishonadi va zanjirning oxirgi
        // IP sini oladi. Host'dagi reverse proxy orqasida bu Cloudflare edge IP'si,
        // port to'g'ridan-to'g'ri ochiq bo'lsa esa mijoz o'zi yozgan qiymat —
        // login limiti har so'rovda yangi "IP" bilan chetlab o'tilardi.
        // Ro'yxat: Docker/host tarmog'i + Cloudflare (https://www.cloudflare.com/ips/).
        //
        // X-Forwarded-Host ATAYLAB yo'q: Cloudflare uni mijozdan o'zgartirmay
        // o'tkazadi, url() esa undan havola yasardi — bitta soxta so'rov kesh'dagi
        // sitemap'ni begona domenga ko'chirardi.
        $middleware->trustProxies(at: [
            '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1', 'fc00::/7',
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ], headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
