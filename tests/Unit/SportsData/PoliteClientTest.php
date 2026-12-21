<?php

namespace Tests\Unit\SportsData;

use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\RateLimitedException;
use App\Services\SportsData\Support\PoliteClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PoliteClient — "xatoni yutmaslik" va'dasining asosiy tekshiruvi.
 *
 * Bu klassning eng muhim vazifasi — NOSOZLIKNI KO'RINADIGAN QILISH.
 * Avvalgi pipeline aynan shu tekshiruvlar bo'lmagani uchun jimgina o'lgan edi:
 * TheSportsDB 200 OK bilan JSON emas, oddiy matn qaytarardi, kod esa uni
 * bo'sh massiv deb qabul qilib davom etardi.
 */
class PoliteClientTest extends TestCase
{
    /** TheSportsDB jonli javobi — aynan shu matn pipeline'ni o'ldirgan edi. */
    private const DEAD_KEY_BODY = "The old '3' Free Sports API key is permanently disabled. Please visit TheSportsDB.com for more information.";

    protected function setUp(): void
    {
        parent::setUp();

        // Log'ni ushlab turamiz: har bir nosozlik Log'ga tushishi KERAK,
        // lekin test chiqishini ifloslantirmasin
        Log::spy();

        // DIQQAT: retry testlari aks holda haqiqatan 1 + 4 + 9 sekund kutadi
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    /* ─────────────────────────────────────────────────────
     * 1. JSON bo'lmagan javob — ENG MUHIM TEKSHIRUV
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function json_bolmagan_200_javob_provider_exception_otadi(): void
    {
        // 200 OK, lekin tanasi JSON emas — aynan TheSportsDB stsenariysi
        Http::fake(['*' => Http::response(self::DEAD_KEY_BODY, 200)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 3);

        try {
            $client->get('https://www.thesportsdb.com/api/v1/json/3/lookuptable.php', ['l' => '4328']);
            $this->fail('ProviderException kutilgan edi — xato JIMGINA yutilmasligi kerak');
        } catch (ProviderException $e) {
            $context = $e->context();

            $this->assertSame('not_json', $context['reason'] ?? null);
            $this->assertSame(200, $context['status'] ?? null);
            $this->assertStringContainsString('permanently disabled', (string) ($context['snippet'] ?? ''));
            $this->assertStringContainsString('JSON emas', $e->getMessage());
        }

        // Qayta so'rasak ham javob o'zgarmaydi — retry BEKORGA bo'lardi
        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'not_json'
        );
    }

    #[Test]
    public function html_sahifa_json_orniga_kelsa_ham_exception_otiladi(): void
    {
        // Manba "maintenance" sahifasini 200 bilan qaytargan holat
        Http::fake(['*' => Http::response('<!doctype html><html><body>Service unavailable</body></html>', 200)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 0);

        $this->expectException(ProviderException::class);

        $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');
    }

    #[Test]
    public function kutilgan_html_orniga_teglarsiz_matn_kelsa_exception_otiladi(): void
    {
        Http::fake(['*' => Http::response('Wikipedia is down', 200)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 0);

        try {
            $client->getHtml('https://en.wikipedia.org/wiki/2026-27_Uzbekistan_Super_League');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('not_html', $e->context()['reason'] ?? null);
        }
    }

    /* ─────────────────────────────────────────────────────
     * 2. Bo'sh javob CACHE QILINMAYDI
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function bosh_massiv_javob_cachelanmaydi(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([], 200)
                ->push([], 200)
                ->push(['events' => [['id' => '704946']]], 200),
        ]);

        $client = new PoliteClient(perMinute: 60, defaultTtl: 3600);
        $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard';

        $this->assertSame([], $client->get($url));
        $this->assertSame([], $client->get($url));

        // Agar bo'sh javob cache'lansa, xato holat TTL (1 soat) davomida
        // "haqiqat" bo'lib qotib qoladi — shuning uchun HAR SAFAR qayta so'raladi
        // va manba tuzalgan zahoti haqiqiy ma'lumot keladi
        $this->assertSame('704946', $client->get($url)['events'][0]['id']);

        Http::assertSentCount(3);

        Log::shouldHaveReceived('warning')->twice()->withArgs(
            fn (string $message, array $context) => str_contains($message, 'bo\'sh massiv')
        );
    }

    #[Test]
    public function bosh_json_null_javob_cachelanmaydi(): void
    {
        // ESPN ba'zan to'g'ridan-to'g'ri "null" qaytaradi
        Http::fake(['*' => Http::response('null', 200)]);

        $client = new PoliteClient(perMinute: 60, defaultTtl: 3600);
        $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/standings';

        $this->assertSame([], $client->get($url));
        $this->assertSame([], $client->get($url));

        Http::assertSentCount(2);
    }

    #[Test]
    public function butunlay_bosh_tana_xato_hisoblanadi_va_retry_qilinadi(): void
    {
        // '' — bu "ma'lumot yo'q" emas, bu "javob buzilgan": vaqtinchalik
        // bo'lishi mumkin, shuning uchun qayta urinamiz
        Http::fake(['*' => Http::response('', 200)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 2);

        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('empty_body', $e->context()['reason'] ?? null);
        }

        Http::assertSentCount(3); // 1 ta asl + 2 ta qayta urinish
    }

    /* ─────────────────────────────────────────────────────
     * 3. Mazmunli javob CACHE QILINADI
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function mazmunli_javob_cachelanadi(): void
    {
        Http::fake(['*' => Http::response(['events' => [['id' => '704946']]], 200)]);

        $client = new PoliteClient(perMinute: 60, defaultTtl: 900);
        $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard';

        $first = $client->get($url, ['dates' => '20261226']);
        $second = $client->get($url, ['dates' => '20261226']);

        $this->assertSame($first, $second);
        $this->assertSame('704946', $first['events'][0]['id']);

        // Ikkinchi marta tarmoqqa chiqilmadi
        Http::assertSentCount(1);
    }

    #[Test]
    public function query_tartibi_cache_kalitini_ozgartirmaydi(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $client = new PoliteClient(perMinute: 60);
        $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard';

        $client->get($url, ['dates' => '20261226', 'limit' => 100]);
        $client->get($url, ['limit' => 100, 'dates' => '20261226']);

        Http::assertSentCount(1);
    }

    #[Test]
    public function forget_cacheni_tozalaydi(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $client = new PoliteClient(perMinute: 60);
        $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard';

        $client->get($url);
        $client->forget($url);
        $client->get($url);

        Http::assertSentCount(2);
    }

    /* ─────────────────────────────────────────────────────
     * 4. Retry siyosati: 5xx — ha, 4xx — yo'q
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function server_xatosida_5xx_qayta_urinadi(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('Internal Server Error', 500)
                ->push('Bad Gateway', 502)
                ->push(['ok' => true], 200),
        ]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 3);

        $result = $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');

        $this->assertSame(['ok' => true], $result);
        Http::assertSentCount(3);

        // Eksponensial backoff: 1s, keyin 4s
        Sleep::assertSleptTimes(2);
    }

    #[Test]
    public function urinishlar_tugasa_5xx_ham_exception_bilan_yakunlanadi(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 2);

        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('http_error', $e->context()['reason'] ?? null);
            $this->assertSame(500, $e->context()['status'] ?? null);
            $this->assertSame(3, $e->context()['attempt'] ?? null);
            $this->assertSame(3, $e->context()['max_attempts'] ?? null);
        }

        Http::assertSentCount(3);
    }

    #[Test]
    public function mijoz_xatosida_4xx_qayta_urinilmaydi(): void
    {
        // 404/401 ni qayta so'rash ma'nosiz — javob o'zgarmaydi
        Http::fake(['*' => Http::response('Not Found', 404)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 3);

        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/xxx.9/scoreboard');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('http_error', $e->context()['reason'] ?? null);
            $this->assertSame(404, $e->context()['status'] ?? null);
            $this->assertFalse($e->isRetryable());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    #[Test]
    public function tarmoq_uzilishida_qayta_urinadi(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $client = new PoliteClient(perMinute: 60, maxRetries: 1);

        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('network', $e->context()['reason'] ?? null);
        }

        Sleep::assertSleptTimes(1);
    }

    /* ─────────────────────────────────────────────────────
     * 5. User-Agent
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function user_agent_sarlavhasi_sporttv_pro_1_0(): void
    {
        /*
         * DIQQAT — BU QIYMATNI O'ZGARTIRMANG.
         * ESPN'ning WAF'i User-Agent ichidagi qavs + URL ni ko'rib bloklaydi
         * (jonli tekshirilgan 2026-12-21):
         *   'SportTV.pro/1.0 (+https://sporttv.pro)'  → HTTP 403
         *   'SportTV.pro/1.0'                         → HTTP 200
         * Ya'ni odatdagi "aloqa havolasini qo'shish" konvensiyasi aynan
         * bot-detektorni ishga tushiradi.
         */
        $this->assertSame('SportTV.pro/1.0', PoliteClient::USER_AGENT);
        $this->assertStringNotContainsString('(', PoliteClient::USER_AGENT);
        $this->assertStringNotContainsString('http', PoliteClient::USER_AGENT);

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        (new PoliteClient(perMinute: 60))
            ->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');

        Http::assertSent(function ($request) {
            return $request->header('User-Agent') === [PoliteClient::USER_AGENT]
                && $request->header('Accept') === ['application/json'];
        });
    }

