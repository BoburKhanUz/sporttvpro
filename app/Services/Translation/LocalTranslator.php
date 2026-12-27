<?php

namespace App\Services\Translation;

use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * O'z serverimizdagi ochiq model (Hy-MT3 7B, llama.cpp `llama-server`).
 *
 * Claude'dan ikki farqi butun tuzilishini belgilaydi:
 *
 * 1. SEKIN. Oddiy CPU'da bitta maqola 4 tilga ~25 daqiqa oladi. Shuning uchun
 *    matn bo'laklab yuboriladi va har bo'lak keshga qo'yiladi: worker o'rtada
 *    o'ldirilsa, keyingi urinish boshidan emas, qolgan joyidan davom etadi.
 * 2. QAYTA YOZA OLMAYDI, faqat tarjima qiladi. Manba tilida so'ralsa, birovning
 *    matnini so'zma-so'z qaytarardi — bunday so'rov rad etiladi
 *    (TranslationWriter manba tilini oldindan chiqarib tashlaydi).
 */
class LocalTranslator implements Translator
{
    /** Model promptda til KODINI emas, inglizcha NOMINI kutadi. */
    private const LANGUAGES = [
        'uz' => 'Uzbek', 'ru' => 'Russian', 'en' => 'English', 'es' => 'Spanish', 'ar' => 'Arabic',
        'tr' => 'Turkish', 'kk' => 'Kazakh', 'fr' => 'French', 'de' => 'German', 'it' => 'Italian',
        'pt' => 'Portuguese',
    ];

    private const CACHE_DAYS = 3;

