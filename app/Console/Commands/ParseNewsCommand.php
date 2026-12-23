<?php

namespace App\Console\Commands;

use App\Models\NewsImport;
// fivefilters/readability.php — `andreskrey/readability.php` ning rasmiy
// davomchisi (asl paket TASHLAB KETILGAN va `composer audit` shuni xabar
// qiladi). Bu fork, ya'ni klass nomlari, konstruktor va metodlar bir xil —
// o'zgargan yagona narsa namespace. Sozlama kalitlari (fixRelativeURLs,
// originalURL, summonCthulhu) ham o'sha-o'sha; ikkalasi ham tekshirilgan.
use fivefilters\Readability\Configuration as ReadabilityConfig;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ParseNewsCommand extends Command
{
    protected $signature = 'news:parse
                            {--source= : Faqat bitta manba nomi (masalan: "BBC Sport – Football")}
                            {--dry-run : DB ga yozmasdan nima topilishini ko\'rsatadi}';

    protected $description = 'RSS manbalardan yangiliklar tortib news_imports ga saqlaydi';

    private string $userAgent;

    private int $timeout;

    private int $minLength;

    public function handle(): int
    {
        $this->userAgent = config('news_sources.user_agent');
        $this->timeout = config('news_sources.fetch_timeout', 20);
        $this->minLength = config('news_sources.min_content_length', 300);

        $sources = collect(config('news_sources.sources'))
            ->filter(fn ($s) => $s['enabled'] ?? true)
            ->when(
                $this->option('source'),
                fn ($col) => $col->filter(fn ($s) => $s['name'] === $this->option('source'))
            );

        if ($sources->isEmpty()) {
            $this->warn('Hech qanday manba topilmadi.');

            return self::SUCCESS;
        }

        $totalSaved = 0;

        foreach ($sources as $source) {
            $this->info("⏳ {$source['name']} ...");
            $saved = $this->processSource($source);
            $totalSaved += $saved;
            $this->line("   ✓ {$saved} ta yangi maqola saqlandi.");
        }

        $this->info("Jami {$totalSaved} ta yangi import.");

        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────────────────────────────────

    private function processSource(array $source): int
    {
        $rssUrl = $source['rss'];
        $items = $this->fetchRss($rssUrl);

        // RSS ishlamasa, sayt asosiy sahifasidan avtomatik topishga urinish
        if (empty($items)) {
            $siteBase = preg_replace('#(https?://[^/]+).*#', '$1', $rssUrl);
            $discovered = $this->discoverRssUrl($siteBase);
            if ($discovered && $discovered !== $rssUrl) {
                $this->line("   ↻ Auto-discovered RSS: {$discovered}");
                $items = $this->fetchRss($discovered);
            }
        }

        if (empty($items)) {
            $this->warn("   RSS bo'sh yoki o'qilmadi: {$rssUrl}");

            return 0;
        }

        $limit = config('news_sources.max_items_per_source', 5);
        $saved = 0;

        foreach (array_slice($items, 0, $limit) as $item) {
            $url = trim($item['link'] ?? '');

            if (! $url) {
                continue;
            }

            if (NewsImport::where('source_url', $url)->exists()) {
                $this->line("   — skip (duplicate): {$url}");

                continue;
            }

            $content = $this->extractFullContent($url);

            if (! $content || mb_strlen($content) < $this->minLength) {
                $this->line("   — skip (too short): {$url}");

                continue;
            }

            // Kalit so'z asosida taglarni aniqlash
            $detectedTags = $this->detectTags(
                ($item['title'] ?? '').' '.mb_substr($content, 0, 2000),
                $source['default_tags'] ?? []
            );

            // news_category_id ni aniqlab olish
            $newsCategoryId = $this->detectNewsCategory($item['title'] ?? '', $content);

            if ($this->option('dry-run')) {
                $this->line("   [dry-run] \"{$item['title']}\"");
                $this->line('            tags: '.implode(', ', $detectedTags));
                $saved++;

                continue;
            }

            try {
                NewsImport::create([
                    'source_url' => $url,
                    'source_name' => $source['name'],
                    'source_title' => mb_substr($item['title'], 0, 500),
                    'source_content' => $content,
                    'source_image_url' => $item['image'] ?? null,
                    'source_published_at' => $item['published_at'] ?? null,
                    'source_language' => $source['language'] ?? 'en',
                    'news_category_id' => $newsCategoryId ?? $source['news_category_id'] ?? null,
                    'sports_category_id' => $source['sports_category_id'] ?? null,
                    'status' => 'pending',
                    'metadata' => [
                        'rss_description' => mb_substr($item['description'] ?? '', 0, 500),
                        'suggested_tags' => $detectedTags,
                    ],
                ]);
                $saved++;
            } catch (\Throwable $e) {
                Log::warning('news:parse save error', ['url' => $url, 'error' => $e->getMessage()]);
            }
        }

        return $saved;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Tag detection — kalit so'z → tag slug
    // ──────────────────────────────────────────────────────────────────────────

    private function detectTags(string $text, array $defaultTags = []): array
    {
        $lower = mb_strtolower($text);
        $mapping = config('news_sources.keyword_tags', []);
        $detected = array_values(array_unique($defaultTags));

        foreach ($mapping as $keyword => $tagSlug) {
            if (in_array($tagSlug, $detected)) {
                continue;
            }

            // 4 belgidan qisqa kalit so'zlar uchun word boundary ishlatamiz
            // (ipl, nba, nhl, ufc, atp, wta kabi abbreviaturalar)
            if (mb_strlen($keyword) <= 4) {
                if (preg_match('/\b'.preg_quote($keyword, '/').'\b/i', $lower)) {
                    $detected[] = $tagSlug;
                }
            } else {
                if (str_contains($lower, $keyword)) {
                    $detected[] = $tagSlug;
                }
            }
        }

        return array_values(array_unique($detected));
    }

    // news_category_id ni sarlavha/matndan aniqlash
    private function detectNewsCategory(string $title, string $content): ?int
    {
        $lower = mb_strtolower($title.' '.mb_substr($content, 0, 500));

        if (str_contains($lower, 'transfer') || str_contains($lower, 'signing') || str_contains($lower, 'deal agreed')) {
            return 1; // Transfers
        }

        if (preg_match('/\d[-–]\d|\bscore\b|\bwins\b|\bdefeats?\b|\bdraw\b|\bbeats?\b/', $lower)) {
            return 2; // Match Results
        }

        if (str_contains($lower, 'interview') || str_contains($lower, 'exclusive') || str_contains($lower, 'i want to')) {
            return 3; // Interviews
        }

        return 4; // Breaking News (default)
    }

    // ──────────────────────────────────────────────────────────────────────────
    // RSS URL auto-discovery
    // ──────────────────────────────────────────────────────────────────────────

    private function discoverRssUrl(string $siteUrl): ?string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent])
                ->timeout($this->timeout)
                ->get($siteUrl);

            if (! $response->ok()) {
                return null;
            }

            $html = $response->body();

            // <link rel="alternate" type="application/rss+xml" href="...">
            preg_match_all('/<link[^>]+type=["\']application\/(rss|atom)\+xml["\'][^>]*>/i', $html, $matches);

            foreach ($matches[0] as $tag) {
                if (preg_match('/href=["\']([^"\']+)["\']/', $tag, $href)) {
                    $url = $href[1];
                    // Nisbiy URL ni to'liqqa o'tkazish
                    if (str_starts_with($url, '/')) {
                        $parsed = parse_url($siteUrl);
                        $url = $parsed['scheme'].'://'.$parsed['host'].$url;
                    }

                    return $url;
                }
            }

            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // RSS parsing
    // ──────────────────────────────────────────────────────────────────────────

    private function fetchRss(string $url): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent])
                ->timeout($this->timeout)
                ->get($url);

            if (! $response->ok()) {
                return [];
            }

            $xml = @simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA);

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

            return array_filter($items, fn ($i) => ! empty($i['link']));
        } catch (\Throwable $e) {
            Log::warning('news:parse RSS fetch error', ['url' => $url, 'error' => $e->getMessage()]);

            return [];
        }
    }

    private function parseRssItem(\SimpleXMLElement $item): array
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
        if (! $image && isset($media->content)) {
            $type = (string) ($media->content->attributes()['medium'] ?? '');
            if ($type === 'image') {
                $image = (string) ($media->content->attributes()['url'] ?? null);
            }
        }

        // og:image fallback from description HTML
        if (! $image) {
            preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', (string) $item->description, $m);
            $image = $m[1] ?? null;
        }

        return [
            'title' => (string) $item->title,
            'link' => $link,
            'description' => strip_tags((string) $item->description),
            'published_at' => isset($item->pubDate)
                ? date('Y-m-d H:i:s', strtotime((string) $item->pubDate))
                : null,
            'image' => $image,
        ];
    }

    private function parseAtomEntry(\SimpleXMLElement $entry): array
    {
        $link = '';
        foreach ($entry->link as $l) {
            $rel = (string) ($l->attributes()['rel'] ?? 'alternate');
            if ($rel === 'alternate') {
                $link = (string) ($l->attributes()['href'] ?? '');
                break;
            }
        }

        return [
            'title' => (string) $entry->title,
            'link' => $link,
            'description' => strip_tags((string) ($entry->summary ?? '')),
            'published_at' => isset($entry->published)
                ? date('Y-m-d H:i:s', strtotime((string) $entry->published))
                : null,
            'image' => null,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Full content via Readability
    // ──────────────────────────────────────────────────────────────────────────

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

            return trim(strip_tags($content));
        } catch (ParseException $e) {
            Log::debug('news:parse readability failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        } catch (\Throwable $e) {
            Log::warning('news:parse fetch failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
