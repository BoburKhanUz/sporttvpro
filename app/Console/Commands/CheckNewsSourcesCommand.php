<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CheckNewsSourcesCommand extends Command
{
    protected $signature = 'news:check-sources
                            {--fix : Ishlamaydigan manbalar uchun auto-discover urinib ko\'radi}';

    protected $description = 'Barcha RSS manba URL larini tekshiradi va statusini ko\'rsatadi';

    public function handle(): int
    {
        $sources   = config('news_sources.sources');
        $userAgent = config('news_sources.user_agent');
        $headers   = ['User-Agent' => $userAgent];

        $ok      = 0;
        $failed  = 0;
        $skipped = 0;

        $this->line(str_pad('Status', 7) . str_pad('Code', 6) . str_pad('Discovered RSS', 50) . 'Name');
        $this->line(str_repeat('─', 110));

        foreach ($sources as $source) {
            if (! ($source['enabled'] ?? true)) {
                $skipped++;
                $this->line('<fg=gray>' . str_pad('SKIP', 7) . str_pad('—', 6) . str_pad('', 50) . $source['name'] . '</fg=gray>');
                continue;
            }

            try {
                $response = Http::withHeaders($headers)->timeout(10)->get($source['rss']);
                $code     = $response->status();

                if ($response->ok()) {
                    // XML parse qilinganligini tekshirish
                    $xml = @simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
                    $hasItems = $xml && (isset($xml->channel->item) || isset($xml->entry));

                    if ($hasItems) {
                        $ok++;
                        $this->line('<fg=green>' . str_pad('✓ OK', 7) . str_pad($code, 6) . str_pad('', 50) . $source['name'] . '</fg=green>');
                    } else {
                        $failed++;
                        $this->line('<fg=yellow>' . str_pad('? XML', 7) . str_pad($code, 6) . str_pad($source['rss'], 50) . $source['name'] . '</fg=yellow>');

                        if ($this->option('fix')) {
                            $this->tryDiscover($source['rss'], $headers);
                        }
                    }
                } else {
                    $failed++;
                    $this->line('<fg=red>' . str_pad('✗ FAIL', 7) . str_pad($code, 6) . str_pad($source['rss'], 50) . $source['name'] . '</fg=red>');

                    if ($this->option('fix')) {
                        $this->tryDiscover($source['rss'], $headers);
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->line('<fg=red>' . str_pad('✗ ERR', 7) . str_pad('—', 6) . str_pad($source['rss'], 50) . $source['name'] . '</fg=red>');
            }
        }

        $this->line('');
        $this->line("✓ {$ok} ishlaydi  |  ✗ {$failed} ishlamaydi  |  — {$skipped} o'chirilgan");

        return self::SUCCESS;
    }

    private function tryDiscover(string $failedUrl, array $headers): void
    {
        $base = preg_replace('#(https?://[^/]+).*#', '$1', $failedUrl);

        try {
            $resp = Http::withHeaders($headers)->timeout(10)->get($base);
            if (! $resp->ok()) {
                return;
            }

            preg_match_all('/<link[^>]+type=["\']application\/(rss|atom)\+xml["\'][^>]*>/i', $resp->body(), $m);

            foreach ($m[0] as $tag) {
                if (preg_match('/href=["\']([^"\']+)["\']/', $tag, $href)) {
                    $url = $href[1];
                    if (str_starts_with($url, '/')) {
                        $parsed = parse_url($base);
                        $url    = $parsed['scheme'] . '://' . $parsed['host'] . $url;
                    }
                    $this->line("         <fg=cyan>→ Topildi: {$url}</fg=cyan>");
                    return;
                }
            }

            $this->line('         <fg=gray>→ RSS topilmadi</fg=gray>');
        } catch (\Throwable) {
            $this->line('         <fg=gray>→ Saytga ham ulanib bo\'lmadi</fg=gray>');
        }
    }
}
