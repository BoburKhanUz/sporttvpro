<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Brauzer yuboradigan hisobotlar: tezlik (web vitals) va CSP buzilishlari.
 *
 * Tokensiz: ikkalasini ham tashrifchining brauzeri yuboradi, ya'ni token ochiq
 * turardi. Demak raqamlarni soxtalashtirish mumkin — ular qaror uchun ishora,
 * isbot emas. IP, cookie va user-agent ATAYLAB saqlanmaydi.
 */
class BrowserReportController extends Controller
{
    private const METRICS = ['LCP', 'INP', 'CLS', 'FCP', 'TTFB'];

    /** Turli manba soni: begona odam jadvalni tasodifiy hostlar bilan to'ldirmasin. */
    public const CSP_ROW_LIMIT = 500;

    public function vitals(Request $request): Response
    {
        $data = $request->validate([
            'page' => ['required', 'string', 'max:60', fn ($attribute, $value, $fail) => Route::has($value) || $fail('Noma\'lum sahifa.')],
            'device' => 'required|in:mobile,desktop',
            'metrics' => 'required|array:'.implode(',', self::METRICS),
            // 10 daqiqadan katta qiymat — uxlab qolgan noutbuk, o'lchov emas
            'metrics.*' => 'numeric|min:0|max:600000',
        ]);

        $rows = [];
        foreach ($data['metrics'] as $metric => $value) {
            $rows[] = ['metric' => $metric, 'value' => $value, 'page' => $data['page'], 'device' => $data['device'], 'created_at' => now()];
        }
        DB::table('web_vitals')->insert($rows);

        return response()->noContent();
    }

    public function csp(Request $request): Response
    {
        // Brauzer `application/csp-report` yuboradi, Laravel uni JSON deb o'qimaydi
        $body = $request->getContent();
        $report = strlen($body) <= 16384 ? (json_decode($body, true)['csp-report'] ?? null) : null;

        $directive = $this->text($report['effective-directive'] ?? $report['violated-directive'] ?? null, 40);
        $source = $this->source($report['blocked-uri'] ?? null);

        if ($directive === null || $source === null) {
            return response()->noContent();
        }

        $key = ['directive' => $directive, 'source' => $source];
        $known = DB::table('csp_violations')->where($key)->exists();

        if ($known || DB::table('csp_violations')->count() < self::CSP_ROW_LIMIT) {
            DB::table('csp_violations')->insertOrIgnore($key + [
                'page' => $this->text(parse_url((string) $this->text($report['document-uri'] ?? null, 2000), PHP_URL_PATH) ?: null, 191),
                'hits' => 0,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
            DB::table('csp_violations')->where($key)->update(['hits' => DB::raw('hits + 1'), 'last_seen_at' => now()]);
        }

        return response()->noContent();
    }

    /** To'liq manzil emas, faqat host: so'rov qatorida shaxsiy ma'lumot bo'lishi mumkin. */
    private function source(mixed $uri): ?string
    {
        $uri = $this->text($uri, 2000);
        if ($uri === null) {
            return null;
        }

        $scheme = parse_url($uri, PHP_URL_SCHEME);
        // Kengaytmalar (chrome-extension:// …) tashrifchiniki, saytniki emas
        if (is_string($scheme) && ! in_array($scheme, ['http', 'https', 'ws', 'wss'], true)) {
            return str_contains($uri, 'extension') ? null : mb_substr($scheme, 0, 191).':';
        }

        $host = parse_url($uri, PHP_URL_HOST);

        return mb_substr(is_string($host) ? "{$scheme}://{$host}" : $uri, 0, 191);
    }

    private function text(mixed $value, int $max): ?string
    {
        // Postgres buzuq UTF-8 va NUL belgini rad etadi
        return is_string($value) && $value !== ''
            ? mb_substr(str_replace("\0", '', mb_scrub($value, 'UTF-8')), 0, $max)
            : null;
    }
}
