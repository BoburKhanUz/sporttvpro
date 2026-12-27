<?php

namespace App\Services\News;

use App\Models\NewsCategory;
use App\Models\NewsImport;
use fivefilters\Readability\Configuration as ReadabilityConfig;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * BITTA RSS manbani o'qib `news_imports` ga yozadi.
 *
 * ──────────────────── NEGA ALOHIDA KLASS ────────────────────
 * Ilgari butun mantiq `ParseNewsCommand` ichida edi va buyruq 63 ta manbani
 * KETMA-KET aylanib chiqardi. Har bir manba uchun: RSS so'rovi + 5 tagacha
 * maqola uchun to'liq HTML so'rovi. Eng yomon holatda bu ~106 daqiqa, cron
 * oynasi esa 30 daqiqa — ya'ni `withoutOverlapping()` keyingi yurishlarni
 * JIMGINA o'tkazib yuborardi va hech kim sezmasdi.
 *
 * Mantiq shu yerga ko'chirilgani uchun endi uni IKKI joy ishlatadi:
 *   • ParseFeedJob   — har manba uchun alohida job, navbatda PARALLEL
 *   • news:parse --sync — eski ketma-ket yo'l (debug va testlar uchun)
 * Takrorlanmaydi, demak vaqt o'tib ajralib ketmaydi.
 *
 * CHIQISH YO'Q: bu klass `$this->line()` qilmaydi — u job ichida ham
 * ishlaydi, u yerda konsol yo'q. Natija massiv sifatida qaytadi,
 * ko'rsatishni chaqiruvchi hal qiladi.
 */
class FeedParser
{
    private string $userAgent;

    private int $timeout;

    private int $minLength;

    public function __construct()
    {
        $this->userAgent = (string) config('news_sources.user_agent');
        $this->timeout = (int) config('news_sources.fetch_timeout', 20);
        $this->minLength = (int) config('news_sources.min_content_length', 300);
    }

