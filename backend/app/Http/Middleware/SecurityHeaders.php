<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Xavfsizlik sarlavhalari.
 *
 * CSP ni yoqish tartibi (config/security.php da batafsil):
 *   1) .env: CSP_ENABLED=true  — sarlavha yuborila boshlaydi, lekin sukut
 *      bo'yicha Content-Security-Policy-Report-Only rejimida, ya'ni hech narsa
 *      bloklanmaydi.
 *   2) Brauzer konsolida buzilishlarni tekshiring (ayniqsa reklama slotlari,
 *      HLS player va admin muharriri) va yetishmayotgan domenlarni
 *      config/security.php ga yoki CSP_EXTRA_* env'lariga qo'shing.
 *   3) Konsol toza bo'lgach: CSP_REPORT_ONLY=false — siyosat majburiy bo'ladi.
 *
 * Shoshilib majburiy CSP yoqilsa, reklama tarmoqlari va player sinadi.
 *
 * X-XSS-Protection ataylab olib tashlangan — u eskirgan va ba'zi brauzerlarda
 * aksincha XSS vektorini ochishi mumkin; uning o'rnini CSP bosadi.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // HSTS faqat HTTPS orqali kelgan so'rovlarda ma'noga ega.
        if ($request->secure() && config('security.hsts.enabled', true)) {
            $response->headers->set('Strict-Transport-Security', $this->hstsValue());
        }

        if ($policy = $this->cspPolicy($request, $response)) {
            $header = config('security.csp_report_only', true)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';

            $response->headers->set($header, $policy);
        }

        return $response;
    }

    /**
     * Strict-Transport-Security qiymatini yig'adi.
     */
    protected function hstsValue(): string
    {
        $value = 'max-age='.(int) config('security.hsts.max_age', 31536000);

        if (config('security.hsts.include_subdomains', true)) {
            $value .= '; includeSubDomains';
        }

        // preload faqat includeSubDomains bilan birga haqiqiy hisoblanadi.
        if (config('security.hsts.preload', false) && config('security.hsts.include_subdomains', true)) {
            $value .= '; preload';
        }

        return $value;
    }

    /**
     * CSP sarlavhasi qiymatini yig'adi. Yoqilmagan yoki mos kelmaydigan
     * javoblarda null qaytaradi.
     */
    protected function cspPolicy(Request $request, Response $response): ?string
    {
        if (! config('security.csp_enabled', false)) {
            return null;
        }

        // CSP faqat hujjat javoblariga kerak; m3u8 proxy, rasm va JSON
        // javoblariga sarlavha qo'shish befoyda.
        if (! $this->isHtmlResponse($response)) {
            return null;
        }

        // Admin panelda reklama yo'q — u yerda qattiqroq siyosat qo'llanadi.
        $directives = $this->isAdminRequest($request)
            ? config('security.csp_admin', [])
            : config('security.csp', []);

        if (! is_array($directives) || $directives === []) {
            return null;
        }

        $reportOnly = (bool) config('security.csp_report_only', true);
        $strict = $reportOnly || config('security.csp_strict', false)
            ? config('security.csp_strict_directives', [])
            : [];

        $parts = [];

        foreach ($directives as $name => $sources) {
            // null/false — direktivani butunlay o'tkazib yuborish.
            if ($sources === null || $sources === false) {
                continue;
            }

            // Kuzatuv rejimida brauzer buni bajarmaydi, faqat konsolga xato yozadi
            if ($reportOnly && $name === 'upgrade-insecure-requests') {
                continue;
            }

            if (is_array($sources) && in_array($name, $strict, true)) {
                $sources = array_diff($sources, ['https:']);
            }

            // Bo'sh massiv — qiymatsiz direktiva (upgrade-insecure-requests).
            if ($sources === [] || $sources === true) {
                $parts[] = $name;

                continue;
            }

            $values = is_array($sources) ? $sources : [$sources];
            $values = array_values(array_unique(array_filter(array_map('trim', $values), fn ($v) => $v !== '')));

            if ($values === []) {
                continue;
            }

            $parts[] = $name.' '.implode(' ', $values);
        }

        if ($parts === []) {
            return null;
        }

        if ($reportUri = config('security.csp_report_uri')) {
            $parts[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $parts);
    }

    /**
     * So'rov admin paneliga tegishlimi?
     */
    protected function isAdminRequest(Request $request): bool
    {
        $paths = config('security.admin_paths', ['admin', 'admin/*']);

        return $request->is(...$paths);
    }

    /**
     * Javob HTML hujjatmi? (Content-Type bo'lmasa ham HTML deb qaraymiz.)
     */
    protected function isHtmlResponse(Response $response): bool
    {
        $contentType = $response->headers->get('Content-Type');

        if ($contentType === null || $contentType === '') {
            return true;
        }

        return str_contains(strtolower($contentType), 'text/html');
    }
}
