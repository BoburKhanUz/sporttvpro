<?php

namespace Tests\Feature;

use Anthropic\Client as AnthropicClient;
use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\TranslationBatch;
use App\Services\LanguageService;
use App\Services\Translation\BatchTranslationService;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\TranslationWriter;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Uzun maqola uchun bekorga pul ketmasligi — HAQIQIY tarjimon bilan.
 *
 * Soxta tarjimon bu yerda yaramaydi: savol aynan "Claude'ga so'rov ketdimi".
 * Shuning uchun faqat HTTP qatlami soxta va so'rovlar o'sha yerda sanaladi.
 */
class TranslationTooLongTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{responses: list<ResponseInterface>, bodies: list<string>}&ClientInterface */
    private ClientInterface $transport;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();

        foreach (['en', 'uz'] as $i => $code) {
            Language::create(['code' => $code, 'name' => $code, 'status' => true, 'is_default' => $i === 0, 'sort_order' => $i]);
        }

        config([
            'translation.enabled' => true,
            'translation.target_languages' => [],
            'translation.skip_source_language' => false,
            'translation.max_tokens' => 1000,           // 2 til × 0.4 → 1250 belgi
            'translation.output_tokens_per_char' => 0.4,
            'translation.timeout' => null,              // SDK: transporter bilan birga berilmaydi
            'translation.batch.enabled' => false,
            'monitoring.telegram.enabled' => false,
        ]);

        $this->transport = new class implements ClientInterface
        {
            public array $responses = [];

            public array $bodies = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->bodies[] = (string) $request->getBody();

                return array_shift($this->responses) ?? new Response(400, [], '{}');
            }
        };

        $this->app->instance(AnthropicClient::class, new AnthropicClient(
            apiKey: 'sk-ant-test',
            requestOptions: ['transporter' => $this->transport],
        ));
    }

    private function makeImport(int $length, array $overrides = []): NewsImport
    {
        return NewsImport::create(array_merge([
            'source_url' => 'https://example.com/news/'.uniqid(),
            'source_name' => 'Mundo Deportivo',
            'source_title' => 'Live blog',
            'source_content' => str_repeat('a', $length),
            'source_language' => 'en',
            'status' => 'pending',
        ], $overrides));
    }

    /** @return array<string, mixed> */
    private function truncatedMessage(): array
    {
        return [
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-4-8',
            'content' => [['type' => 'text', 'text' => '{"translations":{"en":{"title":"T']],
            'stop_reason' => 'max_tokens', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 1000],
        ];
    }

    private function jsonResponse(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    private function batchBody(string $status): array
    {
        return [
            'id' => 'msgbatch_1', 'type' => 'message_batch', 'processing_status' => $status,
            'request_counts' => ['processing' => 0, 'succeeded' => 0, 'errored' => 0, 'canceled' => 0, 'expired' => 0],
            'created_at' => now()->toIso8601String(), 'expires_at' => now()->addDay()->toIso8601String(),
            'ended_at' => null, 'archived_at' => null, 'cancel_initiated_at' => null,
            'results_url' => 'https://api.anthropic.com/v1/messages/batches/msgbatch_1/results',
        ];
    }

    /** Hech bir avtomatik yo'l `failed` qatorni navbatga qaytarmasligi kerak. */
    private function assertStaysFailed(NewsImport $import, int $requests): void
    {
        $this->travel(3)->hours();

        $this->artisan('imports:reap')->assertSuccessful();
        $this->artisan('news:translate', ['--sync' => true])->assertSuccessful();
        $this->artisan('news:translate', ['--batch' => true])->assertSuccessful();

        $this->assertSame('failed', $import->refresh()->status);
        $this->assertCount($requests, $this->transport->bodies, 'failed qator uchun yana so\'rov ketdi');
    }

    public function test_uzun_maqola_yuborilmaydi_va_failed_bolib_qoladi(): void
    {
        $import = $this->makeImport(5000);

        $this->artisan('news:translate', ['--sync' => true])->assertSuccessful();

        $import->refresh();
        $this->assertSame('failed', $import->status);
        $this->assertStringContainsString('juda uzun', $import->error_message);
        $this->assertStringContainsString('1250', $import->error_message);
        $this->assertSame([], $this->transport->bodies);

        $this->assertStaysFailed($import, 0);
    }

    /** Kutilgan holat: `failed_jobs` va Telegram'ni to'ldirmasligi kerak. */
    public function test_uzun_maqola_jobni_yiqitmaydi(): void
    {
        $job = (new TranslateNewsImportJob($this->makeImport(5000)->id))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        $job->assertNotFailed();
        $job->assertNotReleased();
    }

    public function test_kesilgan_javob_uchun_faqat_bir_marta_tolanadi(): void
    {
        $import = $this->makeImport(500);
        $this->transport->responses = [$this->jsonResponse($this->truncatedMessage())];

        $job = (new TranslateNewsImportJob($import->id))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        $job->assertNotReleased();
        $job->assertFailed();

        // Haqiqiy navbatda fail() shu metodni chaqiradi, soxtasi chaqirmaydi.
        $job->failed($job->job->failedWith);

        $this->assertStringContainsString('max_tokens', $import->refresh()->error_message);
        $this->assertStaysFailed($import, 1);
    }

    public function test_batch_uzun_maqolani_tashlab_qolganini_yuboradi(): void
    {
        $long = $this->makeImport(5000);
        $empty = $this->makeImport(0, ['source_title' => '']);
        $short = $this->makeImport(500);
        $this->transport->responses = [$this->jsonResponse($this->batchBody('in_progress'))];

        $this->artisan('news:translate', ['--batch' => true])->assertSuccessful();

        $this->assertSame('failed', $long->refresh()->status);
        $this->assertStringContainsString('juda uzun', $long->error_message);
        $this->assertSame('failed', $empty->refresh()->status);
        $this->assertSame(1, $empty->retry_count, 'sabab ikki marta yozildi');
        $this->assertSame('processing', $short->refresh()->status);

        $sent = json_decode($this->transport->bodies[0], true)['requests'];
        $this->assertSame([TranslationBatch::customIdFor($short->id)], array_column($sent, 'custom_id'));
    }

    public function test_batch_faqat_uzun_maqola_bolsa_umuman_yuborilmaydi(): void
    {
        $import = $this->makeImport(5000);

        $this->artisan('news:translate', ['--batch' => true])->assertSuccessful();

        $this->assertSame([], $this->transport->bodies);
        $this->assertSame(0, TranslationBatch::count());
        $this->assertStaysFailed($import, 0);
    }

    public function test_batch_natijasi_kesilgan_bolsa_failed_boladi(): void
    {
        $import = $this->makeImport(500, ['status' => 'processing']);
        $customId = TranslationBatch::customIdFor($import->id);
        $record = TranslationBatch::create([
            'external_id' => 'msgbatch_1', 'import_map' => [$customId => $import->id],
            'model' => 'claude-opus-4-8', 'request_count' => 1, 'submitted_at' => now(),
        ]);

        $this->transport->responses = [
            $this->jsonResponse($this->batchBody('ended')),
            new Response(200, ['Content-Type' => 'application/x-jsonl'], json_encode([
                'custom_id' => $customId,
                'result' => ['type' => 'succeeded', 'message' => $this->truncatedMessage()],
            ])."\n"),
        ];

        $stats = app(BatchTranslationService::class)->collect($record);

        $this->assertSame(['succeeded' => 0, 'errored' => 1, 'skipped' => 0], $stats);
        $this->assertStringContainsString('max_tokens', $import->refresh()->error_message);
        $this->assertStaysFailed($import, count($this->transport->bodies));
    }

    /** Chegara yuborilgandan keyin qisqargan bo'lsa ham, puli to'langan natija yozilishi kerak. */
    public function test_batch_natijasi_uzunlikdan_qatiy_nazar_yoziladi(): void
    {
        $import = $this->makeImport(5000, ['status' => 'processing']);
        $customId = TranslationBatch::customIdFor($import->id);
        $record = TranslationBatch::create([
            'external_id' => 'msgbatch_1', 'import_map' => [$customId => $import->id],
            'model' => 'claude-opus-4-8', 'request_count' => 1, 'submitted_at' => now(),
        ]);

        $text = ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'];
        $message = array_merge($this->truncatedMessage(), [
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => json_encode(['translations' => ['en' => $text, 'uz' => $text]])]],
        ]);

        $this->transport->responses = [
            $this->jsonResponse($this->batchBody('ended')),
            new Response(200, ['Content-Type' => 'application/x-jsonl'], json_encode([
                'custom_id' => $customId,
                'result' => ['type' => 'succeeded', 'message' => $message],
            ])."\n"),
        ];

        app(BatchTranslationService::class)->collect($record);

        $this->assertSame('completed', $import->refresh()->status);
    }

    /** Puli to'langan nusxa bor bo'lsa, chegara uni tashlab yubormasligi kerak. */
    public function test_saqlangan_tarjima_uzunlikdan_qatiy_nazar_ishlatiladi(): void
    {
        $import = $this->makeImport(5000);
        $writer = app(TranslationWriter::class);
        $text = ['title' => 'T', 'slug' => 'tt', 'body' => 'B', 'meta_description' => 'M'];

        $writer->rememberTranslation(
            $import,
            $writer->buildRequest($import, app(LanguageService::class)),
            new TranslatedArticle(['en' => $text, 'uz' => $text]),
        );

        $this->artisan('news:translate', ['--sync' => true])->assertSuccessful();

        $this->assertSame('completed', $import->refresh()->status);
        $this->assertSame(1, News::count());
        $this->assertSame([], $this->transport->bodies);
    }
}
