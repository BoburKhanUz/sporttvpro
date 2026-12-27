<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ogohlantirish yuboruvchi — Telegram + log.
 *
 * ──────────────────────── NEGA KERAK ────────────────────────
 * Bu loyihada TheSportsDB API kaliti o'chirilgan, `matches:fetch` esa
 * oylab "0 ta match yangilandi" deb log yozib turgan va HECH KIM bilmagan.
 * 11 ta cron vazifasining birortasida ham `onFailure()` yo'q edi. Bu klass
 * shu bo'shliqni yopadi.
 *
 * ──────────────────────── IKKI QAT'IY QOIDA ────────────────────────
 *
 * 1. HECH QACHON EXCEPTION TASHLAMAYDI.
 *    Ogohlantirish yuborish — yordamchi ish. Telegram ishlamasa yoki token
 *    noto'g'ri bo'lsa, bu `matches:fetch` ni yiqitmasligi kerak. Barcha
 *    nosozliklar yutiladi, lekin LOG'GA YOZILADI (jim yutish emas).
 *    Bu klass — yagona joy bo'lib, u yerda "catch va davom et" TO'G'RI,
 *    chunki aks holda monitoring tizimining o'zi ishlab chiqarishni buzadi.
 *
 * 2. LOG HAR DOIM YOZILADI, TELEGRAM BO'G'ILADI.
 *    Oqim bir kecha oflayn tursa `stream:health-check` har daqiqada ishlaydi —
 *    400+ Telegram xabari. Shuning uchun Telegram kalit bo'yicha
 *    throttle qilinadi, log esa to'liq qoladi.
 */
class AlertService
{
    public const LEVEL_INFO = 'info';

    public const LEVEL_WARNING = 'warning';

    public const LEVEL_CRITICAL = 'critical';

    private const EMOJI = [
        self::LEVEL_INFO => 'ℹ️',
        self::LEVEL_WARNING => '⚠️',
        self::LEVEL_CRITICAL => '🔴',
    ];

    /**
     * Ogohlantirish yuboradi.
     *
     * @param  string  $key  Throttle kaliti — bir xil muammo uchun BIR XIL bo'lsin
     *                       (masalan "stream.offline.42"), aks holda bo'g'ish ishlamaydi.
     * @param  array<string, mixed>  $context  Log uchun qo'shimcha ma'lumot
     * @return bool Telegram'ga haqiqatan yuborildimi (log har doim yoziladi)
     */
    public function send(
        string $key,
        string $title,
        string $body = '',
        string $level = self::LEVEL_WARNING,
        array $context = [],
    ): bool {
        // 1) Log — HAR DOIM, bo'g'ilmasdan
        $logMessage = "ALERT [{$key}] {$title}".($body !== '' ? " — {$body}" : '');

        match ($level) {
            self::LEVEL_CRITICAL => Log::error($logMessage, $context),
            self::LEVEL_INFO => Log::info($logMessage, $context),
            default => Log::warning($logMessage, $context),
        };

        // 2) Telegram — bo'g'ish bilan
        if ($this->throttled($key)) {
            return false;
        }

        $sent = $this->toTelegram($title, $body, $level);

        if ($sent) {
            $this->markSent($key);
        }

        return $sent;
    }

    /** Scheduler `onFailure()` hooki uchun. */
    public function commandFailed(string $command, array $context = []): void
    {
        $this->send(
            key: 'cron.failed.'.Str::slug($command),
            title: "Cron vazifasi xato bilan tugadi: {$command}",
            body: 'storage/logs ni tekshiring.',
            level: self::LEVEL_CRITICAL,
            context: array_merge(['command' => $command], $context),
        );
    }

    /** Oqim oflayn bo'lganda (fail_count chegaraga yetganda). */
    public function streamOffline(int $streamId, string $label, string $reason = ''): void
    {
        if (! config('monitoring.streams.alert_on_offline', true)) {
            return;
        }

        $this->send(
            key: "stream.offline.{$streamId}",
            title: "📴 Oqim oflayn: {$label}",
            body: $reason,
            level: self::LEVEL_WARNING,
            context: ['stream_id' => $streamId, 'reason' => $reason],
        );
    }

