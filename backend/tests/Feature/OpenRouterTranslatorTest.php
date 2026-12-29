<?php

namespace Tests\Feature;

use Anthropic\Client as AnthropicClient;
use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\NewsImport;
use App\Models\NewsTranslation;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use App\Services\Translation\TranslationSetup;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/** Avval bepul model, ishlamasa arzoni — va kunlik chegaradan ortiq pul ketmasin. */
class OpenRouterTranslatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'translation.enabled' => true,
            'translation.driver' => 'openrouter',
            'translation.openrouter.models' => ['bepul:free', 'arzon'],
        ]);
    }

    /** Uchala xizmat bitta zanjirda: bepul → Gemini → o'z kalitimizdagi Haiku. */
    public function test_zanjir_gemini_va_oz_claude_kalitiga_otadi(): void
    {
        config(['translation.openrouter.models' => ['bepul:free', 'gemini:gemini-4-hydrogen', 'gemini:gemini-helium', 'claude:claude-haiku-5-5'], 'translation.timeout' => null]);
        $sent = $this->fakeClaude();
        Http::fake([
            'openrouter.ai/*' => Http::response(['error' => ['message' => 'limit']], 429),
            // Haqiqiy javob shakli: ro'yxat ichida va 401 emas, 400.
            'generativelanguage.googleapis.com/*' => Http::response([['error' => ['code' => 400, 'message' => 'Please pass a valid API key']]], 400),
        ]);

        $this->assertSame('Matn uz', $this->translate()->forLanguage('uz')['body']);

        // Kaliti rad etilgan Gemini'ning ikkinchi modeli so'ralmaydi, Claude esa ishlaydi.
        $this->assertSame(['bepul:free', 'gemini-4-hydrogen'], $this->askedModels());
        $this->assertSame(['claude-haiku-5-5'], $sent->getArrayCopy());
    }

    public function test_gemini_oz_manzili_kaliti_va_formati_bilan_chaqiriladi(): void
    {
        config(['translation.openrouter.models' => ['gemini:gemini-4-hydrogen']]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(self::answer())]);

        $this->assertSame('gemini', $this->translate()->meta['driver']);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer soxta-gemini')
            && $r['reasoning_effort'] === 'low'
            && ! isset($r['provider']) && ! isset($r['reasoning']));
    }

    public function test_gemini_xatosi_xom_json_emas_oqiladigan_matn(): void
    {
        config(['translation.openrouter.models' => ['gemini:gemini-4-hydrogen']]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([['error' => ['code' => 429, 'message' => 'Quota exceeded']]], 429)]);

        $this->expectExceptionMessage('gemini:gemini-4-hydrogen: 429 — Quota exceeded');
        $this->translate();
    }

    public function test_kaliti_yoq_xizmat_otkazib_yuboriladi(): void
    {
        config(['services.openrouter.key' => '', 'translation.openrouter.models' => ['bepul:free', 'gemini:gemini-4-hydrogen']]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(self::answer())]);

        $this->translate();
        $this->assertSame(['gemini-4-hydrogen'], $this->askedModels());
        $this->assertNull(TranslationSetup::missing());

        config(['services.gemini.key' => '']);
        $this->assertSame('OPENROUTER_API_KEY', TranslationSetup::missing());
    }

    /** Claude SDK Http::fake dan o'tmaydi, shuning uchun soxta transport; so'ralgan modellarni qaytaradi. */
    private function fakeClaude(): \ArrayObject
    {
        $sent = new \ArrayObject;
        $transport = new class($sent, self::answer()['choices'][0]['message']['content']) implements ClientInterface
        {
            public function __construct(private \ArrayObject $sent, private string $text) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->sent[] = json_decode((string) $request->getBody(), true)['model'];

                return new Response(200, ['content-type' => 'application/json'], (string) json_encode([
                    'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
                    'content' => [['type' => 'text', 'text' => $this->text]], 'stop_reason' => 'end_turn', 'stop_sequence' => null,
                    'usage' => ['input_tokens' => 7, 'output_tokens' => 9, 'cache_creation_input_tokens' => 5000, 'cache_read_input_tokens' => 0],
                ]));
            }
        };
        $this->app->bind(AnthropicClient::class, fn () => new AnthropicClient(apiKey: 'soxta', requestOptions: ['transporter' => $transport]));

        return $sent;
    }

    /** @param list<string> $languages */
    private static function answer(array $languages = ['uz', 'ru'], string $finish = 'stop', string $wrap = '%s'): array
    {
        $translations = [];
        foreach ($languages as $code) {
            $translations[$code] = ['title' => "Sarlavha {$code}", 'slug' => "sarlavha-{$code}", 'body' => "Matn {$code}", 'meta_description' => 'Tavsif'];
        }

        return [
            'model' => 'javob-bergan-model',
            'choices' => [['finish_reason' => $finish, 'message' => ['content' => sprintf($wrap, json_encode(['translations' => $translations]))]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 200, 'cost' => 0.0021],
        ];
    }

    private function translate(): TranslatedArticle
    {
        return app(Translator::class)->translate(new TranslationRequest(
            sourceTitle: 'Arsenal win', sourceContent: 'Arsenal beat Chelsea 2-1.', sourceLanguage: 'en', targetLanguages: ['uz', 'ru'],
        ));
    }

    /** @return list<string> */
    private function askedModels(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0]['model'])->all();
    }

    public function test_bepul_model_ishlasa_pullik_chaqirilmaydi(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(self::answer(wrap: "```json\n%s\n```"))]);

        $article = $this->translate();

        $this->assertSame(['bepul:free'], $this->askedModels());
        $this->assertSame('Matn uz', $article->forLanguage('uz')['body']);
        $this->assertSame(0.0021, $article->meta['cost_usd']);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer soxta-kalit')
            && $r['provider']['require_parameters'] === true
            && $r['provider']['max_price'] === ['prompt' => 0.5, 'completion' => 1.5]
            && $r['reasoning'] === ['effort' => 'low']
            && $r['response_format']['json_schema']['schema']['properties']['translations']['required'] === ['uz', 'ru']);
    }

    #[DataProvider('brokenAnswers')]
    public function test_bepul_model_ishlamasa_keyingisiga_otadi(array $body, int $status): void
    {
        Http::fakeSequence('openrouter.ai/*')->push($body, $status)->push(self::answer());

        $this->assertSame('Matn ru', $this->translate()->forLanguage('ru')['body']);
        $this->assertSame(['bepul:free', 'arzon'], $this->askedModels());
    }

    public static function brokenAnswers(): array
    {
        return [
            'limit' => [['error' => ['message' => 'free-models-per-day']], 429],
            'model olib tashlangan' => [['error' => ['message' => 'No endpoints found']], 404],
            '200 ichida xato' => [['error' => ['code' => 502, 'message' => 'Provider error']], 200],
            'til yetishmaydi' => [self::answer(['uz']), 200],
            'kesilgan' => [self::answer(finish: 'length'), 200],
            'json emas' => [self::answer(wrap: 'Mana tarjima: %s'), 200],
        ];
    }

    public function test_kalit_notogri_bolsa_qolgan_modellar_soralmaydi(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'No auth']], 401)]);

        try {
            $this->translate();
            $this->fail('Xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertStringContainsString('OPENROUTER_API_KEY', $e->getMessage());
        }
        $this->assertSame(['bepul:free'], $this->askedModels());
    }

    public function test_hamma_model_band_bolsa_keyinroq_qayta_uriniladi(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'busy']], 429, ['Retry-After' => '42'])]);

        try {
            $this->translate();
            $this->fail('Xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertTrue($e->isRetryable());
            $this->assertSame(42, $e->retryAfter());
        }
        $this->assertSame(['bepul:free', 'arzon'], $this->askedModels());
    }

    /** Provayder yiqilganini "buzuq JSON" deb o'qisak, maqola qayta urinilmay yo'qolardi. */
    #[DataProvider('errorsInside200')]
    public function test_200_ichidagi_xato_vaqtinchalik_deb_taniladi(array $body): void
    {
        Http::fake(['openrouter.ai/*' => Http::response($body)]);

        try {
            $this->translate();
            $this->fail('Xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertTrue($e->isRetryable());
            $this->assertStringContainsString('Provider error', $e->getMessage());
        }
    }

    public static function errorsInside200(): array
    {
        $error = ['code' => 502, 'message' => 'Provider error'];

        return ['ildizda' => [['error' => $error]], 'choices ichida' => [['choices' => [['error' => $error]]]]];
    }

    /** Job retry_after dan uzoq ishlasa, ikkinchi worker ham boshlab ikki marta pul to'lanadi. */
    public function test_vaqt_chegaralari_bir_biriga_sigadi(): void
    {
        $timeout = (new TranslateNewsImportJob(1))->timeout;

        $this->assertGreaterThan(config('translation.openrouter.total_timeout'), $timeout);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $timeout);
        $this->assertLessThan(config('queue.connections.redis.retry_after'), $timeout);
    }

    public function test_sukut_model_arzon(): void
    {
        $this->assertSame('claude-haiku-5-5', (require config_path('translation.php'))['model']);
    }

    private function import(string $title, string $status = 'pending'): NewsImport
    {
        return NewsImport::create(['source_url' => 'https://example.com/'.$title, 'source_name' => 'BBC', 'source_title' => $title,
            'source_content' => 'Matn', 'source_language' => 'en', 'status' => $status]);
    }

    public function test_kunlik_chegara_job_ichida_ham_ushlaydi(): void
    {
        foreach (['uz', 'ru'] as $i => $code) {
            Language::create(['code' => $code, 'name' => $code, 'direction' => 'ltr', 'status' => true, 'is_default' => $i === 0, 'sort_order' => $i]);
        }
        Http::fake(['openrouter.ai/*' => Http::response(self::answer())]);
        config(['translation.daily_limit' => 1]);
        [$first, $second] = [$this->import('bir'), $this->import('ikki')];

        TranslateNewsImportJob::dispatchSync($first->id);
        TranslateNewsImportJob::dispatchSync($second->id);

        $this->assertSame(['completed', 'pending'], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertSame(2, NewsTranslation::count());
        Http::assertSentCount(1);

        $this->travel(1)->days();
        TranslateNewsImportJob::dispatchSync($second->id);
        $this->assertSame('completed', $second->fresh()->status);
    }

    public function test_cron_chegarani_kun_boyi_taqsimlaydi_va_yangisini_oladi(): void
    {
        Queue::fake();
        config(['translation.daily_limit' => 24]);
        $this->travelTo(now()->startOfDay()->addHours(1));
        $this->import('kecha', 'completed')->forceFill(['updated_at' => now()->subDay()])->saveQuietly();
        $old = $this->import('eski');
        $old->forceFill(['created_at' => now()->subHours(5)])->saveQuietly();
        [$a, $b] = [$this->import('yangi1'), $this->import('yangi2')];

        $this->artisan('news:translate')->assertSuccessful();

        // Soat 01:00 — 24 tadan 2 tasi ochilgan
        $this->assertEqualsCanonicalizing([$a->id, $b->id], Queue::pushed(TranslateNewsImportJob::class)->pluck('importId')->all());

        $a->update(['status' => 'completed']);
        $b->update(['status' => 'completed']);
        $this->artisan('news:translate')->expectsOutputToContain('2/24')->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('news:translate')->assertSuccessful();
        Queue::assertPushed(TranslateNewsImportJob::class, 3);
    }

    public function test_batch_openrouterda_rad_etiladi(): void
    {
        $this->import('bir');

        $this->artisan('news:translate --batch')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_solishtirish_buyrugi_hamma_kalitni_sinaydi_va_bazaga_yozmaydi(): void
    {
        $import = $this->import('bir');
        File::shouldReceive('put')->once()->withArgs(fn ($path, $text) => str_contains($text, 'Matn ru') && str_contains($text, 'XATO'));
        Http::fakeSequence('openrouter.ai/*')->push(['error' => ['message' => 'band']], 429)->push(self::answer());
        // Claude SDK Http::fake dan o'tmaydi: kalitsiz qoldirib, faqat tanlanishini tekshiramiz.
        config(['services.anthropic.key' => '']);

        $this->artisan('translation:compare --lang=uz,ru')
            ->expectsOutputToContain('bepul:free')->expectsOutputToContain('$0.00210')
            ->assertSuccessful();

        $this->assertSame('pending', $import->fresh()->status);
        $this->assertSame(0, NewsTranslation::count());
    }

    /** Bepul limit tugasa sinov to'xtaydi, ertasi kuni esa tayyorlariga qayta pul ketmaydi. */
    public function test_kop_maqolali_sinov_toxtab_davom_etadi(): void
    {
        Storage::fake();
        config(['services.anthropic.key' => '']);
        $ids = [];
        foreach (range(1, 6) as $n) {
            $ids[] = $this->import("maqola{$n}")->id;
        }
        NewsImport::query()->update(['source_content' => 'Arsenal won 2-1.']);
        $good = self::answer();
        $good['choices'][0]['message']['content'] = str_replace('Matn ru', 'Арсенал победил 2:1', json_encode(
            json_decode($good['choices'][0]['message']['content']), JSON_UNESCAPED_UNICODE));
        $busy = ['error' => ['message' => 'free-models-per-day']];
        $report = '';
        File::shouldReceive('put')->twice()->andReturnUsing(function ($path, $text) use (&$report) {
            $report = $text;

            return true;
        });
        Http::fakeSequence('openrouter.ai/*')->push($good)->push($good)
            ->push($busy, 429)->push($busy, 429)->push($busy, 429)
            ->push($good)->push($good)->push($good)->push($good);
        $command = 'translation:compare --count=6 --lang=uz,ru --models=bepul:free';

        $this->artisan($command)->expectsOutputToContain('qayta bering')->assertSuccessful();
        Http::assertSentCount(5);
        $this->assertStringContainsString('| 2/6 | rate_limited: 3 (to\'xtatildi) |', $report);

        $this->import('keyin-kelgan');
        $this->artisan($command)->assertSuccessful();

        Http::assertSentCount(9);
        // Uzbekcha matnda 2-1 yo'q (6 ta), ruschada 2:1 bor; sarlavhasi lotincha bo'lsa ham matni kirill.
        $this->assertStringContainsString('| 6/6 | 0 | 0 s | $0.0126 | 6/12 | 0/12 |', $report);
        $this->assertSame(5, substr_count($report, '# Maqola #'));
        $this->assertSame(0, NewsTranslation::count());
    }

    /** O'z kalitidagi Haiku OpenRouter'siz solishtiriladi. */
    public function test_solishtirishda_togridan_togri_claude_ham_bor(): void
    {
        $this->import('bir');
        File::shouldReceive('put')->once();
        config(['services.openrouter.key' => '', 'services.gemini.key' => '']);
        $sent = $this->fakeClaude();
        config(['translation.timeout' => null]);

        $this->artisan('translation:compare --lang=uz,ru')->expectsOutputToContain('kirish 5007 / chiqish 9 token')->assertSuccessful();

        $this->assertSame(['claude-haiku-5-5'], $sent->getArrayCopy());
        Http::assertNothingSent();
    }
}
