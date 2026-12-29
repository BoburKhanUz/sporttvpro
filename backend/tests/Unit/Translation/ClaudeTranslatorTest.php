<?php

namespace Tests\Unit\Translation;

use Anthropic\Client as AnthropicClient;
use App\Services\Translation\ClaudeTranslator;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Soxta PSR-18 transport.
 *
 * NEGA AYNAN SHU USUL: `Anthropic\Services\MessagesService` — `final` klass,
 * ya'ni uni Mockery bilan ham, meros bilan ham almashtirib bo'lmaydi, va
 * `Client::$messages` aynan shu tipda e'lon qilingan. Shuning uchun soxtalashtirish
 * ENG PASTKI qatlamda — HTTP transportida qilinadi: SDK ning haqiqiy `Client` va
 * `MessagesService` i ishlaydi (demak parametr nomlari, so'rov tanasi va javob
 * parsingi HAQIQATAN tekshiriladi), lekin tarmoqqa umuman chiqilmaydi.
 */
final class FakeTransport implements ClientInterface
{
    /** @var list<ResponseInterface> */
    private array $responses;

    /** @var list<string> Yuborilgan so'rov tanalari (JSON matn ko'rinishida) */
    public array $bodies = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(ResponseInterface ...$responses)
    {
        $this->responses = array_values($responses);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $this->bodies[] = (string) $request->getBody();

        // Oxirgi javob takrorlanadi — agar SDK kutilmaganda qayta so'rasa,
        // test "javob tugadi" deb emas, mazmunan yiqilsin.
        return count($this->responses) > 1
            ? array_shift($this->responses)
            : ($this->responses[0] ?? new Response(500, [], '{}'));
    }

    /** Oxirgi so'rov tanasi — massiv ko'rinishida. */
    public function lastPayload(): array
    {
        $body = $this->bodies[count($this->bodies) - 1] ?? '{}';

        return (array) json_decode($body, true);
    }
}

/**
 * ClaudeTranslator — tarjima yadrosi.
 *
 * Testlar ikki narsani tekshiradi:
 *  1. YUBORILGAN SO'ROV to'g'ri yig'ilganmi (kesh nuqtasi joyida, sxema qat'iy);
 *  2. KELGAN JAVOB to'g'ri talqin qilinganmi (validatsiya, xato turlari).
 *
 * Ikkinchisi muhimroq: xato turini (retryable yoki yo'q) chalkashtirish
 * keyingi fazadagi job'ni ya cheksiz tsiklga, ya maqola yo'qotishga olib boradi.
 */
