<?php

namespace App\Services\Translation;

use Anthropic\Client as AnthropicClient;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\CacheControlEphemeral;
use Anthropic\Messages\JSONOutputFormat;
use Anthropic\Messages\Message;
use Anthropic\Messages\OutputConfig;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextBlockParam;
use Anthropic\Messages\ThinkingConfigDisabled;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Claude (Anthropic) orqali yangilik tarjimoni.
 *
 * ARXITEKTURA QARORLARI (va nega aynan shunday):
 *
 * 1. BITTA SO'ROV = BARCHA TILLAR. Manba matni bir marta yuboriladi,
 *    model hamma tilni birdan qaytaradi. Til boshiga alohida so'rov
 *    yuborilsa, input tokenlar til soniga ko'payadi.
 *
 * 2. STRUCTURED OUTPUT. Javob JSON sxemasi bilan cheklanadi, ya'ni
 *    "Mana tarjima:" kabi kirish so'zlari yoki ```json o'ramlari bo'lmaydi.
 *    Sxemada additionalProperties = false — model o'zidan til qo'shmaydi.
 *
 * 3. SYSTEM PROMPT — KESHLANADI, USER XABARI — YO'Q.
 *    Bu eng nozik joy. Prompt keshi PREFIKS MOSLIGI bo'yicha ishlaydi:
 *    prefiksning bitta bayti o'zgarsa, undan keyingi hamma narsa bekor
 *    bo'ladi. Shuning uchun:
 *      - system = rol + TO'LIQ lug'at + uslub → har so'rovda bayt-ma-bayt
 *        bir xil, kesh nuqtasi (cacheControl) aynan shu yerda;
 *      - user   = maqola + maqsadli tillar + sport konteksti → har safar
 *        boshqacha, kesh nuqtasi YO'Q.
 *
 *    DIQQAT — ENG OSON QILINADIGAN XATO: so'rovning TEPASIDAGI `cacheControl`
 *    parametri (avtomatik keshlash) BU YERDA ISHLATILMAYDI. U "oxirgi
 *    keshlanadigan blok"ni belgilaydi, bizda esa oxirgi blok — har safar
 *    o'zgaradigan maqola matni. Natijada har so'rov yangi kesh yozardi va
 *    HECH QACHON o'qimasdi (ya'ni 1.25x qimmat, foydasi nol). Shuning uchun
 *    kesh nuqtasi QO'LDA, oxirgi system blokiga qo'yilgan.
 *
 *    Shu sababdan lug'at TO'LIQ holda, barcha tillar bilan yuboriladi —
 *    faqat so'ralgan tillarniki emas. Aks holda target tillar o'zgarganda
 *    system prompt ham o'zgarib, kesh buzilardi.
 *
 * 4. LUG'AT ATAYLAB KATTA. Opus 4.8 da keshlanadigan minimal prefiks —
 *    4096 token. Undan qisqa prompt JIMGINA keshlanmaydi (xato bermaydi,
 *    shunchaki cache_creation_input_tokens = 0). Lug'at promptni foydali
 *    tarzda shu chegaradan o'tkazadi VA terminologiyani bir xil qiladi.
 *    Haqiqatan ishlayotganini bilish uchun har so'rovda cache_read Log'ga
 *    yoziladi; doim 0 bo'lsa — demak prefiks hali ham qisqa.
 *
 * 5. THINKING ISHLATILMAYDI. Tarjima uchun kerak emas, token esa qimmat.
 *    Opus 4.8 da `thinking` berilmasa model o'ylamasdan javob beradi —
 *    aynan shu kerak. (Eslatma: `budget_tokens` bu modelda 400 xatosi
 *    beradi, shuning uchun u umuman ishlatilmaydi.)
 */
class ClaudeTranslator implements Translator
{
    /**
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * System prompt bloklari bir marta yasalib, shu obyekt umri davomida
     * qayta ishlatiladi — har chaqiruvda lug'atni qaytadan render qilmaslik
     * uchun (va natija bayt-ma-bayt bir xil bo'lishiga kafolat sifatida).
     *
     * @var list<TextBlockParam>|null
     */
    protected ?array $systemBlocks = null;

    /**
     * $config — odatda config('translation'). Testda bu yerga to'g'ridan-to'g'ri
     * massiv berilsa, Laravel konfiguratsiyasiga umuman tegmasdan ishlatsa bo'ladi.
     *
     * $client KONSTRUKTOR ORQALI olinadi (ichkarida `new Client` qilinmaydi) —
     * shunda testda soxta klient qo'yish mumkin va tarmoqqa chiqilmaydi.
     *
     * @param  array<string, mixed>|null  $config
     */
    public function __construct(
        protected readonly AnthropicClient $client,
        ?array $config = null,
    ) {
        $this->config = $config ?? (array) config('translation', []);
    }

    public function name(): string
    {
        return 'claude';
    }