    /** @param array<string, mixed> $config config('translation.local') */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'local';
    }

    public function supports(string $targetLanguage): bool
    {
        return isset(self::LANGUAGES[mb_strtolower(trim($targetLanguage))]);
    }

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        if ($request->isEmpty()) {
            throw TranslationException::misconfigured('manba maqolasi bo\'sh', $request->logContext());
        }

        if (trim((string) ($this->config['base_url'] ?? '')) === '') {
            throw TranslationException::misconfigured('TRANSLATION_LOCAL_URL berilmagan', $request->logContext());
        }

        $languages = array_values(array_unique(array_map(
            static fn (string $code): string => mb_strtolower(trim($code)),
            $request->targetLanguages,
        )));

        // Tashlab yuborilsa maqola o'sha tilda jimgina yo'q bo'lib qolardi.
        $rejected = array_values(array_filter(
            $languages,
            fn (string $code): bool => ! $this->supports($code) || $code === mb_strtolower($request->sourceLanguage),
        ));

        if ($languages === [] || $rejected !== []) {
            throw TranslationException::misconfigured(
                'lokal model bu tillarga tarjima qila olmaydi: '.implode(', ', $rejected),
                $request->logContext(),
            );
        }

        $limit = (int) ($this->config['max_source_chars'] ?? 0);

        if ($limit > 0 && $request->sourceLength() > $limit) {
            throw TranslationException::local(
                "maqola juda uzun: {$request->sourceLength()} belgi, chegara {$limit}",
                'too_long',
            )->withContext($request->logContext());
        }

        $startedAt = microtime(true);
        $segments = $this->segments($request->sourceContent);
        $translations = [];

        foreach ($languages as $code) {
            $title = Str::squish($this->segment($request->sourceTitle, $code));
            $body = implode("\n", array_map(fn (string $text): string => $this->segment($text, $code), $segments));
            $slug = Str::slug(Str::limit($title, 80, ''));

            if ($body === '' || $slug === '') {
                throw TranslationException::local("'{$code}' tarjimasi yaroqsiz (matn yoki slug bo'sh)", 'incomplete_response')
                    ->withContext($request->logContext());
            }

            $translations[$code] = [
                'title' => $title,
                'slug' => $slug,
                'body' => $body,
                'meta_description' => Str::limit(Str::squish($body), 155, ''),
            ];
        }

        return new TranslatedArticle($translations, [
            'driver' => $this->name(),
            'model' => (string) ($this->config['model'] ?? ''),
            'source_language' => $request->sourceLanguage,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'translated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Matnni abzas chegarasida bo'laklaydi; juda uzun abzas gap oxirida bo'linadi.
     *
     * @return list<string>
     */
    private function segments(string $text): array
    {
        $max = max(200, (int) ($this->config['segment_chars'] ?? 800));
        $segments = [];

        foreach (preg_split('/\R+/u', $text) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $current = '';

            // Qisqa so'zdan keyingi nuqta ko'pincha qisqartma ("1 p.m. ET", "Jan. 3"):
            // u yerda bo'linsa gapning dumi alohida, ma'nosiz abzas bo'lib chiqadi.
            $sentences = preg_split(
                '/(?<=[.!?…])(?<!\b\p{L}\.)(?<!\b\p{L}{2}\.)(?<!\b\p{L}{3}\.)\s+/u',
                $paragraph,
            ) ?: [$paragraph];

            foreach ($sentences as $sentence) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($sentence) > $max) {
                    $segments[] = $current;
                    $current = '';
                }

                $current = trim($current.' '.$sentence);
            }

            $segments[] = $current;
        }

        // Qisqa abzaslar birga ketadi: har so'rovda prompt qayta o'qiladi, va
        // model qo'shni gapni ko'rsa olmoshlarni to'g'riroq tarjima qiladi.
        $merged = [];

        foreach ($segments as $segment) {
            $last = array_key_last($merged);

            if ($last !== null && mb_strlen($merged[$last]) + mb_strlen($segment) < $max) {
                $merged[$last] .= "\n".$segment;
            } else {
                $merged[] = $segment;
            }
        }

        return $merged;
    }

    private function segment(string $text, string $code): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $prompt = 'Translate the following text into '.self::LANGUAGES[$code].'. Note that you should only output '
            ."the translated result without any additional explanation:\n\n{$text}";
        $key = 'translation.local.'.hash('sha256', ($this->config['model'] ?? '').'|'.$prompt);
        $cached = Cache::get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $result = $this->ask($prompt, $text);
        Cache::put($key, $result, now()->addDays(self::CACHE_DAYS));

        return $result;
    }

    private function ask(string $prompt, string $source): string
    {
        try {
            $response = Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))
                ->withToken((string) ($this->config['key'] ?? ''))
                ->connectTimeout(10)
                ->timeout(max(1, (int) ($this->config['timeout'] ?? 600)))
                ->post('/v1/chat/completions', [
                    'model' => (string) ($this->config['model'] ?? ''),
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                    'temperature' => 0.1,
                    'top_p' => 0.6,
                    'top_k' => 20,
                    'repeat_penalty' => 1.05,
                    // Model takrorga tushib qolsa, CPU'ni soatlab band qilmasin.
                    'max_tokens' => 200 + 2 * mb_strlen($source),
                ]);
        } catch (ConnectionException $e) {
            throw TranslationException::local('serverga ulanib bo\'lmadi — '.$e->getMessage(), 'connection', true, $e);
        }

        if ($response->failed()) {
            throw $this->httpError($response);
        }

        $text = trim((string) $response->json('choices.0.message.content'));

        if ($text === '' || $response->json('choices.0.finish_reason') === 'length') {
            throw TranslationException::local('javob bo\'sh yoki oxirigacha yetmagan', 'truncated');
        }

        return $text;
    }

    private function httpError(Response $response): TranslationException
    {
        $status = $response->status();

        return match (true) {
            in_array($status, [401, 403], true) => TranslationException::local(
                "kalit rad etildi ({$status}) — TRANSLATION_LOCAL_KEY ni tekshiring", 'authentication',
            ),
            // 503 — model hali xotiraga yuklanmoqda, server ko'tarilgach o'tadi.
            $status === 429 || $status >= 500 => TranslationException::local("server {$status} qaytardi", 'server_error', true),
            default => TranslationException::local(
                "so'rov rad etildi ({$status}) — ".Str::limit(Str::squish($response->body()), 200), 'bad_request',
            ),
        };
    }
}
