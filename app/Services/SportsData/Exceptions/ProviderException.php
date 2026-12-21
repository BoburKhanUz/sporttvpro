<?php

namespace App\Services\SportsData\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Tashqi sport ma'lumot manbasi (provider) bilan ishlashda yuzaga kelgan xato.
 *
 * NEGA KERAK — avvalgi pipeline'da har bir xato "catch { return []; }" bilan
 * yutib yuborilardi va natijada TheSportsDB ning oddiy matnli javobi
 * ("The old '3' Free Sports API key is permanently disabled") hech qayerda
 * ko'rinmay, butun match importi jimgina nolga tushgan edi.
 *
 * Shuning uchun bu klass XATONI YASHIRMAYDI — aksincha, uni kontekst
 * (url, host, status, javob parchasi) bilan birga yuqoriga otadi.
 */
class ProviderException extends RuntimeException
{
    /**
     * Log'ga tushadigan qo'shimcha kontekst: url, host, status va h.k.
     *
     * @var array<string, mixed>
     */
    protected array $context = [];

    /**
     * Xatoni qayta urinib ko'rish mantiqan to'g'rimi?
     * (5xx va tarmoq uzilishi — ha; 404 yoki JSON emas — yo'q)
     */
    protected bool $retryable = false;

    /**
     * Retry-After sarlavhasidan olingan kutish vaqti (sekund), bor bo'lsa.
     */
    protected ?int $retryAfter = null;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message,
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);

        $this->context = $context;
    }

    /* ─────────────────────────────────────────────────────
     * Nomlangan konstruktorlar — xato turini aniq ifodalash uchun
     * ───────────────────────────────────────────────────── */

    /**
     * Javob JSON emas — HTML yoki oddiy matn keldi.
     *
     * Aynan shu holat TheSportsDB bilan sodir bo'lgan: API 200 OK qaytaradi,
     * lekin tanasi JSON emas, balki inson o'qiydigan xato matni. Shuning uchun
     * bu HECH QACHON retry qilinmaydi — qayta so'rasak ham javob o'zgarmaydi.
     */
    public static function notJson(string $url, string $body, ?int $status = null): static
    {
        $snippet = static::snippet($body);

        return new static(
            "Manba JSON emas, boshqa formatdagi javob qaytardi: {$url} — \"{$snippet}\"",
            [
                'url' => $url,
                'host' => static::hostOf($url),
                'status' => $status,
                'snippet' => $snippet,
                'reason' => 'not_json',
            ],
        );
    }

    /**
     * HTTP xato status kodi (4xx/5xx).
     */
    public static function httpError(string $url, int $status, string $body = ''): static
    {
        $snippet = static::snippet($body);

        $exception = new static(
            "Manba HTTP {$status} qaytardi: {$url}".($snippet !== '' ? " — \"{$snippet}\"" : ''),
            [
                'url' => $url,
                'host' => static::hostOf($url),
                'status' => $status,
                'snippet' => $snippet,
                'reason' => 'http_error',
            ],
            $status,
        );

        // Faqat server tomonidagi xatolarni qayta urinish mantiqan to'g'ri
        $exception->retryable = $status >= 500;

        return $exception;
    }

    /**
     * Tarmoq xatosi: DNS, timeout, ulanish uzilishi.
     * Bu vaqtinchalik bo'lishi mumkin — retry qilinadi.
     */
    public static function network(string $url, Throwable $previous): static
    {
        $exception = new static(
            "Manbaga ulanib bo'lmadi: {$url} — {$previous->getMessage()}",
            [
                'url' => $url,
                'host' => static::hostOf($url),
                'reason' => 'network',
            ],
            0,
            $previous,
        );

        $exception->retryable = true;

        return $exception;
    }

    /**
     * Javob tanasi butunlay bo'sh.
     */
    public static function emptyBody(string $url, ?int $status = null): static
    {
        $exception = new static(
            "Manba bo'sh javob qaytardi: {$url}",
            [
                'url' => $url,
                'host' => static::hostOf($url),
                'status' => $status,
                'reason' => 'empty_body',
            ],
        );

        $exception->retryable = true;

        return $exception;
    }

    /**
     * HTML tahlilida kutilgan jadval topilmadi (manba tuzilmasi o'zgargan).
     *
     * @param  array<string, mixed>  $extra
     */
    public static function tableNotFound(string $selector, array $extra = []): static
    {
        return new static(
            "HTML ichidan jadval topilmadi: \"{$selector}\" — manba tuzilmasi o'zgargan bo'lishi mumkin",
            array_merge([
                'selector' => $selector,
                'reason' => 'table_not_found',
            ], $extra),
        );
    }

    /* ─────────────────────────────────────────────────────
     * Kontekst va retry holati
     * ───────────────────────────────────────────────────── */

    /**
     * Log::error/warning uchun tayyor kontekst massivi.
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }

    /**
     * Kontekstni to'ldirish (masalan, urinish raqamini qo'shish).
     *
     * @param  array<string, mixed>  $context
     */
    public function withContext(array $context): static
    {
        $this->context = array_merge($this->context, $context);

        return $this;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    public function markRetryable(bool $retryable = true): static
    {
        $this->retryable = $retryable;

        return $this;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function setRetryAfter(?int $seconds): static
    {
        $this->retryAfter = $seconds !== null ? max(0, $seconds) : null;

        return $this;
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * Javob tanasidan log uchun qisqa, bir qatorli parcha ajratib olish.
     * Butun HTML sahifani log'ga yozib yubormaslik uchun.
     */
    protected static function snippet(string $body, int $limit = 200): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $body));

        if ($clean === '') {
            return '';
        }

        if (mb_strlen($clean) <= $limit) {
            return $clean;
        }

        return mb_substr($clean, 0, $limit).'…';
    }

    /**
     * URL dan host ajratib olish — log'da manbani guruhlash uchun.
     */
    protected static function hostOf(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_HOST) ?: 'unknown');
    }
}
