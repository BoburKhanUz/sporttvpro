<?php

namespace App\Http\Controllers;

use App\Models\Stream;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class StreamProxyController extends Controller
{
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
            $response = Http::timeout(10)
                ->withOptions(['allow_redirects' => ['track_redirects' => true]])
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    'Referer' => $this->extractReferer($streamModel->url),
                    'Origin' => $this->extractOrigin($streamModel->url),
                ])
                ->get($streamModel->url);

            if (! $response->successful()) {
                return response('Stream unavailable', $response->status());
            }

            $body = $response->body();

            // Use the final URL after redirects for correct relative path resolution
            $finalUrl = $this->getFinalUrl($response, $streamModel->url);
            $baseUrl = $this->getBaseUrl($finalUrl);

            // Rewrite relative segment/variant URLs to absolute
            $body = $this->rewriteManifest($body, $baseUrl, $stream);

            return response($body, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'no-cache, no-store',
            ]);
        } catch (\Exception $e) {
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
        if (! $streamHost || ! $segmentHost || $segmentHost !== $streamHost) {
            return response('Domain mismatch', 403);
        }

        try {
            $response = Http::timeout(15)
                ->withOptions(['allow_redirects' => ['track_redirects' => true]])
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    'Referer' => $this->extractReferer($segmentUrl),
                ])
                ->get($segmentUrl);

            if (! $response->successful()) {
                return response('Segment unavailable', $response->status());
            }

            $contentType = $response->header('Content-Type', 'video/MP2T');

            // If it's a sub-playlist, rewrite URLs too
            $body = $response->body();
            if (str_contains($body, '#EXTM3U')) {
                $finalUrl = $this->getFinalUrl($response, $segmentUrl);
                $baseUrl = $this->getBaseUrl($finalUrl);
                $body = $this->rewriteManifest($body, $baseUrl, $stream);
                $contentType = 'application/vnd.apple.mpegurl';
            }

            return response($body, 200, [
                'Content-Type' => $contentType,
                'Cache-Control' => 'no-cache',
            ]);
        } catch (\Exception $e) {
            return response('Proxy error', 502);
        }
    }

    /**
     * Rewrite relative URLs in m3u8 manifest to pass through proxy.
     */
    protected function rewriteManifest(string $body, string $baseUrl, int $streamId): string
    {
        $lines = explode("\n", $body);
        $rewritten = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip empty lines and comments (but keep them)
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                // Handle URI= inside tags like #EXT-X-KEY
                if (preg_match('/URI="([^"]+)"/', $trimmed, $matches)) {
                    $uri = $matches[1];
                    if (! str_starts_with($uri, 'http')) {
                        $uri = rtrim($baseUrl, '/') . '/' . ltrim($uri, '/');
                    }
                    $proxyUrl = route('stream.proxy.segment', ['stream' => $streamId]) . '?url=' . urlencode($uri);
                    $trimmed = str_replace($matches[1], $proxyUrl, $trimmed);
                }
                $rewritten[] = $trimmed;
                continue;
            }

            // Convert relative URLs to absolute, then to proxy URLs
            $url = $trimmed;
            if (! str_starts_with($url, 'http')) {
                $url = rtrim($baseUrl, '/') . '/' . ltrim($url, '/');
            }

            $proxyUrl = route('stream.proxy.segment', ['stream' => $streamId]) . '?url=' . urlencode($url);
            $rewritten[] = $proxyUrl;
        }

        return implode("\n", $rewritten);
    }

    protected function getBaseUrl(string $url): string
    {
        $parts = parse_url($url);
        $path = dirname($parts['path'] ?? '/');

        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $path;
    }

    /**
     * Get the final URL after following redirects.
     */
    protected function getFinalUrl($response, string $originalUrl): string
    {
        // Guzzle tracks redirects via X-Guzzle-Redirect-History header
        $redirectHistory = $response->header('X-Guzzle-Redirect-History');
        if ($redirectHistory) {
            $urls = explode(', ', $redirectHistory);
            return end($urls);
        }

        return $originalUrl;
    }

    protected function extractReferer(string $url): string
    {
        $parts = parse_url($url);
        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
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
        $host = $parsed['host'] ?? '';

        if (empty($host)) {
            return true;
        }

        // Block obvious internal hostnames
        $blockedHosts = ['localhost', '0.0.0.0', '[::1]'];
        if (in_array(strtolower($host), $blockedHosts, true)) {
            return true;
        }

        // Resolve hostname to IP and check for private ranges
        $ip = gethostbyname($host);
        if ($ip === $host) {
            // Could not resolve — treat as suspicious
            return true;
        }

        // Block private and reserved IP ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        return false;
    }
}