    /**
     * Claude amalda har qanday tabiiy tilga tarjima qila oladi, shuning uchun
     * bu yerda "model qo'llab-quvvatlaydimi" emas, KONFIGURATSIYA tekshiriladi:
     *
     *  1) kod shakli to'g'rimi ('uz', 'pt-br' — 'uzbek' yoki '' emas);
     *  2) config'da aniq oq ro'yxat berilgan bo'lsa, kod shundami.
     *
     * Tarmoq so'rovi YUBORILMAYDI.
     */
    public function supports(string $targetLanguage): bool
    {
        $code = mb_strtolower(trim($targetLanguage));

        // ISO 639-1 (uz) yoki mintaqa bilan (pt-br, zh-hans)
        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $code) !== 1) {
            return false;
        }

        $allowed = $this->configuredLanguages();

        // Oq ro'yxat bo'sh = cheklov yo'q (tillar bazadan keladi)
        if ($allowed === []) {
            return true;
        }

        return in_array($code, $allowed, true);
    }

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        if (! (bool) ($this->config['enabled'] ?? true)) {
            throw TranslationException::misconfigured(
                "tarjima qatlami o'chirilgan (config/translation.php → 'enabled' = false)",
            );
        }

        if ($request->isEmpty()) {
            throw TranslationException::misconfigured(
                'manba maqolasi bo\'sh: sarlavha ham, matn ham yo\'q (parse buzilgan bo\'lishi mumkin)',
                $request->logContext(),
            );
        }

        $languages = $this->resolveLanguages($request);

        $model = (string) ($this->config['model'] ?? 'claude-haiku-5-5');
        $maxTokens = (int) ($this->config['max_tokens'] ?? 16000);

        $this->guardSourceLength($request, $languages, $maxTokens);

        $startedAt = microtime(true);

        $message = $this->callApi($request, $languages, $model, $maxTokens);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $this->guardStopReason($message, $model, $maxTokens);

        $payload = $this->decodeResponse($message, $model);

        $translations = $this->validateTranslations($payload, $languages, $request, $model);

        $usage = $this->logUsage($message, $model, $languages, $durationMs, $request);

        return new TranslatedArticle($translations, array_merge($usage, [
            'driver' => $this->name(),
            'model' => $message->model !== '' ? $message->model : $model,
            'source_language' => $request->sourceLanguage,
            'translated_at' => now()->toIso8601String(),
        ]));
    }

    /* ─────────────────────────────────────────────────────
     * API chaqiruvi va xato tarjimasi
     * ───────────────────────────────────────────────────── */

    /**
     * @param  list<string>  $languages
     *
     * @throws TranslationException
     */
    protected function callApi(
        TranslationRequest $request,
        array $languages,
        string $model,
        int $maxTokens,
    ): Message {
        try {
            $params = $this->messageParams($request, $languages, $model, $maxTokens);

            return $this->client->messages->create(
                maxTokens: $params['max_tokens'],
                messages: $params['messages'],
                model: $params['model'],
                outputConfig: $params['output_config'],
                // system — massiv ko'rinishida, chunki oxirgi blokka kesh
                // nuqtasi qo'yilishi kerak (oddiy stringga qo'yib bo'lmaydi).
                system: $params['system'],
                thinking: $params['thinking'] ?? null,
                requestOptions: $this->requestOptions(),
            );
        } catch (RateLimitException $e) {                 // 429
            throw TranslationException::rateLimited($model, $this->retryAfterFrom($e), $e)
                ->withContext($request->logContext());
        } catch (BadRequestException $e) {                // 400 — kod/sxema xatosi
            throw TranslationException::badRequest($model, $this->detailFrom($e), $e)
                ->withContext($request->logContext());
        } catch (AuthenticationException|PermissionDeniedException $e) { // 401/403
            throw TranslationException::authentication($model, $e->status ?? 401, $e)
                ->withContext($request->logContext());
        } catch (NotFoundException $e) {                  // 404 — model ID noto'g'ri
            throw TranslationException::badRequest(
                $model,
                "model topilmadi (404) — config/translation.php dagi 'model' qiymatini tekshiring: {$this->detailFrom($e)}",
                $e,
            )->withContext($request->logContext());
        } catch (InternalServerException $e) {            // 500/503/529 (Overloaded ham shu yerda)
            throw TranslationException::serverError($model, $e->status ?? 500, $this->detailFrom($e), $e)
                ->withContext($request->logContext());
        } catch (APIStatusException $e) {
            // Yuqorida sanalmagan status kodlari — 5xx bo'lsa qayta urinamiz,
            // 4xx bo'lsa yo'q. Noma'lum xatoni "qayta urinsa bo'ladi" deb
            // taxmin qilish cheksiz tsiklga olib keladi.
            $status = $e->status ?? 0;

            $exception = $status >= 500
                ? TranslationException::serverError($model, $status, $this->detailFrom($e), $e)
                : TranslationException::badRequest($model, "HTTP {$status} — {$this->detailFrom($e)}", $e);

            throw $exception->withContext($request->logContext());
        } catch (APIConnectionException $e) {             // tarmoq/timeout (APITimeoutException ham shu yerda)
            throw TranslationException::connection($model, $e)
                ->withContext($request->logContext());
        }
    }

    /**
     * Qo'llab-quvvatlanadigan, takrorlanmagan, normallashtirilgan til kodlari.
     *
     * Yaroqsiz kod bilan API ga so'rov yuborib keyin 400 olmaslik uchun
     * OLDINDAN ajratiladi. SYNC va BATCH yo'llari uchun bir xil.
     *
     * @return list<string>
     *
     * @throws TranslationException Bironta yaroqli til qolmasa
     */
    protected function resolveLanguages(TranslationRequest $request): array
    {
        $languages = [];
        $rejected = [];

        foreach ($request->targetLanguages as $code) {
            $normalized = mb_strtolower(trim($code));

            if ($normalized === '' || in_array($normalized, $languages, true)) {
                continue;
            }

            if ($this->supports($normalized)) {
                $languages[] = $normalized;
            } else {
                $rejected[] = $code;
            }
        }

        if ($rejected !== []) {
            // Yutmaymiz, lekin to'xtatmaymiz ham: qolgan tillar tarjima qilinsin.
            Log::warning('Tarjima: qo\'llab-quvvatlanmaydigan til kodlari tashlab yuborildi', [
                'rejected' => $rejected,
                'driver' => $this->name(),
            ]);
        }

        if ($languages === []) {
            throw TranslationException::misconfigured(
                'maqsadli tillar ro\'yxati bo\'sh (yoki hammasi yaroqsiz) — tarjima qilishga til yo\'q',
                array_merge($request->logContext(), ['rejected' => $rejected]),
            );
        }

        return $languages;
    }

    /**
     * Javobi `max_tokens` ga sig'maydigan maqolani so'rovdan OLDIN to'xtatadi.
     *
     * Faqat YUBORISH yo'llarida (sync va batch) chaqiriladi. Batch natijasini
     * o'qishda ATAYLAB yo'q: u yerda pul to'langan, va chegara oradagi vaqtda
     * o'zgargan bo'lsa tayyor tarjima tashlab yuborilardi.
     *
     * @param  list<string>  $languages
     *
     * @throws TranslationException
     */
    protected function guardSourceLength(TranslationRequest $request, array $languages, int $maxTokens): void
    {
        $perChar = (float) ($this->config['output_tokens_per_char'] ?? 0);

        if ($perChar <= 0) {
            return;
        }

        $limit = (int) floor(round($maxTokens / (count($languages) * $perChar), 6));
        $length = $request->sourceLength();

        if ($length > $limit) {
            throw TranslationException::tooLong($length, $limit, count($languages), $maxTokens)
                ->withContext($request->logContext());
        }
    }

    /* ─────────────────────────────────────────────────────
     * Batch API — 50% arzon, natija asinxron
     * ───────────────────────────────────────────────────── */

    /**
     * Bitta maqola uchun Batch API so'rovi.
     *
     * Prompt, sxema va system bloklari SYNC yo'l bilan AYNAN BIR XIL
     * (`messageParams()` umumiy) — shuning uchun batch natijasi sync natijasi
     * bilan bir xil shaklda bo'ladi va `parseBatchMessage()` uni o'qiy oladi.
     *
     * @return array{custom_id: string, params: array<string, mixed>}
     *
     * @throws TranslationException
     */
    public function batchRequestFor(TranslationRequest $request, string $customId): array
    {
        if ($request->isEmpty()) {
            throw TranslationException::misconfigured(
                'manba maqolasi bo\'sh — batch so\'roviga qo\'shilmaydi',
                $request->logContext(),
            );
        }

        $languages = $this->resolveLanguages($request);
        $maxTokens = (int) ($this->config['max_tokens'] ?? 16000);

        $this->guardSourceLength($request, $languages, $maxTokens);

        $params = $this->messageParams(
            $request,
            $languages,
            (string) ($this->config['model'] ?? 'claude-haiku-5-5'),
            $maxTokens,
        );

        // DIQQAT: Batch API `requestOptions` ni qabul qilmaydi (timeout va
        // retry butun batch uchun, alohida so'rov uchun emas).
        return ['custom_id' => $customId, 'params' => $params];
    }

    /**
     * Batch javobidagi bitta `Message` ni `TranslatedArticle` ga aylantiradi.
     *
     * Sync yo'ldagi `guardStopReason` → `decodeResponse` → `validateTranslations`
     * zanjiri AYNAN takrorlanadi, shuning uchun batch natijasi ham bir xil
     * qat'iylik bilan tekshiriladi (til yetishmasa, slug buzuq bo'lsa —
     * exception).
     *
     * @throws TranslationException
     */
    public function parseBatchMessage(Message $message, TranslationRequest $request): TranslatedArticle
    {
        $languages = $this->resolveLanguages($request);
        $model = (string) ($this->config['model'] ?? 'claude-haiku-5-5');
        $maxTokens = (int) ($this->config['max_tokens'] ?? 16000);

        $this->guardStopReason($message, $model, $maxTokens);

        $payload = $this->decodeResponse($message, $model);
        $translations = $this->validateTranslations($payload, $languages, $request, $model);

        $usage = $this->logUsage($message, $model, $languages, 0, $request);

        return new TranslatedArticle($translations, array_merge($usage, [
            'driver' => $this->name(),
            'model' => $message->model !== '' ? $message->model : $model,
            'source_language' => $request->sourceLanguage,
            'translated_at' => now()->toIso8601String(),
            'via' => 'batch',
        ]));
    }

    /**
     * Xabar parametrlari — SYNC va BATCH yo'llari uchun BIR XIL manba.
     *
     * Ataylab alohida metod: agar batch o'z promptini qursa, ikki yo'l vaqt
     * o'tib ajralib ketardi (masalan sxema yangilanadi-yu, batch eski sxema
     * bilan yuboraveradi) va buni hech qanday test ushlamasdi — chunki batch
     * natijasi faqat soatlardan keyin keladi.
     *
     * @param  list<string>  $languages
     * @return array{max_tokens: int, messages: list<array{role: string, content: string}>, model: string, output_config: OutputConfig, system: list<array<string, mixed>>, thinking?: ThinkingConfigDisabled}
     */
    protected function messageParams(
        TranslationRequest $request,
        array $languages,
        string $model,
        int $maxTokens,
    ): array {
        return [
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'user', 'content' => $this->buildUserPrompt($request, $languages)],
            ],
            'model' => $model,
            'output_config' => OutputConfig::with(
                format: JSONOutputFormat::with(schema: $this->buildSchema($languages)),
            ),
            'system' => $this->systemBlocks(),
            // Haiku 5.5 sukutda javobdan oldin "o'ylaydi": bu tokenlar ham pullik va
            // max_tokens ga kiradi, ya'ni uzun maqola kesilib qolardi. Faqat Haiku'ga
            // yuboriladi — yangi Opus va Sonnet bu parametrni 400 bilan rad etadi.
            ...(str_starts_with($model, 'claude-haiku') ? ['thinking' => ThinkingConfigDisabled::with()] : []),
        ];
    }

    /**
     * Bitta so'rov uchun SDK parametrlari.
     *
     * `timeout` SHARTLI qo'shiladi va bu ataylab shunday. SDK qoidasi:
     * `timeout` FAQAT o'zi topgan Guzzle/Symfony klienti bilan ishlaydi;
     * agar klientga o'z `transporter`ingiz berilgan bo'lsa, `timeout` bilan
     * birga InvalidArgumentException otadi ("Set the timeout on your
     * transporter instead"). Shuning uchun config'da `timeout` null yoki 0
     * bo'lsa — kalit umuman yuborilmaydi. Bu testda soxta PSR-18 transport
     * qo'yish imkonini beradi va maxsus HTTP klient ishlatilganda kodni
     * buzilishdan saqlaydi.
     *
     * @return array<string, mixed>
     */
    protected function requestOptions(): array
    {
        $options = [
            // SDK ICHIDA QAYTA URINISH YO'Q — retry siyosati butunlay navbat
            // (job) darajasida.
            //
            // NEGA 0, 1 EMAS: SDK 429 javobidagi `Retry-After` ni hurmat qiladi
            // va qayta urinishdan OLDIN o'sha vaqtni UXLAB o'tadi. Bu test
            // paytida o'lchandi: maxRetries = 1 bilan `Retry-After: 42` kelgan
            // so'rov worker'ni 42 SEKUND bloklab turdi, keyin baribir xato
            // qaytardi. Retry-After esa 300+ bo'lishi mumkin.
            //
            // Natija: worker bitta maqola ustida uxlab, navbatdagi boshqa
            // ishlarni ham to'xtatib qo'yadi. To'g'ri yo'l — darhol
            // TranslationException otish va job'ning release($retryAfter)
            // qilishi: shunda worker bo'shaydi, maqola esa navbatga qaytadi.
            'maxRetries' => 0,
        ];

        $timeout = (float) ($this->config['timeout'] ?? 0);

        if ($timeout > 0) {
            $options['timeout'] = $timeout;
        }

        return $options;
    }

    /**
     * 429 javobidagi `retry-after` sarlavhasi (sekund), bor bo'lsa.
     * Job aynan shu qiymat bilan release() qiladi — ko'r-ko'rona backoff'dan
     * ko'ra API ning o'zi aytgan vaqtni kutish to'g'riroq.
     */
    protected function retryAfterFrom(APIStatusException $e): ?int
    {
        $header = $e->response?->getHeaderLine('retry-after') ?? '';

        if ($header === '' || ! is_numeric($header)) {
            return null;
        }

        return max(0, (int) $header);
    }

    /**
     * Xato javobidan log uchun qisqa, bir qatorli tushuntirish.
     * Butun JSON tanasini log'ga to'kib yubormaslik uchun cheklanadi.
     */
    protected function detailFrom(APIStatusException $e): string
    {
        $body = $e->body;

        if (is_array($body)) {
            $message = $body['error']['message'] ?? null;

            if (is_string($message) && $message !== '') {
                return $this->snippet($message);
            }

            $encoded = json_encode($body, JSON_UNESCAPED_UNICODE);

            return $this->snippet(is_string($encoded) ? $encoded : '');
        }

        if (is_string($body) && $body !== '') {
            return $this->snippet($body);
        }

        return $this->snippet($e->getMessage());
    }

    /* ─────────────────────────────────────────────────────
     * Javobni o'qish va validatsiya
     * ───────────────────────────────────────────────────── */

    /**
     * Javob umuman ishlatishga yaroqlimi?
     *
     * Ikki halokatli holat bor va ikkalasi ham HTTP 200 bilan keladi, ya'ni
     * exception otilmaydi — qo'lda tekshirmasak jimgina o'tib ketadi:
     *   - 'refusal'    — xavfsizlik klassifikatori rad etdi (content bo'sh);
     *   - 'max_tokens' — javob o'rtasidan kesilgan (JSON buzuq bo'ladi).
     *
     * @throws TranslationException
     */
    protected function guardStopReason(Message $message, string $model, int $maxTokens): void
    {
        if ($message->stopReason === 'refusal') {
            throw TranslationException::refused(
                $model,
                $message->stopDetails?->category,
                $message->stopDetails?->explanation,
            );
        }

        if ($message->stopReason === 'max_tokens') {
            throw TranslationException::truncated($model, $maxTokens, $message->usage->outputTokens);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws TranslationException
     */
    protected function decodeResponse(Message $message, string $model): array
    {
        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            }
        }

        $text = trim($text);

        if ($text === '') {
            throw TranslationException::invalidJson($model, '', 'javobda umuman matn bloki yo\'q');
        }

        /** @var mixed $decoded */
        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw TranslationException::invalidJson($model, $this->snippet($text), json_last_error_msg());
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Javob tuzilmasini tekshirib, TranslatedArticle uchun tayyor massiv qaytaradi.
     *
     * Structured output sxemasi bilan bu tekshiruvlar ortiqchadek tuyuladi,
     * lekin sxema FAQAT tuzilmani kafolatlaydi — MAZMUNNI emas. Model
     * sxemaga mos, lekin bo'sh satr ("") qaytarishi mumkin, va shunda bazaga
     * sarlavhasiz maqola yozilib ketardi. Shuning uchun har bir maydon
     * alohida tekshiriladi.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $languages
     * @return array<string, array{title: string, slug: string, body: string, meta_description: string}>
     *
     * @throws TranslationException
     */
    protected function validateTranslations(
        array $payload,
        array $languages,
        TranslationRequest $request,
        string $model,
    ): array {
        $raw = $payload['translations'] ?? null;

        if (! is_array($raw)) {
            throw TranslationException::invalidJson(
                $model,
                $this->snippet((string) json_encode($payload, JSON_UNESCAPED_UNICODE)),
                "javobda 'translations' obyekti yo'q",
            );
        }

        $result = [];
        $problems = [];

        foreach ($languages as $code) {
            $entry = $raw[$code] ?? null;

            if (! is_array($entry)) {
                $problems[] = "{$code} (umuman yo'q)";

                continue;
            }

            $title = $this->cleanText($entry['title'] ?? null);
            $body = $this->cleanText($entry['body'] ?? null, trimOnly: true);
            $metaDescription = $this->cleanText($entry['meta_description'] ?? null);

            if ($title === '') {
                $problems[] = "{$code} (sarlavha bo'sh)";

                continue;
            }

            if ($body === '') {
                $problems[] = "{$code} (matn bo'sh)";

                continue;
            }

            $slug = $this->normalizeSlug($this->cleanText($entry['slug'] ?? null), $title);

            if ($slug === null) {
                // Sarlavhadan ham yaroqli slug chiqmadi (masalan, butunlay
                // iyeroglif/emoji) — bu yerda to'xtab qolmaymiz, lekin
                // "slug yo'q" bilan ham bazaga yozib bo'lmaydi (unique, NOT NULL).
                $problems[] = "{$code} (slug yaroqsiz va sarlavhadan ham yasab bo'lmadi)";

                continue;
            }

            // meta_description bo'sh bo'lsa — bu halokatli emas: sarlavhadan
            // zaxira yasaymiz, maqolani butunlay yo'qotishdan ko'ra yaxshiroq.
            if ($metaDescription === '') {
                $metaDescription = Str::limit($title, 155, '');

                Log::notice('Tarjima: meta_description bo\'sh keldi, sarlavhadan to\'ldirildi', [
                    'language' => $code,
                    'model' => $model,
                ]);
            }

            $result[$code] = [
                'title' => $title,
                'slug' => $slug,
                'body' => $body,
                'meta_description' => $metaDescription,
            ];
        }

        if ($problems !== []) {
            throw TranslationException::incompleteResponse($model, $problems, array_merge(
                $request->logContext(),
                ['received_languages' => array_keys($raw)],
            ));
        }

        return $result;
    }

    /**
     * Modeldan kelgan matnni tozalash.
     *
     * $trimOnly = true (maqola tanasi uchun): faqat chetki bo'shliqlar olinadi,
     * ichki qator uzilishlari SAQLANADI — abzatslar yo'qolmasligi uchun.
     * Aks holda (sarlavha, meta): barcha ketma-ket bo'shliqlar bittaga
     * siqiladi, chunki ular bir qatorli maydonlar.
     */
    protected function cleanText(mixed $value, bool $trimOnly = false): string
    {
        if (! is_string($value)) {
            return '';
        }

        if ($trimOnly) {
            return trim($value);
        }

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Slug'ni URL uchun yaroqli holga keltiradi.
     *
     * NEGA MODELDAN SO'RAYMIZ-U, YANA O'ZIMIZ TOZALAYMIZ: model
     * transliteratsiyani yaxshi qiladi ("Премьер-лига" → "premyer-liga",
     * Str::slug esa "prem-era-liga" kabi g'alati natija berishi mumkin), lekin
     * ba'zan slug ichiga nuqta, apostrof yoki kirill harfi qoldirib ketadi.
     * Shuning uchun: sifat — modeldan, kafolat — bizdan.
     *
     * Zaxira zanjiri: model slug'i → sarlavhadan Str::slug → null.
     * null qaytsa chaqiruvchi shu tilni xato deb hisoblaydi (jimgina
     * tasodifiy slug yozib, SEO'ni buzmaslik uchun).
     */
    protected function normalizeSlug(string $raw, string $titleFallback): ?string
    {
        foreach ([$raw, $titleFallback] as $candidate) {
            if (trim($candidate) === '') {
                continue;
            }

            // Str::slug: ascii transliteratsiya + kichik harf + defis
            $slug = Str::slug($candidate);

            if ($slug === '') {
                continue;
            }

            if (mb_strlen($slug) > 80) {
                // So'z o'rtasidan kesilgan bo'lak qolmasligi uchun oxirgi
                // to'liq so'zgacha qisqartiramiz.
                $slug = rtrim(mb_substr($slug, 0, 80), '-');

                $lastDash = mb_strrpos($slug, '-');

                if ($lastDash !== false && $lastDash > 40) {
                    $slug = mb_substr($slug, 0, $lastDash);
                }
            }

            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1) {
                return $slug;
            }
        }

        return null;
    }

    /* ─────────────────────────────────────────────────────
     * Token hisobi va keshni kuzatish
     * ───────────────────────────────────────────────────── */

    /**
     * Token sarfini Log'ga yozadi va TranslatedArticle meta'siga qaytaradi.
     *
     * `cache_read_input_tokens` — ENG MUHIM ko'rsatkich. U doim 0 bo'lsa,
     * demak system prompt 4096 token chegarasidan past va keshlash
     * ISHLAMAYAPTI (API bu haqda xato bermaydi, jimgina o'tkazib yuboradi).
     * Shuning uchun bu holat alohida warning bilan belgilanadi.
     *
     * @param  list<string>  $languages
     * @return array<string, mixed>
     */
    protected function logUsage(
        Message $message,
        string $model,
        array $languages,
        int $durationMs,
        TranslationRequest $request,
    ): array {
        $usage = $message->usage;

        $cacheRead = (int) ($usage->cacheReadInputTokens ?? 0);
        $cacheWrite = (int) ($usage->cacheCreationInputTokens ?? 0);

        $stats = [
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_read_input_tokens' => $cacheRead,
            'cache_creation_input_tokens' => $cacheWrite,
            // To'liq prompt hajmi = keshlanmagan + yozilgan + o'qilgan.
            // input_tokens yolg'iz o'zi FAQAT keshlanmagan qoldiqni ko'rsatadi,
            // shuning uchun uni "butun prompt" deb o'qish xato bo'ladi.
            'total_input_tokens' => $usage->inputTokens + $cacheRead + $cacheWrite,
            'duration_ms' => $durationMs,
        ];

        Log::info('Tarjima bajarildi', array_merge($stats, [
            'model' => $model,
            'driver' => $this->name(),
            'languages' => $languages,
            'source_length' => $request->sourceLength(),
        ]));

        // Kesh na yozilgan, na o'qilgan → prefiks chegaradan past.
        if ($cacheRead === 0 && $cacheWrite === 0) {
            Log::warning(
                'Tarjima: prompt keshi ishlamayapti — system prompt modelning minimal '
                .'keshlanadigan prefiksidan (Opus 4.8 uchun 4096 token) qisqa bo\'lishi mumkin. '
                .'config/translation.php dagi glossary/style ni kengaytiring.',
                ['model' => $model, 'input_tokens' => $usage->inputTokens],
            );
        }

        return $stats;
    }

    /* ─────────────────────────────────────────────────────
     * Prompt va sxema qurish
     * ───────────────────────────────────────────────────── */

    /**
     * JSON sxemasi — javob tuzilmasini qat'iy belgilaydi.
     *
     * `additionalProperties: false` HAR BIR obyektda bor: shunda model
     * so'ralmagan til yoki o'zidan o'ylab topgan maydon qo'sha olmaydi.
     *
     * DIQQAT: sxemada `minLength`/`maxLength` YO'Q — strukturali chiqish
     * raqamli va uzunlik cheklovlarini qo'llab-quvvatlamaydi, ular sxemani
     * butunlay rad etilishiga olib kelishi mumkin. Uzunlik talabi promptda
     * (style qoidalari) aytiladi, bo'shlik esa kodda tekshiriladi.
     *
     * @param  list<string>  $languages
     * @return array<string, mixed>
     */
    protected function buildSchema(array $languages): array
    {
        $perLanguage = [];

        foreach ($languages as $code) {
            $perLanguage[$code] = [
                'type' => 'object',
                'properties' => [
                    'title' => [
                        'type' => 'string',
                        'description' => "Maqola sarlavhasi '{$code}' tilida. 60-70 belgi, nuqtasiz.",
                    ],
                    'slug' => [
                        'type' => 'string',
                        'description' => 'URL uchun slug: FAQAT lotin harflari (a-z), raqam va defis. '
                            ."'{$code}' tilidagi sarlavhadan transliteratsiya qilinadi, tarjima emas.",
                    ],
                    'body' => [
                        'type' => 'string',
                        'description' => "Maqolaning to'liq matni '{$code}' tilida. "
                            .'Manbadagi abzatslar saqlansin (qator uzilishlari bilan ajratilsin).',
                    ],
                    'meta_description' => [
                        'type' => 'string',
                        'description' => 'SEO tavsifi: 150-160 belgi, maqolaning mohiyati, '
                            .'sarlavhani so\'zma-so\'z takrorlamaydi.',
                    ],
                ],
                'required' => ['title', 'slug', 'body', 'meta_description'],
                'additionalProperties' => false,
            ];
        }

        return [
            'type' => 'object',
            'properties' => [
                'translations' => [
                    'type' => 'object',
                    'description' => 'Til kodi → tarjima. Faqat so\'ralgan tillar.',
                    'properties' => $perLanguage,
                    'required' => $languages,
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['translations'],
            'additionalProperties' => false,
        ];
    }

    /**
     * System prompt bloklari — HAR SO'ROVDA BAYT-MA-BAYT BIR XIL.
     *
     * Oxirgi blokka `cacheControl` qo'yiladi: bitta kesh nuqtasi butun
     * system prompt'ni (rol + lug'at + uslub) qamrab oladi, chunki kesh
     * prefiks bo'yicha ishlaydi.
     *
     * Bu yerga maqolaga xos HECH NARSA qo'shmang (maqsadli tillar, sport
     * konteksti, matn) — ular user xabarida. Bitta o'zgaruvchi qiymat
     * keshni butunlay buzadi.
     *
     * @return list<TextBlockParam>
     */
    protected function systemBlocks(): array
    {
        if ($this->systemBlocks !== null) {
            return $this->systemBlocks;
        }

        $ttl = (string) ($this->config['cache_ttl'] ?? '1h');

        return $this->systemBlocks = [
            TextBlockParam::with(text: $this->roleSection()),
            TextBlockParam::with(text: $this->glossarySection()),
            TextBlockParam::with(
                text: $this->styleSection(),
                // ⬇ Kesh nuqtasi — ATAYLAB OXIRGI system blokida.
                //   So'rovning tepasidagi `cacheControl` parametri EMAS:
                //   u oxirgi keshlanadigan blokni (= maqola matnini) belgilab,
                //   keshni foydasiz qilib qo'yardi.
                cacheControl: CacheControlEphemeral::with(ttl: $ttl),
            ),
        ];
    }

    protected function roleSection(): string
    {
        return <<<'PROMPT'
        Siz — sport jurnalistikasiga ixtisoslashgan professional tarjimonsiz.
        Siz sporttv.pro portali uchun yangiliklarni o'girasiz: o'quvchilar futbol,
        basketbol va boshqa sport turlarini kuzatuvchi muxlislar.

        VAZIFANGIZ: berilgan maqolani so'ralgan HAR BIR tilga to'liq o'girish va
        natijani so'ralgan JSON sxemasi bo'yicha qaytarish.

        ISHLASH TARTIBI
        1. Maqolani o'qing va sport kontekstini aniqlang (qaysi turnir, kimlar).
        2. Har bir til uchun ALOHIDA to'liq tarjima yarating. Bir tilning
           tarjimasini boshqasiga nusxalab, faqat ayrim so'zlarni almashtirmang.
        3. Jamoa, liga va atama nomlarini quyidagi lug'atdan oling.
        4. Har bir til uchun sarlavha, slug, matn va meta tavsifni to'ldiring.

        MUHIM TALABLAR
        - TARJIMA QILING, QAYTA HIKOYA QILMANG. Maqolaning barcha faktlari,
          hisoblari, ismlari va iqtiboslari saqlanishi shart. Matnni
          qisqartirmang va xulosa qilib qo'ymang.
        - Har bir til TABIIY o'qilsin: so'zma-so'z kalka emas, o'sha tildagi
          jurnalist yozgandek bo'lsin. Gap tuzilishini tilga moslang.
        - Raqamlar, sanalar, hisoblar va o'yinchi ismlari manbadagidek aniq bo'lsin.
        - Sport atamasi ko'p ma'noli bo'lsa, berilgan sport kontekstiga qarab
          tanlang (masalan, futbolda "draw" — durrang, qur'a emas).
        - Agar maqolada manba nashri nomi yoki havolasi bo'lsa, uni matn ichiga
          QO'SHMANG: atributni tizim o'zi qo'yadi.
        - So'ralmagan tilni qaytarmang va sxemada yo'q maydon qo'shmang.
        PROMPT;
    }

    /**
     * Lug'atni markdown jadvallari ko'rinishida render qiladi.
     *
     * BARCHA tillar chiqariladi — faqat so'ralganlari emas. Sabab yuqorida
     * tushuntirilgan: system prompt target tillarga bog'liq bo'lsa, har xil
     * til to'plamida boshqa prefiks hosil bo'ladi va kesh ishlamaydi.
     */
    protected function glossarySection(): string
    {
        /** @var array<string, array<string, array<string, string>>> $glossary */
        $glossary = (array) ($this->config['glossary'] ?? []);

        if ($glossary === []) {
            return "TERMINOLOGIYA LUG'ATI\nLug'at sozlanmagan — umumiy qabul qilingan atamalarni ishlating.";
        }

        // Lug'atda uchraydigan barcha til kodlari (jadval ustunlari).
        $codes = [];

        foreach ($glossary as $rows) {
            foreach ($rows as $translations) {
                foreach (array_keys((array) $translations) as $code) {
                    $code = (string) $code;

                    if (! in_array($code, $codes, true)) {
                        $codes[] = $code;
                    }
                }
            }
        }

        if ($codes === []) {
            return "TERMINOLOGIYA LUG'ATI\nLug'at bo'sh.";
        }

        $titles = [
            'leagues' => 'LIGALAR VA TURNIRLAR',
            'teams' => 'JAMOA NOMLARI',
            'terms' => 'SPORT ATAMALARI',
        ];

        $out = [
            "TERMINOLOGIYA LUG'ATI",
            '',
            'Quyidagi nomlar va atamalar HAR DOIM shu jadvaldagi shaklda yozilsin.',
            'Jadvalda yo\'q nom uchun o\'sha tildagi rasmiy/keng tarqalgan shaklni',
            'ishlating va butun maqola davomida bir xil saqlang.',
            '',
            'Ustunlar: '.implode(', ', $codes),
        ];

        foreach ($glossary as $group => $rows) {
            if (! is_array($rows) || $rows === []) {
                continue;
            }

            $out[] = '';
            $out[] = '## '.($titles[(string) $group] ?? Str::upper((string) $group));
            $out[] = '';
            $out[] = '| manba (en) | '.implode(' | ', $codes).' |';
            $out[] = '|'.str_repeat('---|', count($codes) + 1);

            foreach ($rows as $source => $translations) {
                $cells = [];

                foreach ($codes as $code) {
                    $cells[] = (string) (((array) $translations)[$code] ?? '—');
                }

                $out[] = '| '.$source.' | '.implode(' | ', $cells).' |';
            }
        }

        return implode("\n", $out);
    }

    protected function styleSection(): string
    {
        /** @var list<string> $rules */
        $rules = (array) ($this->config['style'] ?? []);

        $out = ['USLUB QOIDALARI', ''];

        if ($rules === []) {
            $out[] = 'Uslub qoidalari sozlanmagan — neytral, rasmiy axborot uslubini ishlating.';
        } else {
            foreach ($rules as $index => $rule) {
                $out[] = ($index + 1).'. '.$rule;
            }
        }

        $out[] = '';
        $out[] = 'CHIQISH FORMATI';
        $out[] = 'Javob FAQAT so\'ralgan JSON sxemasiga mos obyekt bo\'lsin: '
            .'kirish so\'zi, izoh, ```json o\'rami yoki sxemada yo\'q maydon bo\'lmasin.';

        return implode("\n", $out);
    }

    /**
     * User xabari — HAR SAFAR O'ZGARADI, shuning uchun keshlanmaydi.
     *
     * Maqolaga xos hamma narsa (maqsadli tillar, sport konteksti, matn) aynan
     * shu yerda to'planadi; system prompt esa tegilmay qoladi.
     *
     * @param  list<string>  $languages
     */
    protected function buildUserPrompt(TranslationRequest $request, array $languages): string
    {
        $lines = [];

        $lines[] = 'MANBA TILI: '.$request->sourceLanguage;
        $lines[] = 'MAQSADLI TILLAR: '.implode(', ', $languages);

        if ($request->sportContext !== null && trim($request->sportContext) !== '') {
            $lines[] = 'SPORT TURI: '.$request->sportContext;
        }

        if ($request->sourceName !== null && trim($request->sourceName) !== '') {
            // Faqat kontekst uchun — matnga qo'shilmasligi system promptda aytilgan.
            $lines[] = 'MANBA NASHRI (matnga QO\'SHILMAYDI): '.$request->sourceName;
        }

        $lines[] = '';
        $lines[] = '=== SARLAVHA ===';
        $lines[] = trim($request->sourceTitle);
        $lines[] = '';
        $lines[] = '=== MATN ===';
        $lines[] = trim($request->sourceContent);
        $lines[] = '';
        $lines[] = 'Yuqoridagi maqolani '.implode(', ', $languages)
            .' tillariga o\'giring va JSON sxemasi bo\'yicha qaytaring.';

        // MANBA TILI RO'YXATDA BO'LSA — bu TARJIMA emas, QAYTA YOZISH.
        //
        // Sabab HUQUQIY, iqtisodiy emas: `source_content` — boshqa nashrning
        // (BBC Sport va h.k.) tahririy matni. Hisob va jadval — faktlar, erkin
        // ishlatiladi; TAHRIRIY MATN esa mualliflik huquqi bilan himoyalangan.
        // Uni o'zgartirmasdan nashr qilish qayta nashr bo'ladi. Shuning uchun
        // manba tilida ham matn qaytadan yoziladi: faktlar saqlanadi, ifoda
        // bizniki bo'ladi. Manbaga havola `news.source_url` orqali sahifada
        // ko'rsatiladi (resources/views/pages/news/show.blade.php).
        if (in_array(mb_strtolower(trim($request->sourceLanguage)), $languages, true)) {
            $lines[] = '';
            $lines[] = 'DIQQAT — "'.$request->sourceLanguage.'" manba tilining O\'ZI ham ro\'yxatda.';
            $lines[] = 'Uning uchun TARJIMA emas, QAYTA YOZISH kerak:';
            $lines[] = '  • faktlarni (ismlar, hisob, sana, iqtibos mazmuni) o\'zgartirmang;';
            $lines[] = '  • jumla tuzilishi va so\'z tanlovini TO\'LIQ o\'zgartiring —';
            $lines[] = '    manba matnidan ketma-ket 8 so\'zdan ortiq nusxa qolmasin;';
            $lines[] = '  • to\'g\'ridan-to\'g\'ri iqtibosni qo\'shtirnoqda saqlasa bo\'ladi,';
            $lines[] = '    lekin uni kim aytganini aniq ko\'rsating;';
            $lines[] = '  • sarlavhani ham qaytadan yozing, ko\'chirmang.';
        }

        return implode("\n", $lines);
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * config('translation.target_languages') — normallashtirilgan holda.
     *
     * @return list<string>
     */
    protected function configuredLanguages(): array
    {
        /** @var list<string> $languages */
        $languages = (array) ($this->config['target_languages'] ?? []);

        return array_values(array_filter(array_map(
            static fn ($code): string => mb_strtolower(trim((string) $code)),
            $languages,
        ), static fn (string $code): bool => $code !== ''));
    }

    /**
     * Log uchun qisqa, bir qatorli parcha — butun javobni log'ga
     * to'kib yubormaslik uchun.
     */
    protected function snippet(string $text, int $limit = 300): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($clean === '') {
            return '';
        }

        return mb_strlen($clean) <= $limit ? $clean : mb_substr($clean, 0, $limit).'…';
    }
}
