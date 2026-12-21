<?php

namespace App\Services\SportsData\Exceptions;

/**
 * So'rovlar chegarasiga yetildi — ya hostning o'zi 429 qaytardi,
 * ya bizning ichki RateLimiter tokenlari tugadi.
 *
 * ProviderException dan meros oladi, shuning uchun manba xatolarini
 * umumiy tutmoqchi bo'lgan chaqiruvchi kod uni ham ushlaydi; lekin
 * "biroz kutib qayta urin" holatini alohida ajratish kerak bo'lsa —
 * aynan shu klassni tutish mumkin.
 */
class RateLimitedException extends ProviderException
{
    /**
     * Ichki (bizning) rate limiter tokenlari tugadi.
     * Bu — tashqi manbani asramaslik uchun O'ZIMIZ qo'ygan to'siq.
     */
    public static function forHost(string $host, int $availableIn, string $url = ''): static
    {
        $exception = new static(
            "Ichki so'rov chegarasi: {$host} uchun limit tugadi, {$availableIn} sekunddan keyin qayta urinib ko'ring",
            [
                'host' => $host,
                'url' => $url,
                'available_in' => $availableIn,
                'reason' => 'local_rate_limit',
            ],
            429,
        );

        // Kutib qayta urinish mantiqan to'g'ri — limit vaqt o'tishi bilan tiklanadi
        return $exception
            ->markRetryable()
            ->setRetryAfter($availableIn);
    }

    /**
     * Tashqi manba 429 Too Many Requests qaytardi.
     * $retryAfter — Retry-After sarlavhasidan olingan qiymat (bor bo'lsa).
     */
    public static function fromResponse(string $url, ?int $retryAfter = null): static
    {
        $wait = $retryAfter !== null
            ? "Retry-After: {$retryAfter}s"
            : 'Retry-After sarlavhasi berilmagan';

        $exception = new static(
            "Manba 429 Too Many Requests qaytardi: {$url} ({$wait})",
            [
                'url' => $url,
                'host' => (string) (parse_url($url, PHP_URL_HOST) ?: 'unknown'),
                'status' => 429,
                'retry_after' => $retryAfter,
                'reason' => 'remote_rate_limit',
            ],
            429,
        );

        return $exception
            ->markRetryable()
            ->setRetryAfter($retryAfter);
    }
}
