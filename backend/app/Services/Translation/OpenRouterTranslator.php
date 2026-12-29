<?php

namespace App\Services\Translation;

use Anthropic\Client as AnthropicClient;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Modellar navbat bilan sinaladi — avval bepul, keyin arzon pullik. Prefikssiz nom —
 * OpenRouter, `gemini:` — Google AI Studio, `claude:` — o'z Anthropic kalitimiz.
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
    /** Oxirgi modelga ajratiladi: oldingilari osilib qolsa ham zaxira ishlashga ulgursin. */
    private const RESERVE_SECONDS = 90;

    /** Bundan kam vaqt qolsa yangi model boshlanmaydi: javob ulgurmaydi, puli esa ketadi. */
    private const MIN_SECONDS = 30;

    /**
     * Ota klass konstruktori ATAYLAB chaqirilmaydi: Anthropic klienti kerak emas.
     *
     * @param  array<string, mixed>  $config  config('translation')
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function name(): string
    {
        return 'openrouter';
    }

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        // Kaliti qo'yilmagan xizmat xato emas: ro'yxatda turaveradi, kalit qo'yilgach ishlaydi.
        $models = TranslationSetup::usable((array) $this->option('models', []));

        if ($request->isEmpty() || $models === []) {
            throw TranslationException::misconfigured(
                $request->isEmpty()
                    ? 'manba maqolasi bo\'sh'
                    : 'TRANSLATION_OPENROUTER_MODELS dagi birorta modelning kaliti yo\'q (masalan OPENROUTER_API_KEY)',
                $request->logContext(),
            );
        }

        $languages = $this->resolveLanguages($request);
        $this->guardSourceLength($request, $languages, (int) ($this->config['max_tokens'] ?? 16000));

        $startedAt = microtime(true);
        $deadline = $startedAt + (int) $this->option('total_timeout', 285);
        $failure = null;
        $rejected = [];

        foreach ($models as $i => $model) {
            [$service] = TranslationSetup::split($model);
            $left = (int) ($deadline - microtime(true)) - ($i < count($models) - 1 ? self::RESERVE_SECONDS : 0);

            // Kalit noto'g'ri bo'lsa shu xizmatning qolgan modellari ham aynan shuni qaytaradi.
            if (isset($rejected[$service]) || ($failure !== null && $left < self::MIN_SECONDS)) {
                continue;
            }

            $timeout = min($left, (int) $this->option('timeout', 140));

            try {
                return $service === 'claude'
                    ? $this->viaClaude($request, $model, $timeout)
                    : $this->attempt($request, $languages, $model, $timeout, $startedAt);
            } catch (TranslationException $e) {
                $failure = $e->withContext($request->logContext());

                if (($e->context()['reason'] ?? null) === 'authentication') {
                    $rejected[$service] = true;
                }

                Log::warning('Tarjima: model ishlamadi — '.$e->getMessage(), $e->context());
            }
        }

        throw $failure;
    }

    private function viaClaude(TranslationRequest $request, string $model, int $timeout): TranslatedArticle
    {
        $config = $this->config;
        $config['model'] = TranslationSetup::split($model)[1];
        // null — test transporti: SDK unga timeout berishni taqiqlaydi.
        $config['timeout'] = ($config['timeout'] ?? null) === null ? null : $timeout;

        return (new ClaudeTranslator(app(AnthropicClient::class), $config))->translate($request);
    }

    /**
     * Gemini ham OpenAI formatini qabul qiladi, faqat o'ylash darajasi boshqa nomda va
     * OpenRouter'ning `provider` bo'limi yo'q.
     *
     * @return array{url: string, key: string, extra: array<string, mixed>}
     */
    private function endpoint(string $service): array
    {
        if ($service === 'gemini') {
            return [
                'url' => (string) $this->option('gemini_url', ''),
                'key' => (string) config('services.gemini.key'),
                'extra' => ['reasoning_effort' => 'low'],
            ];
        }

        return [
            'url' => (string) $this->option('base_url', ''),
            'key' => (string) config('services.openrouter.key'),
            'extra' => [
                // Tarjimaga chuqur o'ylash shart emas; sukutda ba'zi modellar javob
                // tokenlarining ko'pini o'ylashga sarflaydi va matn kesilib qoladi.
                'reasoning' => ['effort' => 'low'],
                'provider' => [
                    // Aks holda sxemani tushunmaydigan provayder uni jimgina e'tiborsiz qoldiradi.
                    'require_parameters' => true,
                    // Bir modelni turli provayder turli narxda sotadi.
                    'max_price' => (array) $this->option('max_price', []),
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $languages
     *
     * @throws TranslationException
     */
    private function attempt(TranslationRequest $request, array $languages, string $model, int $timeout, float $startedAt): TranslatedArticle
    {
        [$service, $id] = TranslationSetup::split($model);
        $endpoint = $this->endpoint($service);

        try {
            $response = Http::baseUrl(rtrim($endpoint['url'], '/'))
                ->withToken($endpoint['key'])
                ->connectTimeout(10)
                ->timeout($timeout)
                ->post('/chat/completions', [
                    'model' => $id,
                    'messages' => [
                        ['role' => 'system', 'content' => implode("\n\n", [$this->roleSection(), $this->glossarySection(), $this->styleSection()])],
                        ['role' => 'user', 'content' => $this->buildUserPrompt($request, $languages)],
                    ],
                    'max_tokens' => (int) $this->option('max_tokens', 24000),
                    'response_format' => ['type' => 'json_schema', 'json_schema' => [
                        'name' => 'translations', 'strict' => true, 'schema' => $this->buildSchema($languages),
                    ]],
                    ...$endpoint['extra'],
                ]);
        } catch (ConnectionException $e) {
            throw TranslationException::openRouter($model, 'ulanib bo\'lmadi yoki vaqt tugadi — '.$e->getMessage(), 'connection', true, $e);
        }

        // Provayder yarmida yiqilsa OpenRouter 200 qaytarib, xatoni tanaga yozadi.
        // Gemini esa xatoni ro'yxat ichida beradi: [{"error": …}].
        $error = $response->json('error') ?? $response->json('0.error') ?? $response->json('choices.0.error');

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
            'driver' => $service,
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
            // Gemini noto'g'ri kalitga 401 emas, 400 qaytaradi.
            $status === 401, $status === 400 && str_contains($detail, 'API key') => ['authentication', false],
            $status === 402 => ['no_credits', false],
            $status === 429 => ['rate_limited', true],
            $status === 408, $status >= 500 => ['server_error', true],
            default => ['bad_request', false],
        };

        $hint = match ($reason) {
            'authentication' => ' ('.TranslationSetup::KEYS[TranslationSetup::split($model)[0]].' ni tekshiring)',
            'no_credits' => ' (hisobda mablag\' yo\'q)',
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
