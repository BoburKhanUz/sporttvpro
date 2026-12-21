<?php

use App\Http\Middleware\ApiTokenAuth;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
        // DIQQAT: production'da at: '*' o'rniga Cloudflare IP diapazonlarini ro'yxat qilib qo'yish kerak.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