    /**
     * Manbani o'qiydi va yangi maqolalarni saqlaydi.
     *
     * @param  array<string, mixed>  $source  config('news_sources.sources') dagi qator
     * @return array{saved: int, duplicate: int, too_short: int, failed: int, rss_empty: bool, discovered: ?string, titles: list<string>}
     */
    public function parse(array $source, bool $dryRun = false): array
    {
        $stats = [
            'saved' => 0,
            'duplicate' => 0,
            'too_short' => 0,
            'failed' => 0,
            'rss_empty' => false,
            'discovered' => null,
            'titles' => [],
        ];

        $rssUrl = (string) ($source['rss'] ?? '');

        if ($rssUrl === '') {
            $stats['rss_empty'] = true;

            return $stats;
        }

        $items = $this->fetchRss($rssUrl);

        // RSS ishlamasa — sayt asosiy sahifasidan avtomatik topishga urinish.
        if ($items === []) {
            $siteBase = preg_replace('#(https?://[^/]+).*#', '$1', $rssUrl);
            $discovered = $this->discoverRssUrl((string) $siteBase);

            if ($discovered && $discovered !== $rssUrl) {
                $stats['discovered'] = $discovered;
                $items = $this->fetchRss($discovered);
            }
        }

        if ($items === []) {
            $stats['rss_empty'] = true;

            return $stats;
        }

        $limit = (int) config('news_sources.max_items_per_source', 5);

        foreach (array_slice($items, 0, $limit) as $item) {
            $url = trim((string) ($item['link'] ?? ''));

            if ($url === '') {
                continue;
            }

            if (NewsImport::where('source_url', $url)->exists()) {
                $stats['duplicate']++;

                continue;
            }

            $content = $this->extractFullContent($url);

            // Ba'zi saytlar (Tribuna.uz) sahifasidan matn ajralmaydi, lekin
            // to'liq matnni lentaning o'zida beradi
            if (mb_strlen((string) $content) < $this->minLength) {
                $content = $item['content'] ?? null;
            }

            if (! $content || mb_strlen($content) < $this->minLength) {
                $stats['too_short']++;

                continue;
            }

            $title = (string) ($item['title'] ?? '');

            $detectedTags = $this->detectTags(
                $title.' '.mb_substr($content, 0, 2000),
                $source['default_tags'] ?? [],
            );

            if ($dryRun) {
                $stats['saved']++;
                $stats['titles'][] = $title;

                continue;
            }

            try {
                NewsImport::create([
                    'source_url' => $url,
                    'source_name' => $source['name'] ?? 'unknown',
                    'source_title' => mb_substr($title, 0, 500),
                    'source_content' => $content,
                    'source_image_url' => $item['image'] ?? null,
                    'source_published_at' => $item['published_at'] ?? null,
                    'source_language' => $source['language'] ?? 'en',
                    'news_category_id' => $this->detectNewsCategory($title, $content)
                        ?? $source['news_category_id']
                        ?? null,
                    'sports_category_id' => $source['sports_category_id'] ?? null,
                    'status' => 'pending',
                    'metadata' => [
                        'rss_description' => mb_substr((string) ($item['description'] ?? ''), 0, 500),
                        'suggested_tags' => $detectedTags,
                    ],
                ]);

                $stats['saved']++;
                $stats['titles'][] = $title;
            } catch (Throwable $e) {
                $stats['failed']++;

                Log::warning('news:parse — importni saqlab bo\'lmadi', [
                    'url' => $url,
                    'source' => $source['name'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    /* ─────────────────── tag va kategoriya aniqlash ─────────────────── */

    /**
     * @param  list<string>  $defaultTags
     * @return list<string>
     */
    private function detectTags(string $text, array $defaultTags = []): array
    {
        $lower = mb_strtolower($text);
        $mapping = (array) config('news_sources.keyword_tags', []);
        $detected = array_values(array_unique($defaultTags));

        foreach ($mapping as $keyword => $tagSlug) {
            if (in_array($tagSlug, $detected, true)) {
                continue;
            }

            // 4 belgidan qisqa kalit so'zlar uchun so'z chegarasi ishlatamiz
            // (ipl, nba, nhl, ufc, atp, wta kabi abbreviaturalar) — aks holda
            // "nba" so'zi boshqa so'z ichidan ham topilib ketardi.
            $found = mb_strlen((string) $keyword) <= 4
                ? (bool) preg_match('/\b'.preg_quote((string) $keyword, '/').'\b/i', $lower)
                : str_contains($lower, (string) $keyword);

            if ($found) {
                $detected[] = $tagSlug;
            }
        }

        return array_values(array_unique($detected));
    }

    /**
     * Sarlavha va matndan yangilik kategoriyasini taxmin qiladi.
     *
     * SLUG BO'YICHA, ID BO'YICHA EMAS.
     * Ilgari bu metod qattiq yozilgan ID qaytarardi (1=Transfers,
     * 2=Match Results, 3=Interviews, 4=Breaking). Agar o'sha qatorlar
     * bo'lmasa — o'chirilgan, qayta yaratilgan yoki yangi muhitda hali
     * seed qilinmagan — `NewsImport::create()` FK buzilishi bilan
     * yiqilardi va xato `catch` da yutilib, import JIMGINA yo'qolardi
     * (hisobotda faqat "failed" raqami o'sardi).
     *
     * Endi slug bo'yicha izlanadi va topilmasa `null` qaytadi — ustun
     * nullable, ya'ni maqola kategoriyasiz bo'lsa ham SAQLANADI.
     * Kategoriyasiz maqola — yo'qolgan maqoladan afzal.
     */
    private function detectNewsCategory(string $title, string $content): ?int
    {
        $lower = mb_strtolower($title.' '.mb_substr($content, 0, 500));

        $slug = match (true) {
            str_contains($lower, 'transfer'),
            str_contains($lower, 'signing'),
            str_contains($lower, 'deal agreed') => 'transfers',

            (bool) preg_match('/\d[-–]\d|\bscore\b|\bwins\b|\bdefeats?\b|\bdraw\b|\bbeats?\b/', $lower) => 'match-results',

            str_contains($lower, 'interview'),
            str_contains($lower, 'exclusive'),
            str_contains($lower, 'i want to') => 'interviews',

            default => 'breaking',
        };

        return $this->categoryId($slug);
    }

    /**
     * Slug → id. Natija xotirada keshlanadi: bitta manbada 5 tagacha
     * maqola bor va har biri uchun so'rov yuborish bekor.
     *
     * @var array<string, int|null>|null
     */
    private ?array $categoryIds = null;

    private function categoryId(string $slug): ?int
    {
        $this->categoryIds ??= NewsCategory::query()
            ->pluck('id', 'slug')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->categoryIds[$slug] ?? null;
    }

    /* ─────────────────── RSS ─────────────────── */

    private function discoverRssUrl(string $siteUrl): ?string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent])
                ->timeout($this->timeout)
                ->get($siteUrl);

            if (! $response->ok()) {
                return null;
            }

            preg_match_all(
                '/<link[^>]+type=["\']application\/(rss|atom)\+xml["\'][^>]*>/i',
                $response->body(),
                $matches,
            );

            foreach ($matches[0] as $tag) {
                if (preg_match('/href=["\']([^"\']+)["\']/', $tag, $href)) {
                    $url = $href[1];

                    if (str_starts_with($url, '/')) {
                        $parsed = parse_url($siteUrl);
                        $url = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '').$url;
                    }

                    return $url;
                }
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function fetchRss(string $url): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent])
                ->timeout($this->timeout)
                ->get($url);

            if (! $response->ok()) {
                return [];
            }

            $xml = @simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NOCDATA);

            if (! $xml) {
                return [];
            }

            $items = [];

            if (isset($xml->channel->item)) {
                foreach ($xml->channel->item as $item) {
                    $items[] = $this->parseRssItem($item);
                }
            } elseif (isset($xml->entry)) {
                foreach ($xml->entry as $entry) {
                    $items[] = $this->parseAtomEntry($entry);
                }
            }

            return array_values(array_filter($items, fn ($i) => ! empty($i['link'])));
        } catch (Throwable $e) {
            Log::warning('news:parse — RSS o\'qilmadi', ['url' => $url, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /** @return array<string, mixed> */
    private function parseRssItem(SimpleXMLElement $item): array
    {
        $link = (string) ($item->link ?? $item->guid ?? '');

        $image = null;

        if (isset($item->enclosure)) {
            $attrs = $item->enclosure->attributes();

            if (str_starts_with((string) ($attrs['type'] ?? ''), 'image/')) {
                $image = (string) ($attrs['url'] ?? null);
            }
        }

        $media = $item->children('media', true);

        if (! $image && isset($media->thumbnail)) {
            $image = (string) ($media->thumbnail->attributes()['url'] ?? null);
        }

        if (! $image && isset($media->content)
            && (string) ($media->content->attributes()['medium'] ?? '') === 'image') {
            $image = (string) ($media->content->attributes()['url'] ?? null);
        }

        if (! $image) {
            preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', (string) $item->description, $m);
            $image = $m[1] ?? null;
        }

        return [
            'title' => $this->cleanTitle((string) $item->title),
            'link' => $link,
            'description' => strip_tags((string) $item->description),
            'published_at' => isset($item->pubDate)
                ? date('Y-m-d H:i:s', strtotime((string) $item->pubDate))
                : null,
            'image' => $image,
            'content' => $this->htmlToText(
                (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded
            ),
        ];
    }

    /** Ayrim lentalar sarlavhani qator tashlab va ikki marta kodlab (`&amp;#8216;`) beradi. */
    private function cleanTitle(string $title): string
    {
        return Str::squish(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Teglar shunchaki olib tashlansa, abzaslar bir-biriga yopishib qoladi. */
    private function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#</(p|div|li|h[1-6]|blockquote)>|<br\s*/?>#i', "\n", $html) ?? $html;

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array<string, mixed> */
    private function parseAtomEntry(SimpleXMLElement $entry): array
    {
        $link = '';

        foreach ($entry->link as $l) {
            if ((string) ($l->attributes()['rel'] ?? 'alternate') === 'alternate') {
                $link = (string) ($l->attributes()['href'] ?? '');
                break;
            }
        }

        return [
            'title' => $this->cleanTitle((string) $entry->title),
            'link' => $link,
            'description' => strip_tags((string) ($entry->summary ?? '')),
            'published_at' => isset($entry->published)
                ? date('Y-m-d H:i:s', strtotime((string) $entry->published))
                : null,
            'image' => null,
        ];
    }

    /* ─────────────────── to'liq matn ─────────────────── */

    private function extractFullContent(string $url): ?string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent])
                ->timeout($this->timeout)
                ->get($url);

            if (! $response->ok()) {
                return null;
            }

            $html = $response->body();

            if (! mb_check_encoding($html, 'UTF-8')) {
                $html = mb_convert_encoding($html, 'UTF-8', mb_detect_encoding($html) ?: 'UTF-8');
            }

            $readability = new Readability(new ReadabilityConfig([
                'fixRelativeURLs' => true,
                'originalURL' => $url,
                'summonCthulhu' => true,
            ]));

            $readability->parse($html);

            $content = $readability->getContent();

            if (! $content) {
                return null;
            }

            return $this->htmlToText($content);
        } catch (ParseException $e) {
            Log::debug('news:parse — readability o\'qiy olmadi', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        } catch (Throwable $e) {
            Log::warning('news:parse — sahifa olinmadi', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
