<?php

namespace App\Services;

use App\Models\Language;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LanguageService
{
    /**
     * Cache TTL in seconds (1 hour).
     */
    protected int $cacheTtl = 3600;

    /**
     * Get all enabled languages.
     */
    public function getEnabled(): Collection
    {
        return Cache::remember('languages.enabled', $this->cacheTtl, function () {
            return Language::enabled()->orderBy('sort_order')->get();
        });
    }

    /**
     * Get enabled language codes as array.
     */
    public function getEnabledCodes(): array
    {
        return Cache::remember('languages.enabled_codes', $this->cacheTtl, function () {
            return Language::enabled()->pluck('code')->toArray();
        });
    }

    /**
     * Get the default language code.
     */
    public function getDefaultCode(): string
    {
        return Cache::remember('languages.default_code', $this->cacheTtl, function () {
            return Language::default()->value('code') ?? 'en';
        });
    }

    /**
     * Get language by code.
     */
    public function getByCode(string $code): ?Language
    {
        return $this->getEnabled()->firstWhere('code', $code);
    }

    /**
     * Get language ID by code.
     */
    public function getIdByCode(string $code): ?int
    {
        return $this->getByCode($code)?->id;
    }

    /**
     * Detect the best language from the browser's Accept-Language header.
     *
     * Maps browser language codes + country codes to our available languages.
     * Falls back to the default language if no match is found.
     */
    public function detectFromRequest(Request $request): string
    {
        $enabledCodes = $this->getEnabledCodes();
        $default = $this->getDefaultCode();

        // Country-to-language mapping (for broader geo matching)
        // Only countries whose mapped language is in enabledCodes will match.
        // So you can safely add future languages here — they activate when enabled in DB.
        $countryMap = [
            // Uzbek
            'uz' => 'uz',
            // Russian-speaking countries
            'ru' => 'ru', 'ua' => 'ru', 'by' => 'ru', 'kz' => 'ru', 'kg' => 'ru',
            'tj' => 'ru', 'tm' => 'ru', 'md' => 'ru', 'ge' => 'ru', 'am' => 'ru',
            'az' => 'ru',
            // Arabic-speaking countries
            'sa' => 'ar', 'ae' => 'ar', 'eg' => 'ar', 'iq' => 'ar', 'jo' => 'ar',
            'kw' => 'ar', 'lb' => 'ar', 'ly' => 'ar', 'ma' => 'ar', 'om' => 'ar',
            'qa' => 'ar', 'sd' => 'ar', 'sy' => 'ar', 'tn' => 'ar', 'ye' => 'ar',
            'bh' => 'ar', 'dz' => 'ar', 'ps' => 'ar',
            // Spanish-speaking countries
            'es' => 'es', 'mx' => 'es', 'ar' => 'es', 'co' => 'es', 'pe' => 'es',
            'cl' => 'es', 've' => 'es', 'ec' => 'es', 'gt' => 'es', 'cu' => 'es',
            'bo' => 'es', 'do' => 'es', 'hn' => 'es', 'py' => 'es', 'sv' => 'es',
            'ni' => 'es', 'cr' => 'es', 'pa' => 'es', 'uy' => 'es',
            // German-speaking
            'de' => 'de', 'at' => 'de', 'ch' => 'de', 'li' => 'de',
            // French-speaking
            'fr' => 'fr', 'be' => 'fr', 'sn' => 'fr', 'ci' => 'fr', 'cm' => 'fr',
            'mg' => 'fr', 'ml' => 'fr', 'ne' => 'fr', 'bf' => 'fr', 'td' => 'fr',
            'gn' => 'fr', 'rw' => 'fr', 'ht' => 'fr', 'cd' => 'fr',
            // Portuguese-speaking
            'br' => 'pt', 'pt' => 'pt', 'ao' => 'pt', 'mz' => 'pt',
            // Turkish
            'tr' => 'tr', 'cy' => 'tr',
            // Italian
            'it' => 'it', 'sm' => 'it',
            // Japanese / Korean / Chinese
            'jp' => 'ja', 'kr' => 'ko', 'cn' => 'zh', 'tw' => 'zh', 'hk' => 'zh',
            // Hindi
            'in' => 'hi',
            // English-speaking (explicit)
            'us' => 'en', 'gb' => 'en', 'ca' => 'en', 'au' => 'en', 'nz' => 'en',
            'ie' => 'en', 'za' => 'en', 'ng' => 'en', 'ke' => 'en', 'gh' => 'en',
            'ph' => 'en', 'sg' => 'en',
        ];

        // ── Step 1: Cloudflare CF-IPCountry header (most accurate, free) ──
        $cfCountry = strtolower((string) $request->header('CF-IPCountry', ''));
        if ($cfCountry && $cfCountry !== 'xx' && $cfCountry !== 't1') {
            if (isset($countryMap[$cfCountry]) && in_array($countryMap[$cfCountry], $enabledCodes, true)) {
                return $countryMap[$cfCountry];
            }
        }

        // ── Step 2: Fallback to Accept-Language header ──

        // Language code mapping (browser lang → our lang)
        $langMap = [
            'uz' => 'uz',
            'ru' => 'ru', 'uk' => 'ru', 'be' => 'ru', 'kk' => 'ru', 'ky' => 'ru',
            'tg' => 'ru',
            'ar' => 'ar',
            'es' => 'es',
            'en' => 'en',
            'de' => 'de',
            'fr' => 'fr',
            'pt' => 'pt',
            'tr' => 'tr',
            'it' => 'it',
            'ja' => 'ja',
            'ko' => 'ko',
            'zh' => 'zh',
            'hi' => 'hi',
        ];

        $acceptLanguage = $request->header('Accept-Language', '');
        if (empty($acceptLanguage)) {
            return $default;
        }

        // Parse Accept-Language: "uz,ru;q=0.9,en;q=0.8"
        $languages = [];
        foreach (explode(',', $acceptLanguage) as $part) {
            $part = trim($part);
            if (empty($part)) {
                continue;
            }

            $segments = explode(';', $part);
            $tag = strtolower(trim($segments[0]));
            $quality = 1.0;

            if (isset($segments[1])) {
                $qPart = trim($segments[1]);
                if (str_starts_with($qPart, 'q=')) {
                    $quality = (float) substr($qPart, 2);
                }
            }

            $languages[] = ['tag' => $tag, 'quality' => $quality];
        }

        // Sort by quality descending
        usort($languages, fn ($a, $b) => $b['quality'] <=> $a['quality']);

        foreach ($languages as $lang) {
            $tag = $lang['tag']; // e.g. "uz", "ru-ru", "en-us"
            $parts = explode('-', $tag);
            $primary = $parts[0]; // "uz", "ru", "en"
            $region = $parts[1] ?? null; // "ru", "us", null

            // 1. Direct match: browser lang code is one of our enabled codes
            if (in_array($primary, $enabledCodes, true)) {
                return $primary;
            }

            // 2. Region/country match: e.g. en-UZ → uz
            if ($region && isset($countryMap[$region]) && in_array($countryMap[$region], $enabledCodes, true)) {
                return $countryMap[$region];
            }

            // 3. Language family match: e.g. uk (Ukrainian) → ru
            if (isset($langMap[$primary]) && in_array($langMap[$primary], $enabledCodes, true)) {
                return $langMap[$primary];
            }
        }

        return $default;
    }

    /**
     * Clear all language caches.
     */
    public function clearCache(): void
    {
        Cache::forget('languages.enabled');
        Cache::forget('languages.enabled_codes');
        Cache::forget('languages.default_code');
    }
}
