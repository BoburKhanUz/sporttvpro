<?php

namespace App\Services;

use App\Models\AdNetwork;
use App\Models\AdSlot;
use App\Support\CountryCodes;
use GeoIp2\Database\Reader;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AdService
{
    private const CACHE_KEY_VERSION = 'ad:version';

    /**
     * Get the ad HTML for a given slot + country.
     *
     * Resolution:
     * 1. Find active networks targeting this country (by priority DESC)
     * 2. For each network, check if it has an active placement for this slot
     * 3. Return first match's ad_code
     */
    public function getAdForSlot(string $slotKey, ?string $countryCode = null): ?string
    {
        if (! config('ads.enabled', true)) {
            return null;
        }

        try {
            return $this->doGetAdForSlot($slotKey, $countryCode);
        } catch (QueryException $e) {
            // Tables don't exist yet — migration not run
            return null;
        }
    }

    protected function doGetAdForSlot(string $slotKey, ?string $countryCode = null): ?string
    {
        $cc = $countryCode ? strtoupper($countryCode) : null;
        $cacheKey = "ad:{$slotKey}:".($cc ?? 'XX');
        $version = $this->cacheVersion();

        // Versiya qiymat ichida, kalitda emas: kalitda bo'lsa har tozalashdan
        // keyin database/file drayverida egasiz qatorlar to'planardi.
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ($cached['version'] ?? null) === $version) {
            return $cached['html'];
        }

        $ttl = $this->cacheTtl();
        $html = $this->resolveAd($slotKey, $cc);

        // null ham massiv ichida saqlanadi, aks holda sozlanmagan slot har
        // sahifada bazaga borardi.
        Cache::put($cacheKey, ['version' => $version, 'html' => $html], $ttl);

        return $html;
    }

    protected function resolveAd(string $slotKey, ?string $cc): ?string
    {
        return $this->previewAdForSlot($slotKey, $cc)['ad_code'] ?? null;
    }

    /**
     * Slot + davlat uchun qaysi reklama chiqadi (keshsiz).
     *
     * Sayt ham, admin panel ham SHU yo'ldan foydalanadi: tanlash qoidasi ikki joyda
     * yozilsa, panel bir reklamani ko'rsatib, saytda boshqasi chiqishi mumkin edi.
     */
    public function previewAdForSlot(string $slotKey, ?string $countryCode): ?array
    {
        $slot = AdSlot::active()->where('key', $slotKey)->first();

        return $slot ? $this->pick($this->activeNetworks(), $slot, $countryCode ? strtoupper($countryCode) : null) : null;
    }

    /**
     * Har davlatda har slotga nima chiqishi — admin bo'sh qolgan joyni ko'rsin.
     *
     * @return array{slots: Collection<int, AdSlot>, rows: array<string, array<string, ?array>>} qator kaliti — davlat kodi, `*` — qolgan davlatlar
     */
    public function coverage(): array
    {
        $slots = AdSlot::active()->orderBy('sort_order')->get();
        $networks = $this->activeNetworks();
        $countries = $networks->pluck('country_codes')->flatten()->filter()->unique()->sort()->values();

        $rows = [];
        foreach ([...$countries, '*'] as $country) {
            foreach ($slots as $slot) {
                $rows[$country][$slot->key] = $this->pick($networks, $slot, $country === '*' ? null : $country);
            }
        }

        return compact('slots', 'rows');
    }

    /** @return Collection<int, AdNetwork> */
    protected function activeNetworks(): Collection
    {
        return AdNetwork::active()
            ->with(['placements' => fn ($q) => $q->where('is_active', true)])
            ->orderByDesc('priority')
            // Teng ustuvorlikda Postgres tartibni kafolatlamaydi: reklama o'zidan-o'zi almashib turardi.
            ->orderBy('id')
            ->get();
    }

    /**
     * Ustuvorlik: shu davlat → hamma davlat → zaxira.
     *
     * @param  Collection<int, AdNetwork>  $networks
     */
    protected function pick(Collection $networks, AdSlot $slot, ?string $cc): ?array
    {
        $tiers = [
            'country' => fn (AdNetwork $n) => $cc !== null && in_array($cc, $n->country_codes ?? [], true),
            'global' => fn (AdNetwork $n) => empty($n->country_codes) && ! $n->is_fallback,
            'fallback' => fn (AdNetwork $n) => $n->is_fallback,
        ];

        foreach ($tiers as $tier => $matches) {
            foreach ($networks->filter($matches) as $network) {
                if ($placement = $network->placements->firstWhere('ad_slot_id', $slot->id)) {
                    return [
                        'network' => $network,
                        'placement' => $placement,
                        'tier' => $tier,
                        'country' => $cc,
                        'ad_code' => $placement->ad_code,
                    ];
                }
            }
        }

        return null;
    }

    /* ─────────────────────────────────────────────────────
     * GeoIP Detection — Multi-tier, fast, reliable
     * ───────────────────────────────────────────────────── */

    /**
     * Tashrifchi davlati: CDN sarlavhasi → MaxMind bazasi → ip-api.com.
     *
     * null — aniqlanmadi: faqat "hamma davlat" va zaxira reklamalari chiqadi. Ilgari
     * bunday tashrifchi sukut davlat (UZ) deb olinardi va begona davlat reklamasini ko'rardi.
     */
    public function detectCountry(string $ip): ?string
    {
        // Sarlavha IP bo'yicha KESHLANMAYDI: u har so'rovda tayyor va aniq, keshdagi
        // qiymat esa IP boshqa davlatga o'tganda bir sutka eskirib turardi.
        if ($country = $this->countryFromHeaders()) {
            return $country;
        }

        if ($this->isPrivateIp($ip)) {
            return CountryCodes::normalize(config('ads.default_country', 'UZ'));
        }

        $key = "geoip:{$ip}";
        $cached = Cache::get($key);

        if ($cached === null) {
            $cached = $this->detectFromMaxMind($ip) ?? $this->detectFromApi($ip) ?? '';

            // Muvaffaqiyatsizlik qisqa saqlanadi: xizmat bir soniya javob bermagani
            // uchun tashrifchi bir sutka "davlatsiz" qolmasin.
            Cache::put($key, $cached, $cached === '' ? 300 : (int) config('ads.cache.geoip', 86400));
        }

        return CountryCodes::normalize($cached);
    }

    public function countryFromHeaders(): ?string
    {
        foreach (config('ads.geoip.headers', []) as $header) {
            if ($country = CountryCodes::normalize(request()->header($header))) {
                return $country;
            }
        }

        return null;
    }

    protected function detectFromMaxMind(string $ip): ?string
    {
        $dbPath = config('ads.geoip.maxmind_db');

        if (! $dbPath || ! file_exists($dbPath) || ! class_exists(Reader::class)) {
            return null;
        }

        try {
            $reader = new Reader($dbPath);

            return CountryCodes::normalize($reader->country($ip)->country->isoCode);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function detectFromApi(string $ip): ?string
    {
        if (! config('ads.geoip.api.enabled', true)) {
            return null;
        }

        try {
            $timeout = config('ads.geoip.api.timeout', 2);
            $url = str_replace('{ip}', $ip, config('ads.geoip.api.url'));

            $response = Http::timeout($timeout)->connectTimeout(1)->get($url);

            if ($response->successful() && $response->json('status') === 'success') {
                return CountryCodes::normalize($response->json('countryCode'));
            }
        } catch (\Exception $e) {
            Log::debug("GeoIP API failed for {$ip}: ".$e->getMessage());
        }

        return null;
    }

    /* ── Cache ── */

    /**
     * Barcha slot va mamlakatlar uchun keshni birdaniga eskirtiradi.
     *
     * Kalitlar sanalmaydi: qaysi mamlakatdan tashrif bo'lganini bilmaymiz,
     * teglar esa database/file drayverida ishlamaydi.
     */
    public function clearCache(): void
    {
        Cache::forever(self::CACHE_KEY_VERSION, (string) Str::uuid());
    }

    /**
     * Versiya tasodifiy, hisoblagich emas: kalit keshdan tushib qolsa hisoblagich
     * 1 dan boshlanib, hali tirik eski yozuvlarni qayta "yaroqli" qilardi.
     */
    protected function cacheVersion(): string
    {
        $version = Cache::get(self::CACHE_KEY_VERSION);

        if ($version === null) {
            // add() atomar: bir vaqtdagi so'rovlar bitta versiyada kelishadi.
            Cache::add(self::CACHE_KEY_VERSION, $new = (string) Str::uuid());
            $version = Cache::get(self::CACHE_KEY_VERSION, $new);
        }

        return $version;
    }

    /**
     * Kesh eng yaqin kampaniya chegarasidan (starts_at/ends_at) oshmaydi: bo'sh
     * natija ham keshlangani uchun kampaniya aks holda kechikib boshlanardi.
     */
    protected function cacheTtl(): int
    {
        $ttl = (int) config('ads.cache.ads', 300);
        $now = now()->startOfSecond();

        $boundary = AdNetwork::where('is_active', true)
            ->where(fn ($q) => $q->where('starts_at', '>', $now)->orWhere('ends_at', '>=', $now))
            ->get(['starts_at', 'ends_at'])
            // ends_at soniyasining o'zida reklama hali faol (AdNetwork::scopeActive).
            ->flatMap(fn (AdNetwork $n) => [$n->starts_at, $n->ends_at?->addSecond()])
            ->filter(fn ($at) => $at?->gt($now))
            ->min();

        return $boundary ? min($ttl, (int) $now->diffInSeconds($boundary)) : $ttl;
    }

    protected function isPrivateIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
