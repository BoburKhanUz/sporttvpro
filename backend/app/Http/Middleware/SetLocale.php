<?php

namespace App\Http\Middleware;

use App\Services\LanguageService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(
        protected LanguageService $languageService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = strtolower((string) $request->route('locale'));

        $enabledCodes = $this->languageService->getEnabledCodes();

        if (! in_array($locale, $enabledCodes, true)) {
            $default = $this->languageService->getDefaultCode();

            return redirect()->route('home', ['locale' => $default]);
        }

        $language = $this->languageService->getByCode($locale);

        App::setLocale($locale);

        // Carbon'da `uz` — KIRILL ("2 соат аввал"), sayt esa lotinda.
        if ($locale === 'uz') {
            Carbon::setLocale('uz_Latn');
            CarbonImmutable::setLocale('uz_Latn');
        }

        View::share('currentLocale', $locale);
        View::share('currentLanguage', $language);
        View::share('currentDirection', $language?->direction ?? 'ltr');
        View::share('enabledLanguages', $this->languageService->getEnabled());

        return $next($request);
    }
}
