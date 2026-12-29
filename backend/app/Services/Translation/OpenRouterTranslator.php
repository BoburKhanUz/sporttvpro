<?php

namespace App\Services\Translation;

use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * OpenRouter: modellar navbat bilan sinaladi — avval bepul, keyin arzon pullik.
 *
 * OpenRouter'ning o'z `models` zaxirasi ISHLATILMAYDI: u faqat HTTP xatoda keyingi
 * modelga o'tadi. Bepul modellarda esa ko'proq uchraydigan nosozlik — 200 bilan kelgan
 * chala yoki buzuq JSON, uni faqat biz ko'ra olamiz.
 *
 * Prompt, sxema va javob tekshiruvi ClaudeTranslator dan meros: ikki nusxa bo'lsa
 * lug'at yoki tekshiruv o'zgarganda biri eskirib qolardi.
 */
class OpenRouterTranslator extends ClaudeTranslator
{
    /** Bundan kam vaqt qolsa yangi model boshlanmaydi: javob ulgurmaydi, puli esa ketadi. */
    private const MIN_SECONDS = 30;

    /**
     * Ota klass konstruktori ATAYLAB chaqirilmaydi: Anthropic klienti kerak emas.
     *
     * @param  array<string, mixed>  $config  config('translation')
     */
    public function __construct(array $config, private readonly string $key)
    {
        $this->config = $config;
    }

    public function name(): string
    {
        return 'openrouter';
    }

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        $models = array_values((array) $this->option('models', []));

        if ($request->isEmpty() || $models === [] || $this->key === '') {
            throw TranslationException::misconfigured(match (true) {
                $request->isEmpty() => 'manba maqolasi bo\'sh',
                $models === [] => 'TRANSLATION_OPENROUTER_MODELS bo\'sh',
                default => 'OPENROUTER_API_KEY berilmagan',
            }, $request->logContext());
        }

        $languages = $this->resolveLanguages($request);
        $this->guardSourceLength($request, $languages, (int) ($this->config['max_tokens'] ?? 16000));

        $startedAt = microtime(true);
        $deadline = $startedAt + (int) $this->option('total_timeout', 285);
        $failure = null;

        foreach ($models as $model) {
            $left = (int) ($deadline - microtime(true));

            if ($failure !== null && $left < self::MIN_SECONDS) {
                break;
            }

            try {
                return $this->attempt($request, $languages, $model, min($left, (int) $this->option('timeout', 140)), $startedAt);
            } catch (TranslationException $e) {
                $failure = $e->withContext($request->logContext());

                // Kalit noto'g'ri bo'lsa qolgan modellar ham aynan shuni qaytaradi.
                if (($e->context()['reason'] ?? null) === 'authentication') {
                    break;
                }

                Log::warning('OpenRouter: model ishlamadi — '.$e->getMessage(), $e->context());
            }
        }

        throw $failure;
    }

    /**
     * @param  list<string>  $languages
     *
     * @throws TranslationException
     */
    private function attempt(TranslationRequest $request, array $languages, string $model, int $timeout, float $startedAt): TranslatedArticle
    {
        try {
            $response = Http::baseUrl(rtrim((string) $this->option('base_url', ''), '/'))
                ->withToken($this->key)
                ->connectTimeout(10)
                ->timeout($timeout)
                ->post('/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => implode("\n\n", [$this->roleSection(), $this->glossarySection(), $this->styleSection()])],
                        ['role' => 'user', 'content' => $this->buildUserPrompt($request, $languages)],
                    ],
                    'max_tokens' => (int) $this->option('max_tokens', 24000),
                    // Tarjimaga chuqur o'ylash shart emas; sukutda ba'zi modellar javob
                    // tokenlarining ko'pini o'ylashga sarflaydi va matn kesilib qoladi.
                    'reasoning' => ['effort' => 'low'],
                    'response_format' => ['type' => 'json_schema', 'json_schema' => [
                        'name' => 'translations', 'strict' => true, 'schema' => $this->buildSchema($languages),
                    ]],
                    'provider' => [
                        // Aks holda sxemani tushunmaydigan provayder uni jimgina e'tiborsiz qoldiradi.
                        'require_parameters' => true,
                        // Bir modelni turli provayder turli narxda sotadi.
                        'max_price' => (array) $this->option('max_price', []),
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw TranslationException::openRouter($model, 'ulanib bo\'lmadi yoki vaqt tugadi — '.$e->getMessage(), 'connection', true, $e);
        }

        // Provayder yarmida yiqilsa OpenRouter 200 qaytarib, xatoni tanaga yozadi.
        $error = $response->json('error') ?? $response->json('choices.0.error');

        if ($response->failed() || $error !== null) {
            throw $this->failure($response, $model, (array) $error);
        }

        if ($response->json('choices.0.finish_reason') === 'length') {
            throw TranslationException::openRouter($model, 'javob oxirigacha yetmagan (max_tokens)', 'truncated');
        }

        // Ba'zi ochiq modellar JSON'ni ```json … ``` ichiga o'raydi.
        $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim((string) $response->json('choices.0.message.content'))));
        $payload = json_decode($text, true);

        if (! is_array($payload)) {
            throw TranslationException::openRouter($model, 'javob JSON emas: "'.Str::limit($text, 120).'"', 'invalid_json');
        }

        $translations = $this->validateTranslations($payload, $languages, $request, $model);

        $meta = [
            'driver' => $this->name(),
            'model' => (string) ($response->json('model') ?: $model),
            'source_language' => $request->sourceLanguage,
            'translated_at' => now()->toIso8601String(),
            'input_tokens' => (int) $response->json('usage.prompt_tokens'),
            'output_tokens' => (int) $response->json('usage.completion_tokens'),
            'cost_usd' => (float) $response->json('usage.cost'),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ];

        Log::info('Tarjima bajarildi', $meta + ['languages' => $languages, 'source_length' => $request->sourceLength()]);

        return new TranslatedArticle($translations, $meta);
    }

    /** @param  array<string, mixed>  $error */
    private function failure(Response $response, string $model, array $error): TranslationException
    {
        $status = $response->failed() ? $response->status() : (int) ($error['code'] ?? 502);
        $detail = Str::limit(Str::squish((string) ($error['message'] ?? $response->body())), 200);

        [$reason, $retryable] = match (true) {
            $status === 401 => ['authentication', false],
            $status === 402 => ['no_credits', false],
            $status === 429 => ['rate_limited', true],
            $status === 408, $status >= 500 => ['server_error', true],
            default => ['bad_request', false],
        };

        $hint = match ($reason) {
            'authentication' => ' (OPENROUTER_API_KEY ni tekshiring)',
            'no_credits' => ' (OpenRouter hisobida mablag\' yo\'q)',
            default => '',
        };

        $wait = $response->header('Retry-After');

        return TranslationException::openRouter($model, "{$status}{$hint} — {$detail}", $reason, $retryable)
            ->setRetryAfter(is_numeric($wait) ? (int) $wait : null);
    }

    private function option(string $key, mixed $default): mixed
    {
        return $this->config['openrouter'][$key] ?? $default;
    }
}
