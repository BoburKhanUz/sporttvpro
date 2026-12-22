<?php

namespace App\Console\Commands;

use App\Models\Stream;
use App\Services\Monitoring\AlertService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckStreamHealth extends Command
{
    protected $signature = 'stream:health-check
                            {--channel= : Check streams for a specific channel ID}
                            {--timeout=8 : HTTP timeout in seconds}';

    protected $description = 'Check health status of all active HLS streams';

    /**
     * Maximum consecutive failures before marking stream offline.
     */
    protected int $maxFailures = 3;

    private AlertService $alerts;

    public function handle(AlertService $alerts): int
    {
        $this->alerts = $alerts;

        $timeout = (int) $this->option('timeout');
        $query = Stream::active()->with('channel:id,name');

        if ($channelId = $this->option('channel')) {
            $query->where('channel_id', $channelId);
        }

        $streams = $query->get();

        if ($streams->isEmpty()) {
            $this->info('No active streams to check.');

            return self::SUCCESS;
        }

        $this->info("Checking {$streams->count()} active streams...");
        $bar = $this->output->createProgressBar($streams->count());

        $online = 0;
        $offline = 0;

        foreach ($streams as $stream) {
            $result = $this->checkStream($stream, $timeout);

            $stream->last_checked_at = now();
            $stream->latency_ms = $result['latency'];
            $stream->response_code = $result['status_code'];

            // Avvalgi holatni eslab qolamiz — ogohlantirish faqat HOLAT
            // O'ZGARGANDA yuborilishi uchun (har daqiqada emas)
            $wasOffline = (int) $stream->getOriginal('health_status') === 0;

            if ($result['healthy']) {
                $stream->health_status = 1;
                $stream->fail_count = 0;
                $online++;

                if ($wasOffline) {
                    $this->alerts->streamRecovered(
                        $stream->id,
                        $this->streamLabel($stream),
                    );
                }
            } else {
                $stream->fail_count = $stream->fail_count + 1;

                // Only mark offline after consecutive failures
                if ($stream->fail_count >= $this->maxFailures) {
                    $stream->health_status = 0;

                    // Ogohlantirish AYNAN chegaraga yetganda — bir marta.
                    // AlertService kalit bo'yicha bo'g'adi, shuning uchun
                    // oqim soatlab oflayn tursa ham spam bo'lmaydi.
                    if (! $wasOffline) {
                        $this->alerts->streamOffline(
                            $stream->id,
                            $this->streamLabel($stream),
                            $result['error'] ?: "HTTP {$result['status_code']}",
                        );
                    }
                }

                $offline++;

                Log::warning("Stream unhealthy: [{$stream->channel?->name}] {$stream->label}", [
                    'stream_id' => $stream->id,
                    'url' => $stream->url,
                    'status_code' => $result['status_code'],
                    'error' => $result['error'],
                    'fail_count' => $stream->fail_count,
                ]);
            }

            $stream->save();
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Results: {$online} online, {$offline} failed");

        if ($offline > 0) {
            $this->warn("Failed streams are logged. Streams go offline after {$this->maxFailures} consecutive failures.");
        }

        return self::SUCCESS;
    }

    /** Ogohlantirishda ko'rinadigan nom: "[Kanal] Oqim nomi". */
    private function streamLabel(Stream $stream): string
    {
        $channel = $stream->relationLoaded('channel') ? $stream->channel?->name : null;

        return $channel ? "[{$channel}] {$stream->label}" : (string) $stream->label;
    }

    /**
     * Check a single stream's m3u8 manifest availability.
     */
    protected function checkStream(Stream $stream, int $timeout): array
    {
        $start = microtime(true);

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => 'SportTV-HealthCheck/1.0',
                    'Accept' => '*/*',
                    'Referer' => config('app.url'),
                ])
                ->get($stream->url);

            $latency = (int) round((microtime(true) - $start) * 1000);
            $statusCode = $response->status();

            // Check if response is a valid m3u8 manifest
            $body = $response->body();
            $isValidManifest = $response->successful()
                && (str_contains($body, '#EXTM3U') || str_contains($body, '#EXT-X-'));

            // Also try to validate that at least one segment or variant exists
            $hasContent = str_contains($body, '#EXTINF')
                || str_contains($body, '#EXT-X-STREAM-INF')
                || str_contains($body, '.ts')
                || str_contains($body, '.m3u8');

            return [
                'healthy' => $isValidManifest && $hasContent,
                'latency' => $latency,
                'status_code' => $statusCode,
                'error' => $isValidManifest ? null : 'Invalid manifest response',
            ];
        } catch (ConnectionException $e) {
            return [
                'healthy' => false,
                'latency' => (int) round((microtime(true) - $start) * 1000),
                'status_code' => 0,
                'error' => 'Connection timeout: '.$e->getMessage(),
            ];
        } catch (\Exception $e) {
            return [
                'healthy' => false,
                'latency' => (int) round((microtime(true) - $start) * 1000),
                'status_code' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }
}