    #[Test]
    public function user_agent_sozlama_orqali_almashtirilishi_mumkin(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        (new PoliteClient(perMinute: 60, userAgent: 'SportTV.pro/2.0'))
            ->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');

        Http::assertSent(fn ($request) => $request->header('User-Agent') === ['SportTV.pro/2.0']);
    }

    /* ─────────────────────────────────────────────────────
     * 6. So'rov chegarasi
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function ichki_chegara_oshsa_rate_limited_exception_otiladi(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        // Daqiqasiga atigi 1 ta so'rov
        $client = new PoliteClient(perMinute: 1, maxRetries: 3);

        $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');

        // Bir xil HOST, boshqa URL — cache yordam bermaydi, chegara ishlaydi
        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/esp.1/scoreboard');
            $this->fail('RateLimitedException kutilgan edi');
        } catch (RateLimitedException $e) {
            $this->assertSame('local_rate_limit', $e->context()['reason'] ?? null);
            $this->assertSame('site.api.espn.com', $e->context()['host'] ?? null);
            $this->assertTrue($e->isRetryable());
            $this->assertNotNull($e->retryAfter());
        }

        // Ikkinchi so'rov tarmoqqa UMUMAN chiqmadi
        Http::assertSentCount(1);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'local_rate_limit'
                && ($context['per_minute'] ?? null) === 1
        );
    }

    #[Test]
    public function manba_429_qaytarsa_retry_after_hurmat_qilinadi(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('Too Many Requests', 429, ['Retry-After' => '2'])
                ->push(['ok' => true], 200),
        ]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 1);

        $result = $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');

        $this->assertSame(['ok' => true], $result);
        Http::assertSentCount(2);

        // Backoff (1s) emas, aynan Retry-After (2s) kutilgan
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'remote_rate_limit'
                && ($context['wait_seconds'] ?? null) === 2
        );
    }

    #[Test]
    public function urinishlar_tugasa_429_rate_limited_exception_bilan_yakunlanadi(): void
    {
        Http::fake(['*' => Http::response('Too Many Requests', 429)]);

        $client = new PoliteClient(perMinute: 60, maxRetries: 0);

        try {
            $client->get('https://site.api.espn.com/apis/site/v2/sports/soccer/eng.1/scoreboard');
            $this->fail('RateLimitedException kutilgan edi');
        } catch (RateLimitedException $e) {
            $this->assertSame('remote_rate_limit', $e->context()['reason'] ?? null);
            $this->assertSame(429, $e->context()['status'] ?? null);
        }

        Http::assertSentCount(1);
    }
}