    /** Oqim qayta tiklanganda — oflayn kaliti ham tozalanadi. */
    public function streamRecovered(int $streamId, string $label): void
    {
        // Oflayn throttle'ini olib tashlaymiz, aks holda keyingi uzilish
        // 30 daqiqa davomida jim o'tib ketardi
        Cache::forget($this->cacheKey("stream.offline.{$streamId}"));

        if (! config('monitoring.streams.alert_on_recovery', true)) {
            return;
        }

        $this->send(
            key: "stream.recovered.{$streamId}",
            title: "✅ Oqim tiklandi: {$label}",
            level: self::LEVEL_INFO,
            context: ['stream_id' => $streamId],
        );
    }

    /**
     * Tashqi manba formati o'zgarganda (parser yiqildi).
     *
     * ESPN hujjatlashtirilmagan endpoint — istalgan kuni o'zgarishi mumkin.
     * Bu eng ehtimolli uzun muddatli nosozlik manbai.
     */
    public function providerBroken(string $provider, string $message, array $context = []): void
    {
        $this->send(
            key: "provider.broken.{$provider}",
            title: "🔌 Ma'lumot manbai yiqildi: {$provider}",
            body: Str::limit($message, 300),
            level: self::LEVEL_CRITICAL,
            context: array_merge(['provider' => $provider], $context),
        );
    }

    /* ─────────────────────────── ichki ─────────────────────────── */

    private function throttled(string $key): bool
    {
        if (! config('monitoring.throttle.enabled', true)) {
            return false;
        }

        return Cache::has($this->cacheKey($key));
    }

    private function markSent(string $key): void
    {
        if (! config('monitoring.throttle.enabled', true)) {
            return;
        }

        $minutes = max(1, (int) config('monitoring.throttle.minutes', 30));

        Cache::put($this->cacheKey($key), true, now()->addMinutes($minutes));
    }

    private function cacheKey(string $key): string
    {
        return config('monitoring.throttle.cache_prefix', 'alert:sent:').$key;
    }

    /**
     * Telegram Bot API ga yuboradi.
     *
     * Hech qanday paket kerak emas — oddiy HTTP POST. Nosozlikda `false`
     * qaytaradi va LOG yozadi, exception TASHLAMAYDI (yuqoridagi 1-qoida).
     */
    private function toTelegram(string $title, string $body, string $level): bool
    {
        if (! config('monitoring.telegram.enabled', false)) {
            return false;
        }

        $token = (string) config('monitoring.telegram.token');
        $chatId = (string) config('monitoring.telegram.chat_id');

        if ($token === '' || $chatId === '') {
            Log::warning('AlertService: Telegram yoqilgan, lekin token yoki chat_id bo\'sh — xabar yuborilmadi');

            return false;
        }

        $emoji = self::EMOJI[$level] ?? self::EMOJI[self::LEVEL_WARNING];
        $app = config('app.name', 'SPORTTV.PRO');
        $env = config('app.env');

        $text = "{$emoji} <b>".e($title)."</b>\n";

        if ($body !== '') {
            $text .= e($body)."\n";
        }

        $text .= "\n<i>".e($app).' · '.e($env).'</i>';

        try {
            $response = Http::timeout((int) config('monitoring.telegram.timeout', 5))
                ->asJson()
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $text,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning('AlertService: Telegram xabarni qabul qilmadi', [
                'status' => $response->status(),
                'body' => Str::limit($response->body(), 200),
            ]);

            return false;
        } catch (Throwable $e) {
            // Monitoringning o'zi ishlab chiqarishni YIQITMASLIGI kerak
            Log::warning('AlertService: Telegram so\'rovi bajarilmadi', [
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return false;
        }
    }
}
