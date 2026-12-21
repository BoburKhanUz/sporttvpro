# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

**Full dev environment** (server + queue + logs + Vite, all in one):
```bash
composer run dev
```

**First-time setup:**
```bash
composer run setup
```

**Run tests:**
```bash
composer run test
# or a single test file:
php artisan test tests/Feature/SomeTest.php
```

**Build frontend assets:**
```bash
npm run build   # production
npm run dev     # Vite HMR only
```

**Code formatting (Laravel Pint):**
```bash
./vendor/bin/pint
```

**Artisan commands relevant to this project:**
```bash
php artisan stream:health-check          # check all active HLS stream manifests
php artisan stream:health-check --channel=<id>
php artisan analytics:aggregate          # aggregate raw analytics events
php artisan analytics:cleanup            # prune old analytics data
php artisan migrate
php artisan cache:clear
```

## Architecture

### Localized routing
All public pages live under `/{locale}/...` where `{locale}` is a 2-letter code (`en`, `uz`, `ru`, `es`, `ar`, etc.). The root `/` auto-detects locale from the Cloudflare `CF-IPCountry` header then the `Accept-Language` header and redirects. The `SetLocale` middleware sets `app()->setLocale()` and makes the current locale available to all views. Routes use named parameters like `route('home', ['locale' => $locale])`.

### Languages in the database
Enabled languages are stored in the `languages` table, not hardcoded. `LanguageService` caches them (1 h). When adding new language support, add a row to the DB and a file to `lang/`. The `Language` model has `enabled`, `is_default`, and `sort_order` columns.

### Multilingual news
`News` is a parent record (category, status, image, published_at). Per-language content is in `NewsTranslation` (title, slug, body) keyed by `language_id`. Always eager-load translations with `->with(['translations' => fn($q) => $q->where('language_id', $langId)])`.

### Ad system (`app/Services/AdService.php`)
Ads are resolved per slot key + visitor country code with a 3-tier priority:
1. **Country-specific** — `AdNetwork` with matching country codes
2. **Global** — `AdNetwork` with no country codes and `is_fallback = false`
3. **Fallback** — `AdNetwork` with `is_fallback = true`

GeoIP detection order: CF-IPCountry header → MaxMind local DB → ip-api.com API. Results cached 24 h per IP. Ad slot HTML is cached 5 min per slot+country. Use `AdService::clearCache()` after changing ad configuration.

### HLS stream proxy (`app/Http/Controllers/StreamProxyController.php`)
Proxies external m3u8 manifests through the server so streams work cross-origin. Rewrites all segment URLs in the manifest to pass through `/stream-proxy/{id}/segment?url=...`. SSRF protection blocks private IPs and mismatched domains on segment requests. Throttled at 120 req/min.

### Stream health checking
The `stream:health-check` command fetches each active stream's m3u8 URL and validates the manifest. A stream is marked offline (`health_status = 0`) only after 3 consecutive failures (`fail_count >= 3`). Health data stored in `streams` table: `health_status`, `fail_count`, `latency_ms`, `response_code`, `last_checked_at`.

### Cache invalidation
`SitemapCacheObserver` (registered in `AppServiceProvider`) automatically clears relevant cache keys whenever `News`, `SportMatch`, `Channel`, or `SportsCategory` records are created/updated/deleted. Home page data is cached per-locale (2–300 seconds). Sitemap XML is cached separately.

### Admin panel
Accessible at `/admin`. Authentication uses the standard `auth` guard plus `EnsureUserIsAdmin` middleware which checks `users.is_admin`. A `roles`/`permissions` system exists (`app/Models/Role.php`, `app/Models/Permission.php`) but the primary gate for admin access is the `is_admin` boolean column.

### SEO
`SeoService` generates `meta()` arrays (title, description, OG tags) and `hreflangsForRoute()` / `hreflangsForNews()` arrays. Every public controller passes `$seo` and `$hreflangs` to views. The `x-app` layout renders them. Sitemaps are split by type: `sitemap-pages.xml`, `sitemap-channels.xml`, `sitemap-matches.xml`, `sitemap-news.xml`.

### Frontend stack
Vite + Tailwind CSS v4 + Alpine.js. No React/Vue. Blade components in `resources/views/components/` (header, footer, ad, player, channel-card, news-card, language-switcher). Layouts: `layouts/app.blade.php` (public), `layouts/admin.blade.php` (admin).

### Lazy loading policy
`Model::preventLazyLoading()` is always on. In dev it throws; in production it logs a warning. Always eager-load relations explicitly.
