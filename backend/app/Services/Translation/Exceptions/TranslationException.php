<?php

namespace App\Services\Translation\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Tarjima qatlamida yuzaga kelgan xato.
 *
 * NEGA KERAK — SportsData qatlamidagi ProviderException bilan bir xil sabab:
 * xatoni YUTMASLIK. Tarjima bo'g'ini ilgari tashqi n8n'da edi va u o'chganda
 * hech kim bilmagan — news_imports jadvalida 'pending' qatorlar jimgina
 * to'planavergan. Shuning uchun bu klass xatoni yashirmaydi, aksincha uni
 * kontekst (model, tillar, status, javob parchasi) bilan yuqoriga otadi.
 *
 * ENG MUHIM MAYDON — isRetryable():
 *   true  → job `release($retryAfter)` qilsin, qator 'pending' da qolsin;
 *   false → job `fail()` qilsin, qator 'failed' ga o'tsin.
 * Buni chalkashtirish ikki xil zararga olib keladi: doimiy xatoni (400,
 * noto'g'ri sxema) qayta-qayta urinib token yoqish, yoki vaqtinchalik
 * xatoni (429, 503) butunlay yo'qotish.
 */
class TranslationException extends RuntimeException
{
    /**
     * Log uchun qo'shimcha kontekst: model, tillar, status, reason va h.k.
     *
     * @var array<string, mixed>
     */
    protected array $context = [];

    /**
     * Qayta urinish mantiqan to'g'rimi?
     * 429 / 5xx / tarmoq — ha; 400 / 401 / sxema buzilgan — yo'q.
     */
    protected bool $retryable = false;

    /**
     * Qancha kutib qayta urinish kerak (sekund). 429 da API ning Retry-After
     * sarlavhasidan olinadi; bo'lmasa null va job config'dagi backoff'ni oladi.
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
     * Nomlangan konstruktorlar — VAQTINCHALIK xatolar (retry qilinadi)
     * ───────────────────────────────────────────────────── */

    /**
     * 429 Too Many Requests — API so'rov chegarasi.
     *
     * Job buni ushlab `release($e->retryAfter())` qilishi kerak: qayta
     * urinish MANTIQAN TO'G'RI, chunki limit vaqt o'tishi bilan tiklanadi.
     * Bu holatni fail() qilish — bekorga maqola yo'qotish.
     */
    public static function rateLimited(string $model, ?int $retryAfter = null, ?Throwable $previous = null): static
    {
        $wait = $retryAfter !== null
            ? "Retry-After: {$retryAfter}s"
            : 'Retry-After sarlavhasi berilmagan';

        return (new static(
            "Claude API so'rov chegarasiga yetildi ({$model}) — {$wait}",
            [
                'model' => $model,
                'status' => 429,
                'retry_after' => $retryAfter,
                'reason' => 'rate_limited',
            ],
            429,
            $previous,
        ))
            ->markRetryable()
            ->setRetryAfter($retryAfter);
    }

    /**
     * 5xx — API tomonidagi vaqtinchalik nosozlik (500, 503, 529 Overloaded).
     */
    public static function serverError(string $model, int $status, string $detail = '', ?Throwable $previous = null): static
    {
        return (new static(
            "Claude API {$status} qaytardi ({$model})".($detail !== '' ? " — {$detail}" : ''),
            [
                'model' => $model,
                'status' => $status,
                'reason' => 'server_error',
            ],
            $status,
            $previous,
        ))->markRetryable();
    }

    /**
     * Tarmoq xatosi: DNS, timeout, ulanish uzilishi. Javob umuman kelmagan.
     */
    public static function connection(string $model, Throwable $previous): static
    {
        return (new static(
            "Claude API ga ulanib bo'lmadi ({$model}) — {$previous->getMessage()}",
            [
                'model' => $model,
                'reason' => 'connection',
            ],
            0,
            $previous,
        ))->markRetryable();
    }

    /* ─────────────────────────────────────────────────────
     * Nomlangan konstruktorlar — DOIMIY xatolar (retry MA'NOSIZ)
     * ───────────────────────────────────────────────────── */

    /**
     * Javob `max_tokens` chegarasida kesilgan — JSON yarim qolgan.
     *
     * QAYTA URINILMAYDI: ayni o'sha so'rov yana shu yerda kesiladi, kesilgan
     * javobning esa puli to'liq olinadi. Ilgari retryable edi va bitta uzun
     * maqola uchun uch marta behuda to'lanardi.
     */
    public static function truncated(string $model, int $maxTokens, int $outputTokens): static
    {
        return new static(
            "Javob max_tokens chegarasida kesildi ({$model}): {$outputTokens}/{$maxTokens} token. "
            ."config/translation.php dagi 'max_tokens' ni oshiring yoki tillar sonini kamaytiring.",
            [
                'model' => $model,
                'max_tokens' => $maxTokens,
                'output_tokens' => $outputTokens,
                'reason' => 'truncated',
            ],
        );
    }

    /** O'z serverimizdagi model xatosi — matnda "Claude" deyilsa operator noto'g'ri joydan qidirardi. */
    public static function local(string $detail, string $reason, bool $retryable = false, ?Throwable $previous = null): static
    {
        return (new static("Lokal tarjimon: {$detail}", ['reason' => $reason], 0, $previous))->markRetryable($retryable);
    }

