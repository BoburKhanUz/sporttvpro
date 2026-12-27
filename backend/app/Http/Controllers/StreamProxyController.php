<?php

namespace App\Http\Controllers;

use App\Models\Stream;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StreamProxyController extends Controller
{
    /** Qo'lda kuzatiladigan maksimal redirect soni. */
    protected const MAX_REDIRECTS = 3;

    /** Proxy orqali o'tkaziladigan maksimal javob hajmi (20 MB). */
    protected const MAX_BODY_BYTES = 20 * 1024 * 1024;

    /** Ruxsat etilgan Content-Type'lar oq ro'yxati. */
    protected const ALLOWED_CONTENT_TYPES = [
        'application/vnd.apple.mpegurl',
        'application/x-mpegurl',
        'audio/mpegurl',
        'video/mp2t',
        'video/mp4',
        'application/octet-stream',
        'application/dash+xml',
    ];

    /**
     * Proxy an m3u8 manifest — rewrites segment URLs to also pass through proxy.
     */
    public function manifest(Request $request, int $stream)
    {
        $streamModel = Stream::active()->findOrFail($stream);

        // SSRF protection: block internal URLs
        if ($this->isInternalUrl($streamModel->url)) {
            return response('Forbidden', 403);
        }

        try {
            // Redirect'lar qo'lda kuzatiladi — har bir qadam qayta tekshiriladi
            $fetched = $this->fetchSafely($streamModel->url, 10, [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Referer' => $this->extractReferer($streamModel->url),
                'Origin' => $this->extractOrigin($streamModel->url),
            ]);

            if ($fetched === null) {
                return response('Forbidden', 403);
            }

            /** @var ClientResponse $response */
            $response = $fetched['response'];

            if (! $response->successful()) {
                return response('Stream unavailable', $response->status());
            }

            // Content-Type oq ro'yxatdan o'tmasa — o'z originimizdan begona kontent tarqatmaymiz
            if ($this->allowedContentType($response) === null) {
                Log::warning('StreamProxy: manifest uchun ruxsat etilmagan Content-Type', [
                    'stream' => $stream,
                    'content_type' => $response->header('Content-Type'),
                ]);

                return response('Bad upstream content type', 502);
            }

            $body = $this->readLimitedBody($response, $stream);
            if ($body === null) {
                return response('Upstream response too large', 502);
            }

            // Use the final URL after redirects for correct relative path resolution
            $body = $this->rewriteManifest($body, $fetched['final_url'], $stream);

            return response($body, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'no-cache, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Exception $e) {
            Log::warning('StreamProxy: manifest xatosi', ['stream' => $stream, 'error' => $e->getMessage()]);

            return response('Proxy error', 502);
        }
    }

    /**
     * Proxy a segment (.ts) or sub-playlist file.
     */
    public function segment(Request $request, int $stream)
    {
        $segmentUrl = $request->query('url');

        if (! $segmentUrl || ! filter_var($segmentUrl, FILTER_VALIDATE_URL)) {
            return response('Invalid segment URL', 400);
        }

        // SSRF protection: block internal URLs
        if ($this->isInternalUrl($segmentUrl)) {
            return response('Forbidden', 403);
        }

        // Verify stream exists and segment domain matches stream host
        $streamModel = Stream::active()->findOrFail($stream);
        $streamHost = parse_url($streamModel->url, PHP_URL_HOST);
        $segmentHost = parse_url($segmentUrl, PHP_URL_HOST);
        $sameHost = $streamHost && $segmentHost && $segmentHost === $streamHost;

        // Manifest boshqa hostga redirect bo'lgan bo'lsa segmentlar ham o'sha
        // yerda. Bunday havolani faqat O'ZIMIZ imzolaganmiz (rewriteManifest),
        // shuning uchun mijoz ixtiyoriy hostni proksiga berolmaydi.
        if (! $sameHost && ! hash_equals(
            $this->segmentSignature($stream, $segmentUrl),
            is_string($request->query('sig')) ? $request->query('sig') : ''
        )) {
            return response('Domain mismatch', 403);
        }

        try {
            // Redirect'lar qo'lda kuzatiladi — har bir qadam qayta tekshiriladi
            $fetched = $this->fetchSafely($segmentUrl, 15, [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Referer' => $this->extractReferer($segmentUrl),
            ]);

            if ($fetched === null) {
                return response('Forbidden', 403);
            }

            /** @var ClientResponse $response */
            $response = $fetched['response'];

            if (! $response->successful()) {
                return response('Segment unavailable', $response->status());
            }

            $contentType = $this->allowedContentType($response);
            if ($contentType === null) {
                Log::warning('StreamProxy: segment uchun ruxsat etilmagan Content-Type', [
                    'stream' => $stream,
                    'content_type' => $response->header('Content-Type'),
                ]);

                return response('Bad upstream content type', 502);
            }

            $body = $this->readLimitedBody($response, $stream);
            if ($body === null) {
                return response('Upstream response too large', 502);
            }

            // If it's a sub-playlist, rewrite URLs too
            if (str_contains($body, '#EXTM3U')) {
                $body = $this->rewriteManifest($body, $fetched['final_url'], $stream);
                $contentType = 'application/vnd.apple.mpegurl';
            }

            return response($body, 200, [
                'Content-Type' => $contentType,
                'Cache-Control' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Exception $e) {
            Log::warning('StreamProxy: segment xatosi', ['stream' => $stream, 'error' => $e->getMessage()]);

            return response('Proxy error', 502);
        }
    }

    /**
     * HTTP so'rov yuboradi va redirect'larni QO'LDA kuzatadi.
     *
     * Guzzle'ning avtomatik redirect'i o'chirilgan: har bir Location manzili
     * ergashishdan oldin qaytadan isInternalUrl() dan o'tkaziladi. Aks holda
     * tashqi host "302 Location: http://169.254.169.254/..." qaytarib
     * cloud metadata'ga yo'naltirishi mumkin edi.
     *
     * @param  array<string, string>  $headers
     * @return array{response: ClientResponse, final_url: string}|null null — bloklandi
     */
    protected function fetchSafely(string $url, int $timeout, array $headers): ?array
    {
        $currentUrl = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            // Har bir qadamda qayta tekshiruv — eng muhim himoya
            if ($this->isInternalUrl($currentUrl)) {
                Log::warning('StreamProxy: ichki/ruxsatsiz URL rad etildi', [
                    'url' => $currentUrl,
                    'hop' => $hop,
                ]);

                return null;
            }

            $response = Http::timeout($timeout)
                ->withOptions([
                    'allow_redirects' => false,
                    'stream' => true,
                ])
                ->withHeaders($headers)
                ->get($currentUrl);

            if (! $response->redirect()) {
                return ['response' => $response, 'final_url' => $currentUrl];
            }

            $location = $response->header('Location');
            $next = $location !== '' && $location !== null
                ? $this->resolveUrl($currentUrl, $location)
                : null;

            if ($next === null) {
                Log::warning('StreamProxy: yaroqsiz redirect Location', [
                    'from' => $currentUrl,
                    'location' => $location,
                ]);

                return null;
            }

            $currentUrl = $next;
        }

        Log::warning('StreamProxy: redirect limiti oshib ketdi', [
            'url' => $url,
            'max' => self::MAX_REDIRECTS,
        ]);

        return null;
    }

    /**
     * Nisbiy Location sarlavhasini oldingi URL asosida absolyutga aylantiradi.
     * Faqat http/https sxemalariga ruxsat.
     */
    protected function resolveUrl(string $base, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        // To'liq absolyut URL
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        // Protokolga nisbatan: //host/path
        if (str_starts_with($location, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';

            return $scheme.'://'.ltrim($location, '/');
        }

        // Boshqa sxemalar (file:, gopher:, dict: ...) — rad etiladi
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $location) === 1) {
            return null;
        }

        $parts = parse_url($base);
        if (empty($parts['host'])) {
            return null;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $authority = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        // Ildizga nisbatan: /path/x.m3u8
        if (str_starts_with($location, '/')) {
            return $scheme.'://'.$authority.$location;
        }

        // Katalogga nisbatan: x.m3u8
        $dir = rtrim(str_replace('\\', '/', dirname($parts['path'] ?? '/')), '/');

        return $scheme.'://'.$authority.$dir.'/'.$location;
    }

    /**
     * Javob Content-Type'ini oq ro'yxat bilan tekshiradi.
     * Normallashtirilgan turni qaytaradi, mos kelmasa null.
     */
    protected function allowedContentType(ClientResponse $response): ?string
    {
        $raw = (string) $response->header('Content-Type');
        $type = strtolower(trim(explode(';', $raw)[0]));

        // Sarlavha umuman yo'q — ikkilamchi (binary) deb qaraymiz
        if ($type === '') {
            return 'application/octet-stream';
        }

        return in_array($type, self::ALLOWED_CONTENT_TYPES, true) ? $type : null;
    }

    /**
     * Javob tanasini hajm cheklovi bilan o'qiydi.
     * Cheklovdan oshsa null qaytaradi (butun javobni xotiraga yuklamaydi).
     */
    protected function readLimitedBody(ClientResponse $response, int $streamId): ?string
    {
        $declared = $response->header('Content-Length');
        if (is_numeric($declared) && (int) $declared > self::MAX_BODY_BYTES) {
            Log::warning('StreamProxy: Content-Length cheklovdan oshdi', [
                'stream' => $streamId,
                'content_length' => (int) $declared,
                'max' => self::MAX_BODY_BYTES,
            ]);

            return null;
        }

        $psrBody = $response->toPsrResponse()->getBody();
        $body = '';

        try {
            while (! $psrBody->eof()) {
                $chunk = $psrBody->read(8192);
                if ($chunk === '') {
                    break;
                }

                $body .= $chunk;

                if (strlen($body) > self::MAX_BODY_BYTES) {
                    Log::warning('StreamProxy: javob hajmi cheklovdan oshdi', [
                        'stream' => $streamId,
                        'max' => self::MAX_BODY_BYTES,
                    ]);

                    return null;
                }
            }
        } finally {
            $psrBody->close();
        }

        return $body;
    }

    /**
     * Manifestdagi havolalarni proksi orqali o'tadigan qilib qayta yozadi.
     *
     * $manifestUrl — redirect'lardan KEYINGI to'liq manzil. Faqat katalog
     * emas: nisbiy yo'l portni ham, ildizdan boshlangan "/x.ts" ni ham
     * to'g'ri yechishi uchun resolveUrl() ga to'liq asos kerak.
     */
    protected function rewriteManifest(string $body, string $manifestUrl, int $streamId): string
    {
        $rewritten = [];

        foreach (explode("\n", $body) as $line) {
            $line = trim($line);

            if (str_starts_with($line, '#')) {
                // Teg ichidagi URI: #EXT-X-KEY, #EXT-X-MAP, #EXT-X-MEDIA
                $line = preg_replace_callback(
                    '/URI="([^"]+)"/',
                    fn (array $m) => 'URI="'.$this->proxyUrl($m[1], $manifestUrl, $streamId).'"',
                    $line
                );
            } elseif ($line !== '') {
                $line = $this->proxyUrl($line, $manifestUrl, $streamId);
            }

            $rewritten[] = $line;
        }

        return implode("\n", $rewritten);
    }

    protected function proxyUrl(string $uri, string $manifestUrl, int $streamId): string
    {
        $url = $this->resolveUrl($manifestUrl, $uri);

        // data: yoki skd: kabi sxemalar — tarmoq manzili emas, pleyer o'zi o'qiydi
        if ($url === null) {
            return $uri;
        }

        $proxied = route('stream.proxy.segment', ['stream' => $streamId]).'?url='.urlencode($url);

        // Faqat manifestning O'Z hosti imzolanadi. Manifest ichidagi begona
        // host oldingidek "Domain mismatch" oladi.
        if (parse_url($url, PHP_URL_HOST) === parse_url($manifestUrl, PHP_URL_HOST)) {
            $proxied .= '&sig='.$this->segmentSignature($streamId, $url);
        }

        return $proxied;
    }

    protected function segmentSignature(int $streamId, string $url): string
    {
        return hash_hmac('sha256', "stream-segment|{$streamId}|{$url}", (string) config('app.key'));
    }

    protected function extractReferer(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
    }

    protected function extractOrigin(string $url): string
    {
        return $this->extractReferer($url);
    }

    /**
     * Validate that a URL does not point to a private/internal network (SSRF protection).
     */
    protected function isInternalUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if ($parsed === false) {
            return true;
        }

        $host = $parsed['host'] ?? '';
        $scheme = strtolower($parsed['scheme'] ?? '');

        if ($host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            return true;
        }

        $host = strtolower(trim($host, '[]'));

        // Block obvious internal hostnames
        $blockedHosts = ['localhost', '0.0.0.0', '::1', 'metadata.google.internal'];
        if (in_array($host, $blockedHosts, true)) {
            return true;
        }

        // Ichki domen suffikslari
        foreach (['.localhost', '.local', '.internal', '.lan', '.home.arpa'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        // Literal IP — DNS yozuvi bo'lmaydi, oldingidek rad etiladi
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        // BARCHA A va AAAA yozuvlarini olib, har birini alohida tekshiramiz.
        // gethostbyname() faqat bitta IPv4 ni ko'rar edi — AAAA orqali chetlab
        // o'tish mumkin bo'lgan teshik shu bilan yopiladi.
        $ips = $this->resolveHostIps($host);

        // Hech qanday yozuv topilmadi — shubhali, rad etamiz
        if ($ips === []) {
            return true;
        }

        foreach ($ips as $ip) {
            if ($this->isBlockedIp($ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Host uchun xom DNS yozuvlarini oladi — YAGONA real tarmoqqa chiquvchi nuqta.
     *
     * Testlar AYNAN shu metodni ustidan yozishi kerak, resolveHostIps() ni EMAS.
     * Sabab: agar test resolveHostIps() ni butunlay almashtirsa, yozuvlardan IP
     * ajratish mantig'i (jumladan AAAA/ipv6 maydoni) umuman sinalmay qoladi va
     * DNS_AAAA qidiruvini olib tashlash hech bir testni yiqitmaydi — ya'ni IPv6
     * orqali SSRF chetlab o'tilishi sezilmay ketadi.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function queryDnsRecords(string $host): array
    {
        return array_merge(
            @dns_get_record($host, DNS_A) ?: [],
            @dns_get_record($host, DNS_AAAA) ?: []
        );
    }

    /**
     * Host uchun BARCHA A va AAAA yozuvlaridan IP manzillarni ajratadi.
     *
     * Toza mantiq — tarmoqqa chiqmaydi, barcha testlar buni haqiqatan bajaradi.
     *
     * @return array<int, string>
     */
    protected function resolveHostIps(string $host): array
    {
        $ips = [];
        foreach ($this->queryDnsRecords($host) as $record) {
            if (! empty($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return $ips;
    }

    /**
     * IP manzil ichki/zahiralangan diapazonda yoki yo'qligini tekshiradi.
     * IPv6-mapped IPv4 (::ffff:127.0.0.1) va 0.0.0.0 ham bloklanadi.
     */
    protected function isBlockedIp(string $ip): bool
    {
        $ip = strtolower(trim($ip, '[]'));

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        // "Barcha interfeyslar" manzillari
        if (in_array($ip, ['0.0.0.0', '::', '::1'], true)) {
            return true;
        }

        // IPv6-mapped IPv4, nuqtali shakl: ::ffff:127.0.0.1
        if (preg_match('/^(?:0*:)*:?ffff:(\d{1,3}(?:\.\d{1,3}){3})$/', $ip, $m) === 1) {
            return $this->isBlockedIp($m[1]);
        }

        // IPv6-mapped IPv4, hex shakl: ::ffff:7f00:1
        if (preg_match('/^(?:0*:)*:?ffff:([0-9a-f]{1,4}):([0-9a-f]{1,4})$/', $ip, $m) === 1) {
            $hi = (int) hexdec($m[1]);
            $lo = (int) hexdec($m[2]);
            $mapped = sprintf('%d.%d.%d.%d', $hi >> 8, $hi & 0xFF, $lo >> 8, $lo & 0xFF);

            return $this->isBlockedIp($mapped);
        }

        // Private va reserved diapazonlar
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
