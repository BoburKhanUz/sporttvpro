<?php

namespace App\Services;

use App\Models\AdNetwork;
use App\Models\AdPlacement;
use App\Models\AdSlot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AdService
{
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
        } catch (\Illuminate\Database\QueryException $e) {
            // Tables don't exist yet — migration not run
            return null;
        }
    }

    protected function doGetAdForSlot(string $slotKey, ?string $countryCode = null): ?string
    {
        $ttl = config('ads.cache.ads', 300);
        $cc = $countryCode ? strtoupper($countryCode) : 'xx';
        $cacheKey = "ad:{$slotKey}:{$cc}";

        return Cache::remember($cacheKey, $ttl, function () use ($slotKey, $countryCode) {
            $slot = AdSlot::active()->where('key', $slotKey)->first();

            if (! $slot) {
                return null;
            }

            $cc = $countryCode ? strtoupper($countryCode) : null;

            // Get all active networks with placements for this slot eager-loaded
            $networks = AdNetwork::active()
                ->with(['placements' => fn ($q) => $q->where('ad_slot_id', $slot->id)->where('is_active', true)])
                ->orderByDesc('priority')
                ->get();

            // 1. Country-specific match
            if ($cc) {
                foreach ($networks as $network) {
                    if (! empty($network->country_codes) && in_array($cc, $network->country_codes, true)) {
                        $placement = $network->placements->first();
                        if ($placement) {
                            return $placement->ad_code;
                        }
                    }
                }
            }

            // 2. Global networks (country_codes = null, not fallback)
            foreach ($networks as $network) {
                if (empty($network->country_codes) && ! $network->is_fallback) {
                    $placement = $network->placements->first();
                    if ($placement) {
                        return $placement->ad_code;
                    }
                }
            }

            // 3. Fallback networks
            foreach ($networks as $network) {
                if ($network->is_fallback) {
                    $placement = $network->placements->first();
                    if ($placement) {
                        return $placement->ad_code;
                    }
                }
            }

            return null;
        });
    }

    /**
     * Get active placement for network+slot.
     */
    protected function getPlacement(AdNetwork $network, AdSlot $slot): ?AdPlacement
    {
        return AdPlacement::where('ad_network_id', $network->id)
            ->where('ad_slot_id', $slot->id)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Preview: which ad would show for slot+country (no cache).
     */
    public function previewAdForSlot(string $slotKey, string $countryCode): ?array
    {
        $slot = AdSlot::active()->where('key', $slotKey)->first();
        if (! $slot) {
            return null;
        }

        $cc = strtoupper($countryCode);
        $networks = AdNetwork::active()->orderByDesc('priority')->get();

        // Country match
        foreach ($networks as $network) {
            if (! empty($network->country_codes) && in_array($cc, $network->country_codes, true)) {
                $placement = $this->getPlacement($network, $slot);
                if ($placement) {
                    return [
                        'network'   => $network,
                        'placement' => $placement,
                        'tier'      => 'country',
                        'country'   => $cc,
                        'ad_code'   => $placement->ad_code,
                    ];
                }
            }
        }

        // Global
        foreach ($networks as $network) {
            if (empty($network->country_codes) && ! $network->is_fallback) {
                $placement = $this->getPlacement($network, $slot);
                if ($placement) {
                    return [
                        'network'   => $network,
                        'placement' => $placement,
                        'tier'      => 'global',
                        'country'   => $cc,
                        'ad_code'   => $placement->ad_code,
                    ];
                }
            }
        }

        // Fallback
        foreach ($networks as $network) {
            if ($network->is_fallback) {
                $placement = $this->getPlacement($network, $slot);
                if ($placement) {
                    return [
                        'network'   => $network,
                        'placement' => $placement,
                        'tier'      => 'fallback',
                        'country'   => $cc,
                        'ad_code'   => $placement->ad_code,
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
     * Detect country code from IP.
     * 3-tier: HTTP headers → MaxMind local DB → ip-api.com
     * Cached 24h per IP. Falls back to config default.
     */
    public function detectCountry(string $ip): ?string
    {
        if (in_array($ip, ['127.0.0.1', '::1']) || $this->isPrivateIp($ip)) {
            return config('ads.default_country', 'UZ');
        }

        $ttl = config('ads.cache.geoip', 86400);

        return Cache::remember("geoip:{$ip}", $ttl, function () use ($ip) {
            return $this->detectFromHeaders()
                ?? $this->detectFromMaxMind($ip)
                ?? $this->detectFromApi($ip)
                ?? config('ads.default_country', 'UZ');
        });
    }

    protected function detectFromHeaders(): ?string
    {
        foreach (config('ads.geoip.headers', []) as $header) {
            $value = request()->header($header);
            if ($value && strlen($value) === 2 && $value !== 'XX') {
                return strtoupper($value);
            }
        }

        return null;
    }

    protected function detectFromMaxMind(string $ip): ?string
    {
        $dbPath = config('ads.geoip.maxmind_db');

        if (! $dbPath || ! file_exists($dbPath) || ! class_exists(\GeoIp2\Database\Reader::class)) {
            return null;
        }

        try {
            $reader = new \GeoIp2\Database\Reader($dbPath);
            return strtoupper($reader->country($ip)->country->isoCode);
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
                return strtoupper($response->json('countryCode'));
            }
        } catch (\Exception $e) {
            Log::debug("GeoIP API failed for {$ip}: " . $e->getMessage());
        }

        return null;
    }

    /* ── Cache ── */

    public function clearCache(): void
    {
        Cache::forget('ad_slots:active');
        $slots = AdSlot::pluck('key');

        // Collect all known country codes (including recently deleted networks’ via broader set)
        $countryCodes = collect(config('ads.known_countries', []))
            ->merge(
                AdNetwork::whereNotNull('country_codes')
                    ->pluck('country_codes')
                    ->flatten()
            )
            ->push('xx')
            ->map(fn ($c) => strtoupper($c))
            ->unique()
            ->values();

        foreach ($slots as $key) {
            foreach ($countryCodes as $cc) {
                Cache::forget("ad:{$key}:{$cc}");
            }
        }
    }

    protected function isPrivateIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