    /** Javob sig'masligi oldindan ko'rinib turibdi — so'rov YUBORILMAGAN, pul ketmagan. */
    public static function openRouter(string $model, string $detail, string $reason, bool $retryable = false, ?Throwable $previous = null): static
    {
        return (new static("OpenRouter ({$model}): {$detail}", ['model' => $model, 'reason' => $reason], 0, $previous))->markRetryable($retryable);
    }

    public static function tooLong(int $length, int $limit, int $languages, int $maxTokens): static
    {
        return new static(
            "Maqola juda uzun: {$length} belgi, {$languages} ta tilga ko'pi bilan {$limit} belgi sig'adi "
            ."(max_tokens = {$maxTokens}). Modelga yuborilmadi, pul sarflanmadi.",
            [
                'source_length' => $length,
                'limit' => $limit,
                'languages_count' => $languages,
                'max_tokens' => $maxTokens,
                'reason' => 'too_long',
            ],
        );
    }

    /**
     * 400 Bad Request — so'rovning o'zi noto'g'ri (sxema, parametr, model ID).
     *
     * QAYTA URINISH MA'NOSIZ: bir xil so'rov bir xil javob beradi. Buni
     * retryable qilish — cheksiz tsikl va bekorga rate limit yeyish.
     * Bunday xato kodda tuzatilishi kerak, shuning uchun u 'failed' ga
     * yozilib, error_message orqali ko'rinib tursin.
     */
    public static function badRequest(string $model, string $detail, ?Throwable $previous = null): static
    {
        return new static(
            "Claude API so'rovni rad etdi (400, {$model}) — {$detail}. "
            .'Bu kod/sxema xatosi: qayta urinish yordam bermaydi.',
            [
                'model' => $model,
                'status' => 400,
                'reason' => 'bad_request',
            ],
            400,
            $previous,
        );
    }

    /**
     * 401 / 403 — kalit yo'q, noto'g'ri yoki ruxsati yetmaydi.
     */
    public static function authentication(string $model, int $status = 401, ?Throwable $previous = null): static
    {
        return new static(
            "Claude API autentifikatsiyasi muvaffaqiyatsiz ({$status}, {$model}) — "
            .'ANTHROPIC_API_KEY ni tekshiring.',
            [
                'model' => $model,
                'status' => $status,
                'reason' => 'authentication',
            ],
            $status,
            $previous,
        );
    }

    /**
     * Javob JSON emas yoki JSON buzuq.
     */
    public static function invalidJson(string $model, string $snippet, ?string $jsonError = null): static
    {
        return new static(
            "Claude javobini JSON sifatida o'qib bo'lmadi ({$model})"
            .($jsonError !== null ? " — {$jsonError}" : '')
            .": \"{$snippet}\"",
            [
                'model' => $model,
                'snippet' => $snippet,
                'json_error' => $jsonError,
                'reason' => 'invalid_json',
            ],
        );
    }

    /**
     * JSON to'g'ri, lekin tuzilmasi kutilganidek emas yoki til yetishmayapti.
     *
     * NEGA RETRY EMAS: structured output sxemasi bilan bu deyarli bo'lmaydi;
     * bo'lsa — demak sxemamiz noto'g'ri yoki model so'ralgan tilni bilmaydi.
     * Ikkalasi ham qayta urinish bilan tuzalmaydi.
     *
     * @param  list<string>  $missing
     * @param  array<string, mixed>  $extra
     */
    public static function incompleteResponse(string $model, array $missing, array $extra = []): static
    {
        return new static(
            'Model javobi to\'liq emas ('.$model.'): yetishmayotgan/yaroqsiz tillar — '
            .implode(', ', $missing),
            array_merge([
                'model' => $model,
                'missing' => $missing,
                'reason' => 'incomplete_response',
            ], $extra),
        );
    }

    /**
     * Xavfsizlik klassifikatori so'rovni rad etdi (stop_reason = 'refusal').
     *
     * Sport yangiligida bu deyarli kutilmaydi, lekin yuz bersa qayta urinish
     * foydasiz — matnning o'zi sabab. Qator 'failed' ga o'tsin va odam qarasin.
     */
    public static function refused(string $model, ?string $category = null, ?string $explanation = null): static
    {
        return new static(
            "Claude so'rovni rad etdi ({$model})"
            .($category !== null ? " — kategoriya: {$category}" : '')
            .($explanation !== null ? " — {$explanation}" : ''),
            [
                'model' => $model,
                'category' => $category,
                'explanation' => $explanation,
                'reason' => 'refused',
            ],
        );
    }

    /**
     | Tarjima qatlami konfiguratsiya darajasida o'chirilgan yoki noto'g'ri
     | sozlangan (driver topilmadi, target til ro'yxati bo'sh).
     *
     * @param  array<string, mixed>  $context
     */
    public static function misconfigured(string $detail, array $context = []): static
    {
        return new static(
            "Tarjima konfiguratsiyasi noto'g'ri — {$detail}",
            array_merge(['reason' => 'misconfigured'], $context),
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
     * Kontekstni to'ldirish (masalan, news_import_id yoki urinish raqamini qo'shish).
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
}