class ClaudeTranslatorTest extends TestCase
{
    /**
     * Test konfiguratsiyasi.
     *
     * DIQQAT: 'timeout' => null ATAYLAB. SDK qoidasi bo'yicha maxsus
     * `transporter` bilan birga `timeout` berilsa InvalidArgumentException
     * otiladi, shuning uchun ClaudeTranslator timeout'ni shartli qo'shadi.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return array_merge([
            'enabled' => true,
            'driver' => 'claude',
            'model' => 'claude-opus-4-8',
            'max_tokens' => 16000,
            'timeout' => null,
            'target_languages' => [],
            'cache_ttl' => '1h',
            'style' => ['Sarlavha qisqa bo\'lsin.'],
            'glossary' => [
                'terms' => [
                    'match' => ['uz' => 'o\'yin', 'ru' => 'матч'],
                ],
            ],
        ], $overrides);
    }

    private function translator(FakeTransport $transport, array $configOverrides = []): ClaudeTranslator
    {
        $client = new AnthropicClient(
            apiKey: 'sk-ant-test-key',
            requestOptions: ['transporter' => $transport],
        );

        return new ClaudeTranslator($client, $this->config($configOverrides));
    }

    private function request(array $languages = ['uz', 'ru']): TranslationRequest
    {
        return new TranslationRequest(
            sourceTitle: 'Arsenal beat Chelsea 2:1',
            sourceContent: "Arsenal won the London derby.\n\nSaka scored twice.",
            sourceLanguage: 'en',
            targetLanguages: $languages,
            sportContext: 'Football',
            sourceUrl: 'https://example.com/news/1',
            sourceName: 'BBC Sport',
        );
    }

    /**
     * Muvaffaqiyatli javobni yasash.
     *
     * @param  array<string, array<string, string>>  $translations
     * @param  array<string, mixed>  $usage
     */
    private function successResponse(
        array $translations,
        array $usage = [],
        string $stopReason = 'end_turn',
    ): Response {
        $payload = [
            'id' => 'msg_01TestMessage',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-4-8',
            'content' => [[
                'type' => 'text',
                'text' => json_encode(['translations' => $translations], JSON_UNESCAPED_UNICODE),
            ]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => array_merge([
                'input_tokens' => 420,
                'output_tokens' => 350,
                'cache_creation_input_tokens' => 0,
                'cache_read_input_tokens' => 5120,
            ], $usage),
        ];

        return new Response(200, ['content-type' => 'application/json'], (string) json_encode($payload));
    }

    /** API xato javobi. */
    private function errorResponse(int $status, string $type, array $headers = []): Response
    {
        return new Response(
            $status,
            array_merge(['content-type' => 'application/json'], $headers),
            (string) json_encode([
                'type' => 'error',
                'error' => ['type' => $type, 'message' => 'test error '.$status],
            ]),
        );
    }

    /* ─────────────────────────────────────────────
     * Muvaffaqiyatli oqim
     * ───────────────────────────────────────────── */

    #[Test]
    public function it_translates_all_requested_languages_in_a_single_request(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => [
                'title' => 'Arsenal Chelsini 2:1 hisobida mag\'lub etdi',
                'slug' => 'arsenal-chelsini-maglub-etdi',
                'body' => "Arsenal London derbisida g'alaba qozondi.\n\nSaka ikki marta gol urdi.",
                'meta_description' => 'Arsenal London derbisida Chelsini 2:1 hisobida mag\'lub etdi.',
            ],
            'ru' => [
                'title' => 'Арсенал обыграл Челси со счётом 2:1',
                'slug' => 'arsenal-obygral-chelsi',
                'body' => "Арсенал победил в лондонском дерби.\n\nСака забил дважды.",
                'meta_description' => 'Арсенал обыграл Челси в лондонском дерби со счётом 2:1.',
            ],
        ]));

        $article = $this->translator($transport)->translate($this->request());

        // BITTA so'rov — til boshiga alohida emas
        $this->assertCount(1, $transport->requests, 'Barcha tillar BITTA so\'rovda yuborilishi kerak');

        $this->assertSame(['uz', 'ru'], $article->languages());
        $this->assertSame([], $article->missingFrom(['uz', 'ru']));

        $uz = $article->forLanguage('uz');
        $this->assertNotNull($uz);
        $this->assertSame('arsenal-chelsini-maglub-etdi', $uz['slug']);

        // Abzatslar SAQLANGAN (body trim-only tozalanadi)
        $this->assertStringContainsString("\n\n", $uz['body']);

        // Noma'lum til — null, exception emas
        $this->assertNull($article->forLanguage('es'));
    }

    #[Test]
    public function it_maps_dto_fields_to_news_translations_columns(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => [
                'title' => 'Sarlavha',
                'slug' => 'sarlavha',
                'body' => 'Matn tanasi.',
                'meta_description' => 'Qisqa tavsif.',
            ],
        ]));

        $article = $this->translator($transport)->translate($this->request(['uz']));

        $attributes = $article->toTranslationAttributes('uz', languageId: 7);

        // body → content, meta_description → meta_description (ustun nomlari)
        $this->assertSame(7, $attributes['language_id']);
        $this->assertSame('Matn tanasi.', $attributes['content']);
        $this->assertSame('Qisqa tavsif.', $attributes['meta_description']);
        $this->assertArrayNotHasKey('body', $attributes, 'DTO nomi emas, USTUN nomi qaytishi kerak');
    }

    /* ─────────────────────────────────────────────
     * So'rovning o'zi: kesh nuqtasi va sxema
     * ───────────────────────────────────────────── */

    #[Test]
    public function it_puts_the_cache_breakpoint_on_the_last_system_block_and_never_on_the_article(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->translator($transport)->translate($this->request(['uz']));

        $payload = $transport->lastPayload();

        $system = $payload['system'];
        $this->assertIsArray($system);
        $this->assertGreaterThanOrEqual(2, count($system));

        // Kesh nuqtasi FAQAT oxirgi system blokida
        $withCache = array_values(array_filter(
            $system,
            static fn (array $block): bool => isset($block['cache_control']),
        ));

        $this->assertCount(1, $withCache, 'Aynan bitta kesh nuqtasi bo\'lishi kerak');
        $this->assertSame('ephemeral', $withCache[0]['cache_control']['type']);
        $this->assertSame('1h', $withCache[0]['cache_control']['ttl']);
        $this->assertArrayHasKey('cache_control', $system[count($system) - 1], 'Kesh nuqtasi OXIRGI system blokida bo\'lishi kerak');

        // So'rov tepasida avtomatik keshlash YO'Q — u oxirgi keshlanadigan
        // blokni (= maqola matnini) belgilab, keshni foydasiz qilardi.
        $this->assertArrayNotHasKey('cache_control', $payload, 'Top-level avtomatik keshlash ishlatilmasligi kerak');

        // Maqola matni user xabarida va u keshlanmaydi
        $userContent = $payload['messages'][0]['content'];
        $this->assertStringContainsString('Arsenal beat Chelsea', is_string($userContent) ? $userContent : (string) json_encode($userContent));
    }

    #[Test]
    public function the_system_prompt_is_byte_identical_across_different_target_languages(): void
    {
        // Kesh prefiks mosligi bo'yicha ishlaydi: target tillar o'zgarganda
        // system prompt o'zgarsa, kesh HECH QACHON o'qilmaydi.
        $first = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));
        $this->translator($first)->translate($this->request(['uz']));

        $second = new FakeTransport($this->successResponse([
            'ru' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));
        $this->translator($second)->translate($this->request(['uz', 'ru']));

        $this->assertSame(
            json_encode($first->lastPayload()['system']),
            json_encode($second->lastPayload()['system']),
            'system prompt maqsadli tillarga BOG\'LIQ BO\'LMASLIGI kerak — aks holda kesh buziladi',
        );
    }

    #[Test]
    public function it_sends_a_strict_schema_that_forbids_extra_languages_and_fields(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
            'ru' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->translator($transport)->translate($this->request(['uz', 'ru']));

        $schema = $transport->lastPayload()['output_config']['format']['schema'];

        $this->assertSame('json_schema', $transport->lastPayload()['output_config']['format']['type']);
        $this->assertFalse($schema['additionalProperties']);

        $translations = $schema['properties']['translations'];
        $this->assertFalse($translations['additionalProperties'], 'Model o\'zidan til qo\'sha olmasligi kerak');
        $this->assertSame(['uz', 'ru'], $translations['required']);

        $perLanguage = $translations['properties']['uz'];
        $this->assertFalse($perLanguage['additionalProperties']);
        $this->assertSame(['title', 'slug', 'body', 'meta_description'], $perLanguage['required']);

        // Sxemada uzunlik cheklovlari BO'LMASIN — structured output ularni
        // qo'llab-quvvatlamaydi va butun sxema rad etilishi mumkin.
        $encoded = (string) json_encode($schema);
        $this->assertStringNotContainsString('minLength', $encoded);
        $this->assertStringNotContainsString('maxLength', $encoded);
    }

    /* ─────────────────────────────────────────────
     * Slug normallashtirish
     * ───────────────────────────────────────────── */

    #[Test]
    public function it_transliterates_a_cyrillic_slug_into_a_url_safe_one(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'ru' => [
                'title' => 'Арсенал обыграл Челси',
                // Model kirill yozuvidagi slug qaytarib yubordi — URL uchun yaroqsiz
                'slug' => 'Премьер-лига: Арсенал',
                'body' => 'Текст статьи.',
                'meta_description' => 'Описание.',
            ],
        ]));

        $article = $this->translator($transport)->translate($this->request(['ru']));

        $slug = $article->forLanguage('ru')['slug'];

        $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
        $this->assertStringNotContainsString(':', $slug);
    }

    #[Test]
    public function it_falls_back_to_the_title_when_the_slug_is_unusable(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => [
                'title' => 'Arsenal Chelsini maglub etdi',
                'slug' => '⚽🔥', // slug yasab bo'lmaydi
                'body' => 'Matn.',
                'meta_description' => 'Tavsif.',
            ],
        ]));

        $article = $this->translator($transport)->translate($this->request(['uz']));

        $this->assertSame('arsenal-chelsini-maglub-etdi', $article->forLanguage('uz')['slug']);
    }

    /* ─────────────────────────────────────────────
     * Javob validatsiyasi — DOIMIY xatolar
     * ───────────────────────────────────────────── */

    #[Test]
    public function it_fails_permanently_when_a_requested_language_is_missing(): void
    {
        // So'ralgan: uz + ru. Kelgan: faqat uz.
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        try {
            $this->translator($transport)->translate($this->request(['uz', 'ru']));
            $this->fail('Yetishmayotgan til uchun TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable(), 'Yarim javob qayta urinish bilan tuzalmaydi');
            $this->assertSame('incomplete_response', $e->context()['reason']);
            $this->assertStringContainsString('ru', $e->getMessage());
        }
    }

    #[Test]
    public function it_fails_when_a_title_or_body_comes_back_empty(): void
    {
        // Sxemaga MOS, lekin mazmunan bo'sh — sxema bo'shlikdan himoya qilmaydi,
        // shuning uchun kodda tekshiriladi (aks holda sarlavhasiz maqola yoziladi).
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => '   ', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessageMatches('/sarlavha bo/');

        $this->translator($transport)->translate($this->request(['uz']));
    }

    #[Test]
    public function it_fills_an_empty_meta_description_from_the_title_instead_of_failing(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'Arsenal g\'alaba qozondi', 'slug' => 'arsenal-galaba', 'body' => 'Matn.', 'meta_description' => ''],
        ]));

        $article = $this->translator($transport)->translate($this->request(['uz']));

        $this->assertSame('Arsenal g\'alaba qozondi', $article->forLanguage('uz')['meta_description']);
    }

    #[Test]
    public function it_fails_permanently_on_malformed_json(): void
    {
        $payload = [
            'id' => 'msg_01', 'type' => 'message', 'role' => 'assistant',
            'model' => 'claude-opus-4-8',
            'content' => [['type' => 'text', 'text' => 'not json at all']],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ];

        $transport = new FakeTransport(
            new Response(200, ['content-type' => 'application/json'], (string) json_encode($payload)),
        );

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertSame('invalid_json', $e->context()['reason']);
        }
    }

    #[Test]
    public function it_fails_permanently_when_the_model_refuses(): void
    {
        $payload = [
            'id' => 'msg_01', 'type' => 'message', 'role' => 'assistant',
            'model' => 'claude-opus-4-8',
            'content' => [],
            'stop_reason' => 'refusal',
            'stop_details' => ['type' => 'refusal', 'category' => 'cyber', 'explanation' => 'nope'],
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
        ];

        $transport = new FakeTransport(
            new Response(200, ['content-type' => 'application/json'], (string) json_encode($payload)),
        );

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertSame('refused', $e->context()['reason']);
            $this->assertSame('cyber', $e->context()['category']);
        }
    }

    /* ─────────────────────────────────────────────
     * VAQTINCHALIK xatolar — job release() qilishi kerak
     * ───────────────────────────────────────────── */

    #[Test]
    public function rate_limit_is_retryable_and_carries_retry_after(): void
    {
        $transport = new FakeTransport(
            $this->errorResponse(429, 'rate_limit_error', ['retry-after' => '42']),
        );

        $startedAt = microtime(true);

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertTrue($e->isRetryable(), '429 — albatta qayta urinilsin');
            $this->assertSame(42, $e->retryAfter(), 'Retry-After sarlavhasi o\'qilishi kerak');
            $this->assertSame('rate_limited', $e->context()['reason']);
        }

        // SDK ICHIDA QAYTA URINMASLIGI KERAK. SDK 429 da `Retry-After` ni
        // hurmat qilib, qayta urinishdan oldin o'sha vaqtni UXLAB o'tadi —
        // maxRetries > 0 bo'lsa bu test 42 sekund davom etardi va ishlab
        // chiqarishda worker shuncha vaqt bloklanardi. Retry — job'ning ishi.
        $this->assertCount(1, $transport->requests, 'SDK ichida qayta urinish bo\'lmasligi kerak');
        $this->assertLessThan(5.0, microtime(true) - $startedAt, 'So\'rov darhol xato qaytarishi kerak, uxlamasdan');
    }

    #[Test]
    public function server_errors_are_retryable(): void
    {
        $transport = new FakeTransport($this->errorResponse(529, 'overloaded_error'));

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertTrue($e->isRetryable());
            $this->assertSame('server_error', $e->context()['reason']);
        }
    }

    #[Test]
    public function bad_request_is_not_retryable(): void
    {
        $transport = new FakeTransport($this->errorResponse(400, 'invalid_request_error'));

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable(), '400 — qayta urinish cheksiz tsikl va bekor token');
            $this->assertSame('bad_request', $e->context()['reason']);
        }
    }

    #[Test]
    public function authentication_failure_is_not_retryable(): void
    {
        $transport = new FakeTransport($this->errorResponse(401, 'authentication_error'));

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertSame('authentication', $e->context()['reason']);
        }
    }

    #[Test]
    public function a_truncated_response_is_reported_as_truncated_not_as_broken_json(): void
    {
        $transport = new FakeTransport($this->successResponse(
            ['uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M']],
            usage: ['output_tokens' => 16000],
            stopReason: 'max_tokens',
        ));

        try {
            $this->translator($transport)->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            // Qayta urinish yana shu yerda kesiladi va yana to'liq pul oladi.
            $this->assertFalse($e->isRetryable());
            $this->assertSame('truncated', $e->context()['reason']);
            $this->assertStringContainsString('max_tokens', $e->getMessage());
        }
    }

    /* ─────────────────────────────────────────────
     * Juda uzun maqola — so'rovdan OLDIN to'xtatiladi
     * ───────────────────────────────────────────── */

    /** Haiku sukutda o'ylaydi (pullik token); yangi Opus esa bu parametrni 400 bilan rad etadi. */
    public function test_oylash_faqat_haikuda_ochiriladi(): void
    {
        foreach (['claude-haiku-5-5' => ['type' => 'disabled'], 'claude-opus-5-6' => null] as $model => $expected) {
            $transport = new FakeTransport($this->successResponse(array_fill_keys(['uz', 'ru'], [
                'title' => 'Sarlavha', 'slug' => 'sarlavha', 'body' => 'Matn', 'meta_description' => 'Tavsif',
            ])));
            $translator = $this->translator($transport, ['model' => $model]);

            $translator->translate($this->request());

            $this->assertSame($expected, $transport->lastPayload()['thinking'] ?? null);
            $batch = json_decode((string) json_encode($translator->batchRequestFor($this->request(), 'import-1')), true);
            $this->assertSame($expected, $batch['params']['thinking'] ?? null);
        }
    }

    /** @param list<string> $languages */
    private function requestOfLength(int $length, array $languages): TranslationRequest
    {
        // Sarlavha ham chiqishga tushadi, shuning uchun u ham hisobga kiradi.
        return new TranslationRequest(
            sourceTitle: str_repeat('s', 100),
            sourceContent: str_repeat('a', $length - 100),
            sourceLanguage: 'en',
            targetLanguages: $languages,
        );
    }

    /** @return array<string, array{list<string>, int}> */
    public static function lengthLimits(): array
    {
        return [
            '5 til' => [['en', 'uz', 'ru', 'es', 'ar'], 8000],
            '2 til' => [['uz', 'ru'], 20000],
        ];
    }

    /** @param list<string> $languages */
    #[Test]
    #[DataProvider('lengthLimits')]
    public function it_sends_an_article_at_the_limit_and_stops_one_character_above(array $languages, int $limit): void
    {
        $transport = new FakeTransport($this->successResponse(array_fill_keys(
            $languages,
            ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        )));
        // Qiymat config'dan olinadi: sukut 0 ga tushib qolsa himoya jimgina o'chardi.
        $translator = $this->translator($transport, [
            'output_tokens_per_char' => config('translation.output_tokens_per_char'),
        ]);

        $translator->translate($this->requestOfLength($limit, $languages));
        $this->assertCount(1, $transport->requests);
        $this->assertNotEmpty($translator->batchRequestFor($this->requestOfLength($limit, $languages), 'import-1'));

        $calls = [
            'sync' => fn () => $translator->translate($this->requestOfLength($limit + 1, $languages)),
            'batch' => fn () => $translator->batchRequestFor($this->requestOfLength($limit + 1, $languages), 'import-1'),
        ];

        foreach ($calls as $path => $call) {
            try {
                $call();
                $this->fail("{$path}: TranslationException kutilgan edi");
            } catch (TranslationException $e) {
                $this->assertSame('too_long', $e->context()['reason'], $path);
                $this->assertFalse($e->isRetryable(), $path);
                $this->assertStringContainsString((string) $limit, $e->getMessage());
            }
        }

        $this->assertCount(1, $transport->requests, 'Uzun maqola uchun so\'rov ketmasligi kerak');
    }

    #[Test]
    public function a_zero_ratio_turns_the_length_check_off(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $this->translator($transport, ['output_tokens_per_char' => 0.0])
            ->translate($this->requestOfLength(100000, ['uz']));

        $this->assertCount(1, $transport->requests);
    }

    /* ─────────────────────────────────────────────
     * Konfiguratsiya va qo'llab-quvvatlash
     * ───────────────────────────────────────────── */

    #[Test]
    public function it_refuses_to_run_when_disabled_without_sending_a_request(): void
    {
        $transport = new FakeTransport($this->successResponse([]));

        try {
            $this->translator($transport, ['enabled' => false])->translate($this->request(['uz']));
            $this->fail('TranslationException kutilgan edi');
        } catch (TranslationException $e) {
            $this->assertSame('misconfigured', $e->context()['reason']);
        }

        $this->assertCount(0, $transport->requests, 'O\'chirilgan holatda API ga so\'rov yuborilmasligi kerak');
    }

    #[Test]
    public function it_fails_when_no_usable_target_language_remains(): void
    {
        $transport = new FakeTransport($this->successResponse([]));

        $this->expectException(TranslationException::class);

        // 'uzbek' — ISO kod emas, 'supports()' uni rad etadi
        $this->translator($transport)->translate($this->request(['uzbek', '']));
    }

    #[Test]
    public function it_skips_unsupported_codes_but_still_translates_the_rest(): void
    {
        $transport = new FakeTransport($this->successResponse([
            'uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'],
        ]));

        $article = $this->translator($transport)->translate($this->request(['uz', 'not-a-language-code-at-all']));

        $this->assertSame(['uz'], $article->languages());
    }

    #[Test]
    public function supports_validates_codes_and_honours_the_configured_allowlist(): void
    {
        $transport = new FakeTransport($this->successResponse([]));

        $open = $this->translator($transport);
        $this->assertTrue($open->supports('uz'));
        $this->assertTrue($open->supports('UZ'), 'Katta-kichik harfga bog\'liq bo\'lmasligi kerak');
        $this->assertTrue($open->supports('pt-br'));
        $this->assertFalse($open->supports('uzbek'));
        $this->assertFalse($open->supports(''));

        $restricted = $this->translator($transport, ['target_languages' => ['uz', 'ru']]);
        $this->assertTrue($restricted->supports('ru'));
        $this->assertFalse($restricted->supports('es'), 'Oq ro\'yxatda yo\'q til rad etilsin');
    }

    #[Test]
    public function it_reports_token_usage_including_cache_reads(): void
    {
        $transport = new FakeTransport($this->successResponse(
            ['uz' => ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M']],
            usage: [
                'input_tokens' => 400,
                'output_tokens' => 900,
                'cache_read_input_tokens' => 5120,
                'cache_creation_input_tokens' => 0,
            ],
        ));

        $article = $this->translator($transport)->translate($this->request(['uz']));

        $this->assertSame(5120, $article->meta['cache_read_input_tokens']);
        $this->assertSame(900, $article->meta['output_tokens']);
        // input_tokens YOLG'IZ O'ZI butun promptni ko'rsatmaydi — keshdan
        // o'qilgani ham qo'shilishi kerak.
        $this->assertSame(5520, $article->meta['total_input_tokens']);
        $this->assertSame('claude', $article->meta['driver']);
    }
}
