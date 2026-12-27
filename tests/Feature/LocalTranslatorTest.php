<?php

namespace Tests\Feature;

use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\TranslationBatch;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use App\Services\Translation\LocalTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O'z serverimizdagi model: HTTP soxta, qolgan zanjir haqiqiy. */
class LocalTranslatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();

        foreach (['en', 'uz', 'ru'] as $i => $code) {
            Language::create(['code' => $code, 'name' => $code, 'status' => true, 'is_default' => $i === 0, 'sort_order' => $i]);
        }

        config([
            'translation.enabled' => true,
            'translation.driver' => 'local',
            'translation.target_languages' => [],
            'translation.skip_source_language' => false,
            'translation.local.base_url' => 'http://translator.test:8080',
            'translation.local.key' => 'maxfiy',
            'translation.local.max_source_chars' => 8000,
            'translation.local.segment_chars' => 800,
            'monitoring.telegram.enabled' => false,
        ]);
    }

    private function makeImport(array $attrs = [], ?string $createdAt = null): NewsImport
    {
        $import = NewsImport::create(array_merge([
            'source_url' => 'https://example.com/'.Str::random(10),
            'source_name' => 'BBC',
            'source_title' => 'City win',
            'source_content' => "First paragraph.\nSecond paragraph.",
            'source_language' => 'en',
            'status' => 'pending',
        ], $attrs));

        if ($createdAt !== null) {
            DB::table('news_imports')->where('id', $import->id)->update(['created_at' => $createdAt]);
        }

        return $import;
    }

    /** Model o'rniga: "[Uzbek] <matn>" qaytaradi, qator uzilishi saqlanadi. */
    private function fakeModel(): void
    {
        Http::fake(['translator.test:8080/*' => function (Request $request) {
            preg_match('/into (\w+)\..*?\n\n(.*)$/s', $request['messages'][0]['content'], $m);

            return Http::response(['choices' => [[
                'message' => ['content' => implode("\n", array_map(fn ($l) => "[{$m[1]}] {$l}", explode("\n", $m[2])))],
                'finish_reason' => 'stop',
            ]]]);
        }]);
    }

    private function request(string $content = 'Matn.', array $languages = ['uz']): TranslationRequest
    {
        return new TranslationRequest('City win', $content, 'en', $languages);
    }

    public function test_import_lokal_model_bilan_saytga_chiqadi(): void
    {
        $this->fakeModel();
        $import = $this->makeImport();

        $this->artisan('news:translate', ['--import' => $import->id, '--sync' => true])->assertSuccessful();

        $this->assertSame('completed', $import->fresh()->status);
        $translations = News::with('translations.language')->sole()->translations->keyBy('language.code');

        // Manba tili yo'q: model qayta yozmaydi, birovning matni aynan chiqardi.
        $this->assertSame(['ru', 'uz'], $translations->keys()->sort()->values()->all());
        $this->assertSame('[Uzbek] City win', $translations['uz']->title);
        $this->assertSame("<p>[Uzbek] First paragraph.</p>\n<p>[Uzbek] Second paragraph.</p>", $translations['uz']->content);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer maxfiy')
            && $r->url() === 'http://translator.test:8080/v1/chat/completions');
    }

    public function test_uzilgan_tarjima_qolgan_joyidan_davom_etadi(): void
    {
        $content = str_repeat('a', 700)."\n".str_repeat('b', 700)."\n".str_repeat('c', 700);
        $ok = Http::response(['choices' => [['message' => ['content' => 'Tarjima'], 'finish_reason' => 'stop']]]);
        Http::fake(['*' => Http::sequence([$ok, $ok, Http::response('', 503), $ok, $ok])]);
        $translator = app(Translator::class);

        try {
            $translator->translate($this->request($content));
            $this->fail('503 da xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertTrue($e->isRetryable());
        }

        $this->assertSame("Tarjima\nTarjima\nTarjima", $translator->translate($this->request($content))->forLanguage('uz')['body']);
        Http::assertSentCount(5); // 4 bo'lak + bitta 503; tayyor bo'laklar qayta so'ralmadi
    }

    public function test_uzun_abzas_gap_chegarasida_bolinadi(): void
    {
        $this->fakeModel();
        // Gaplar har xil: bir xil bo'laklar keshdan olinadi va so'rov ketmaydi.
        $sentences = array_map(fn (string $letter): string => str_repeat($letter, 299).'.', ['a', 'b', 'c', 'd', 'e']);

        app(Translator::class)->translate($this->request(implode(' ', $sentences)));

        $sizes = Http::recorded()->map(fn ($pair) => mb_strlen(Str::after($pair[0]['messages'][0]['content'], "\n\n")))->all();
        $this->assertSame([8, 601, 601, 300], $sizes);
    }

    /** Haqiqiy maqolada "1 p.m. ET on Sunday" ikki abzasga bo'linib chiqqan edi. */
    public function test_qisqartmada_bolinmaydi(): void
    {
        $this->fakeModel();
        $tail = 'Kick-off is at 1 p.m. ET on Sunday, Jan. 3 in Tampa.';

        app(Translator::class)->translate($this->request(str_repeat('a', 760).'. '.$tail));

        $sent = Http::recorded()->map(fn ($pair) => Str::after($pair[0]['messages'][0]['content'], "\n\n"))->all();
        $this->assertSame($tail, end($sent));
    }

    #[DataProvider('failures')]
    public function test_server_xatolari(array $response, string $reason, bool $retryable): void
    {
        Http::fake(['*' => Http::response(...$response)]);

        try {
            app(Translator::class)->translate($this->request());
            $this->fail('Xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertSame([$reason, $retryable], [$e->context()['reason'], $e->isRetryable()]);
        }
    }

    public static function failures(): array
    {
        $body = fn (string $text, string $finish) => ['choices' => [['message' => ['content' => $text], 'finish_reason' => $finish]]];

        return [
            'yuklanmoqda' => [['', 503], 'server_error', true],
            'kalit' => [['', 401], 'authentication', false],
            "noto'g'ri so'rov" => [['', 400], 'bad_request', false],
            'takrorga tushgan' => [[$body('gol gol gol', 'length'), 200], 'truncated', false],
            "bo'sh javob" => [[$body('  ', 'stop'), 200], 'truncated', false],
        ];
    }

    public function test_ulanib_bolmasa_qayta_uriniladi(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            app(Translator::class)->translate($this->request());
            $this->fail('Xato otilishi kerak edi.');
        } catch (TranslationException $e) {
            $this->assertSame(['connection', true], [$e->context()['reason'], $e->isRetryable()]);
        }
    }

    public function test_manba_tili_va_nomalum_til_rad_etiladi(): void
    {
        Http::fake();

        foreach ([['uz', 'en'], ['uz', 'xx'], []] as $languages) {
            try {
                app(Translator::class)->translate($this->request(languages: $languages));
                $this->fail('Xato otilishi kerak edi.');
            } catch (TranslationException $e) {
                $this->assertSame('misconfigured', $e->context()['reason']);
            }
        }

        Http::assertNothingSent();
    }

    public function test_juda_uzun_maqola_yuborilmaydi(): void
    {
        Http::fake();
        $import = $this->makeImport(['source_content' => str_repeat('a', 8001)]);

        $this->artisan('news:translate', ['--import' => $import->id, '--sync' => true]);

        $this->assertSame('failed', $import->fresh()->status);
        $this->assertStringContainsString('juda uzun', $import->fresh()->error_message);
        $this->assertDatabaseCount('failed_jobs', 0);
        Http::assertNothingSent();
    }

    public function test_job_alohida_navbatda_va_uzun_vaqt_bilan(): void
    {
        $local = new TranslateNewsImportJob(1);
        $this->assertSame(['translation', 7200], [$local->connection, $local->timeout]);
        $this->assertGreaterThan($local->timeout, config('queue.connections.translation.retry_after'));

        config(['translation.driver' => 'claude']);
        $claude = new TranslateNewsImportJob(1);
        $this->assertSame([null, 180], [$claude->connection, $claude->timeout]);
    }

    public function test_eng_yangi_maqola_olinadi_va_navbat_sayoz_qoladi(): void
    {
        config(['translation.local.queue_depth' => 2]);
        Queue::fake();
        $stale = $this->makeImport(createdAt: now()->subHours(25)->toDateTimeString());
        $old = $this->makeImport(createdAt: now()->subHours(5)->toDateTimeString());
        $mid = $this->makeImport(createdAt: now()->subHours(2)->toDateTimeString());
        $new = $this->makeImport(createdAt: now()->subHour()->toDateTimeString());

        $this->artisan('news:translate')->assertSuccessful();
        $this->artisan('news:translate')->assertSuccessful(); // navbat to'la — qo'shilmaydi

        $this->assertSame([$new->id, $mid->id], Queue::pushed(TranslateNewsImportJob::class)->pluck('importId')->all());
        $this->assertSame(['pending', 'pending'], [$stale->fresh()->status, $old->fresh()->status]);
    }

    public function test_eskirgan_maqola_navbat_bosh_bolsa_ham_olinmaydi(): void
    {
        Queue::fake();
        $this->makeImport(createdAt: now()->subHours(25)->toDateTimeString());
        $fresh = $this->makeImport(createdAt: now()->subHours(23)->toDateTimeString());

        $this->artisan('news:translate')->assertSuccessful();

        $this->assertSame([$fresh->id], Queue::pushed(TranslateNewsImportJob::class)->pluck('importId')->all());
    }

    public function test_batch_lokal_rejimda_claudega_ketmaydi(): void
    {
        Queue::fake();
        Http::fake();
        $import = $this->makeImport();

        $this->artisan('news:translate', ['--batch' => true])->assertFailed();
        $this->assertSame('pending', $import->fresh()->status);

        config(['translation.batch.enabled' => true]);
        $this->artisan('news:translate')->assertSuccessful();
        Queue::assertPushed(TranslateNewsImportJob::class, 1);
        $this->assertDatabaseCount('translation_batches', 0);
    }

    public function test_nomalum_driver_claudega_tushmaydi(): void
    {
        config(['translation.driver' => 'lokal']);

        $this->expectException(InvalidArgumentException::class);
        app(Translator::class);
    }

    public function test_driver_tanlovi(): void
    {
        $this->assertInstanceOf(LocalTranslator::class, app(Translator::class));

        config(['translation.driver' => 'claude']);
        $this->assertSame('claude', app(Translator::class)->name());
    }

    public function test_reaper_ishlayotgan_lokal_maqolaga_tegmaydi(): void
    {
        $working = $this->makeImport(['status' => 'processing']);
        $stuck = $this->makeImport(['status' => 'processing']);
        DB::table('news_imports')->where('id', $working->id)->update(['updated_at' => now()->subMinutes(120)]);
        DB::table('news_imports')->where('id', $stuck->id)->update(['updated_at' => now()->subMinutes(151)]);

        $this->artisan('imports:reap')->assertSuccessful();

        $this->assertSame(['processing', 'pending'], [$working->fresh()->status, $stuck->fresh()->status]);
    }

    /** Qaytarilsa o'sha maqola uchun Claude'ga ikkinchi marta to'lanardi. */
    public function test_reaper_batch_kutayotgan_maqolaga_tegmaydi(): void
    {
        config(['translation.driver' => 'claude']);
        [$waiting, $expired, $done] = [1, 2, 3];
        $imports = [];

        foreach ([$waiting => ['pending', now()->addDay()], $expired => ['pending', now()->subDay()], $done => ['completed', now()->addDay()]] as $i => [$status, $expires]) {
            $imports[$i] = $this->makeImport(['status' => 'processing']);
            TranslationBatch::create([
                'external_id' => "msgbatch_{$i}", 'status' => $status, 'model' => 'x', 'expires_at' => $expires,
                'import_map' => [TranslationBatch::customIdFor($imports[$i]->id) => $imports[$i]->id],
            ]);
        }

        DB::table('news_imports')->update(['updated_at' => now()->subHours(3)]);
        $this->artisan('imports:reap')->assertSuccessful();

        $this->assertSame(['processing', 'pending', 'pending'], array_map(fn ($i) => $i->fresh()->status, array_values($imports)));
    }
}
