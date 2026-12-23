<?php

namespace App\Services\SportsData\Support;

use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\RateLimitedException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Tashqi sport manbalariga MADANIY murojaat qiluvchi HTTP klient.
 *
 * "Madaniy" degani:
 *   1. Har bir host uchun alohida so'rov chegarasi — manbani bombardimon qilmaymiz.
 *   2. O'zini tanitadigan User-Agent — kim so'rayotgani aniq ko'rinadi.
 *   3. Eksponensial backoff — manba qiynalayotgan bo'lsa, bosim oshirmaymiz.
 *   4. Cache — bir xil ma'lumotni qayta-qayta so'ramaymiz.
 *
 * ENG MUHIM QOIDA — BU KLASS XATONI HECH QACHON YUTMAYDI.
 * Loyihada "catch { return []; }" naqshi butun match pipeline'ini jimgina
 * o'ldirgan edi: TheSportsDB 200 OK bilan JSON emas, oddiy matn qaytarardi
 * ("The old '3' Free Sports API key is permanently disabled"), kod esa uni
 * bo'sh massiv deb qabul qilib, hech qanday ogohlantirishsiz davom etardi.
 * Shuning uchun bu yerda har bir nosozlik Log'ga tushadi va ProviderException
 * sifatida yuqoriga otiladi.
 */
class PoliteClient
{
    /**
     * Majburiy odob — o'zimizni tanitamiz.
     *
     * DIQQAT: qavs ichida URL YOZMANG. ESPN'ning WAF'i aynan shunga qarab bloklaydi —
     * jonli tekshirilgan (2026-12-21):
     *   'SportTV.pro/1.0 (+https://sporttv.pro)'                      → HTTP 403
     *   'Mozilla/5.0 (compatible; SportTVBot/1.0; +https://sportt…)'  → HTTP 403
     *   'SportTV.pro/1.0'                                             → HTTP 200
     * Ya'ni odatdagi "aloqa havolasini qo'shish" konvensiyasi bot-detektorni
     * ishga tushiradi. Nomni o'zgartirsangiz, avval 403 bermasligini tekshiring.
     */
    public const USER_AGENT = 'SportTV.pro/1.0';

    /** RateLimiter oynasi — "daqiqasiga N so'rov" shu yerdan kelib chiqadi. */
    protected const DECAY_SECONDS = 60;

    /** Backoff qancha uzaysa ham shundan oshmaydi (sekund). */
    protected const MAX_BACKOFF = 60;

    protected const CACHE_PREFIX = 'sportsdata:http:';

    public function __construct(
        /** Bitta host uchun daqiqasiga ruxsat etilgan so'rovlar soni. */
        protected int $perMinute = 20,
        /** Nechta QAYTA urinish (birinchi urinishdan tashqari): 1s, 4s, 9s kutib. */
        protected int $maxRetries = 3,
        /** Bitta so'rovning umumiy timeout'i (sekund). */
        protected int $timeout = 15,
        /** Cache TTL (sekund) — get()/getHtml() ga alohida berilmasa shu ishlatiladi. */
        protected int $defaultTtl = 60,
        /** User-Agent — sukut bo'yicha self::USER_AGENT. */
        protected ?string $userAgent = null,
        /**
         * O'Z chegaramiz tugaganda eng ko'pi bilan shuncha sekund kutamiz
         * (0 — umuman kutmaymiz, darhol RateLimitedException).
         *
         * Pastdagi `fetch()` dagi izohga qarang — bu qiymat jonli sinovda
         * topilgan xatoning yechimi.
         */
        protected int $maxWaitSeconds = 65,
    ) {
        $this->userAgent ??= self::USER_AGENT;
    }

    /* ─────────────────────────────────────────────────────
     * Ommaviy API
     * ───────────────────────────────────────────────────── */

    /**
     * JSON so'rov yuborib, dekodlangan massivni qaytaradi.
     *
     * @param  array<string, mixed>  $query
     * @param  int|null  $ttl  Cache TTL (sekund); null — $defaultTtl
     * @return array<mixed>
     *
     * @throws ProviderException Javob JSON emas, HTTP xato yoki tarmoq uzildi
     * @throws RateLimitedException Ichki yoki tashqi so'rov chegarasi tugadi
     */
    public function get(string $url, array $query = [], ?int $ttl = null): array
    {
        $cacheKey = $this->cacheKey('json', $url, $query);
        $cached = Cache::get($cacheKey);

        // Faqat MAZMUNLI javob cache'dan qaytariladi
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $result = $this->fetch($url, $query, expectJson: true);
        $body = $result['body'];

        // Bo'sh JSON ("null") — xato emas, lekin ma'lumot ham emas
        if (strtolower(trim($body)) === 'null') {
            Log::warning('SportsData: manba bo\'sh JSON (null) qaytardi', [
                'url' => $url,
                'host' => $this->hostOf($url),
                'status' => $result['status'],
            ]);

            return [];
        }

        $decoded = json_decode($body, true);

        // MANA SHU TEKSHIRUV — avval yo'q bo'lgani uchun pipeline jimgina o'lgan edi
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            $exception = ProviderException::notJson($url, $body, $result['status'])
                ->withContext(['json_error' => json_last_error_msg()]);

            Log::error('SportsData: manba JSON emas, boshqa format qaytardi', $exception->context());

            throw $exception;
        }

        // MUHIM: bo'sh javobni CACHE QILMAYMIZ — aks holda xato holat
        // TTL davomida "haqiqat" bo'lib qotib qoladi
        if ($decoded === []) {
            Log::warning('SportsData: manba bo\'sh massiv qaytardi, cache\'lanmadi', [
                'url' => $url,
                'host' => $this->hostOf($url),
                'status' => $result['status'],
            ]);

            return [];
        }

        Cache::put($cacheKey, $decoded, $ttl ?? $this->defaultTtl);

        return $decoded;
    }

    /**
     * HTML sahifani olish — Wikipedia jadvallari uchun.
     * JSON kutilmaydi, shuning uchun notJson tekshiruvi qo'llanmaydi.
     *
     * @param  array<string, mixed>  $query
     *
     * @throws ProviderException
     * @throws RateLimitedException
     */
    public function getHtml(string $url, array $query = [], ?int $ttl = null): string
    {
        $cacheKey = $this->cacheKey('html', $url, $query);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $result = $this->fetch($url, $query, expectJson: false);
        $html = $result['body'];

        // Teg umuman yo'q bo'lsa — bu HTML emas (masalan, xato matni yoki JSON)
        if (! str_contains($html, '<')) {
            $exception = new ProviderException(
                "Manba HTML emas, teglarsiz matn qaytardi: {$url}",
                [
                    'url' => $url,
                    'host' => $this->hostOf($url),
                    'status' => $result['status'],
                    'reason' => 'not_html',
                ],
            );

            Log::error('SportsData: kutilgan HTML o\'rniga oddiy matn keldi', $exception->context());

            throw $exception;
        }

        Cache::put($cacheKey, $html, $ttl ?? $this->defaultTtl);

        return $html;
    }

    /**
     * Shu URL uchun cache'ni tozalash (majburiy yangilash kerak bo'lganda).
     *
     * @param  array<string, mixed>  $query
     */
    public function forget(string $url, array $query = []): void
    {
        Cache::forget($this->cacheKey('json', $url, $query));
        Cache::forget($this->cacheKey('html', $url, $query));
    }

    /* ─────────────────────────────────────────────────────
     * So'rov yuborish: rate limit + retry + backoff
     * ───────────────────────────────────────────────────── */

    /**
     * So'rovni chegara va qayta urinishlar bilan bajaradi.
     *
     * @param  array<string, mixed>  $query
     * @return array{body: string, status: int}
     *
     * @throws ProviderException
     * @throws RateLimitedException
     */
    protected function fetch(string $url, array $query, bool $expectJson): array
    {
        $host = $this->hostOf($url);
        $limiterKey = "sportsdata:{$host}";
        $maxAttempts = $this->maxRetries + 1;

        // Chegara uchun kutish CHEKLANGAN bo'lishi shart. Aks holda, agar
        // oyna negadir ochilmasa (soat orqaga ketdi, kesh drayveri timer'ni
        // saqlamadi, testda Sleep soxtalashtirilgan), sikl ABADIY aylanardi.
        // Ikki marta kutish = eng yomon holatda ~2 daqiqa, undan keyin
        // haqiqiy xato otiladi.
        $maxWaits = 2;
        $waits = 0;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            // DIQQAT: RateLimiter::attempt() hit'ni faqat callback XATOSIZ
            // qaytganda yozadi. Shuning uchun callback ichida hech qachon
            // exception otmaymiz — nosozlikni "konvert" qilib qaytaramiz,
            // aks holda uzilib qolgan host uchun chegara umuman hisoblanmaydi.
            $outcome = RateLimiter::attempt(
                $limiterKey,
                $this->perMinute,
                fn (): array => $this->send($url, $query, $expectJson),
                self::DECAY_SECONDS,
            );

            if ($outcome === false) {
                $availableIn = RateLimiter::availableIn($limiterKey);

                // ─────────────── JONLI SINOVDA TOPILGAN XATO ───────────────
                // Ilgari bu yerda darhol exception otilardi, izohda esa
                // "chaqiruvchi o'zi hal qilsin" deb yozilgandi. Lekin
                // chaqiruvchi — SportsDataManager::withFallback() — hech
                // narsa hal qilmasdi: u `computed` driveriga o'tardi, u esa
                // fixture'ni BAZADAGI `matches` dan o'qiydi, ya'ni biz
                // to'ldirmoqchi bo'lgan jadvaldan. Natija: bo'sh ro'yxat va
                // buyruqda "✔ NBA: 0 ta o'yin" — NOSOZLIK MUVAFFAQIYAT
                // BELGISI BILAN ko'rsatilardi. `matches:fetch` 16 ta liga ×
                // 7 kun = 112 so'rov yuboradi, chegara esa 30/daqiqa, ya'ni
                // bu har bir to'liq yurishda sodir bo'lardi.
                //
                // Bu chegara BIZNIKI — ESPN'niki emas. Ya'ni "ruxsat yo'q"
                // emas, "hali navbat kelmadi" degani. To'g'ri xulq — KUTISH.
                if ($this->maxWaitSeconds > 0 && $waits < $maxWaits && $availableIn <= $this->maxWaitSeconds) {
                    $waits++;

                    // availableIn 0 bo'lishi mumkin (oyna aynan hozir yopildi) —
                    // bunda ham kamida 1 sekund kutamiz, aks holda darhol
                    // qaytib kelib bekorga tsikl aylantirardik.
                    $wait = max(1, $availableIn + 1);

                    Log::info('SportsData: o\'z chegaramiz tugadi, kutamiz', [
                        'host' => $host,
                        'wait_seconds' => $wait,
                        'per_minute' => $this->perMinute,
                        'wait_number' => $waits,
                    ]);

                    // Sleep::for — Laravel fasadi, testda Sleep::fake() bilan
                    // soxtalashtiriladi, ya'ni test haqiqatan uxlamaydi.
                    Sleep::for($wait)->seconds();

                    // Urinishni SARFLAMAYMIZ: kutish nosozlik emas.
                    $attempt--;

                    continue;
                }

                $exception = RateLimitedException::forHost($host, $availableIn, $url);

                Log::warning('SportsData: ichki so\'rov chegarasi tugadi, kutish chegarasidan uzun', $exception->context() + [
                    'attempt' => $attempt,
                    'per_minute' => $this->perMinute,
                    'max_wait_seconds' => $this->maxWaitSeconds,
                ]);

                throw $exception;
            }

            $failure = $this->evaluate($url, $outcome);

            if ($failure === null) {
                return ['body' => $outcome['body'], 'status' => $outcome['status']];
            }

            $failure->withContext([
                'attempt' => $attempt,
                'max_attempts' => $maxAttempts,
            ]);

            // Qayta urinish foydasiz (JSON emas, 404, 401...) yoki urinishlar tugadi
            if (! $failure->isRetryable() || $attempt >= $maxAttempts) {
                Log::error('SportsData: so\'rov muvaffaqiyatsiz yakunlandi', $failure->context());

                throw $failure;
            }

            // 429 bo'lsa — Retry-After ni hurmat qilamiz, aks holda 1s, 4s, 9s
            $wait = min(
                $failure->retryAfter() ?? $this->backoffSeconds($attempt),
                self::MAX_BACKOFF,
            );

            Log::warning('SportsData: so\'rov xato berdi, qayta urinilmoqda', $failure->context() + [
                'wait_seconds' => $wait,
            ]);

            Sleep::for(max(1, $wait))->seconds();
        }

        // Mantiqan bu yerga yetib kelinmaydi, lekin jim qolmaslik uchun
        throw new ProviderException(
            "So'rov tsikli natijasiz yakunlandi: {$url}",
            ['url' => $url, 'host' => $host, 'reason' => 'retries_exhausted'],
        );
    }

    /**
     * Bitta HTTP so'rov. HECH QACHON exception otmaydi — natijani
     * konvert sifatida qaytaradi, shunda RateLimiter hit'ni yozib ulguradi.
     *
     * @param  array<string, mixed>  $query
     * @return array{body: string, status: int, response: Response|null, error: Throwable|null}
     */
    protected function send(string $url, array $query, bool $expectJson): array
    {
        try {
            $request = Http::withHeaders($this->headers($expectJson))
                ->withOptions([
                    // Guzzle gzip/deflate javobini avtomatik ochib beradi
                    'decode_content' => true,
                ])
                ->timeout($this->timeout)
                ->connectTimeout(min(5, $this->timeout));

            if ($expectJson) {
                $request = $request->acceptJson();
            }

            $response = $request->get($url, $query);

            return [
                'body' => (string) $response->body(),
                'status' => $response->status(),
                'response' => $response,
                'error' => null,
            ];
        } catch (Throwable $e) {
            // ConnectionException, DNS xatosi, timeout va h.k.
            return [
                'body' => '',
                'status' => 0,
                'response' => null,
                'error' => $e,
            ];
        }
    }

    /**
     * Javobni baholash: xato bo'lsa tegishli exception'ni QAYTARADI (otmaydi),
     * hammasi joyida bo'lsa null.
     *
     * @param  array{body: string, status: int, response: Response|null, error: Throwable|null}  $outcome
     */
    protected function evaluate(string $url, array $outcome): ?ProviderException
    {
        if ($outcome['error'] instanceof Throwable) {
            return ProviderException::network($url, $outcome['error']);
        }

        $status = $outcome['status'];
        $body = $outcome['body'];

        if ($status === 429) {
            return RateLimitedException::fromResponse(
                $url,
                $this->retryAfterSeconds($outcome['response']),
            );
        }

        if ($status < 200 || $status >= 300) {
            return ProviderException::httpError($url, $status, $body);
        }

        if (trim($body) === '') {
            return ProviderException::emptyBody($url, $status);
        }

        return null;
    }

    /**
     * Retry-After sarlavhasini o'qish. U ikki ko'rinishda keladi:
     * sekundlar soni ("120") yoki HTTP sana ("Wed, 21 Oct 2026 07:28:00 GMT").
     */
    protected function retryAfterSeconds(?Response $response): ?int
    {
        if (! $response instanceof Response) {
            return null;
        }

        $value = trim((string) $response->header('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? max(0, $timestamp - time()) : null;
    }

    /**
     * Eksponensial backoff: 1s, 4s, 9s (urinish raqamining kvadrati).
     */
    protected function backoffSeconds(int $attempt): int
    {
        return $attempt ** 2;
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * @return array<string, string>
     */
    protected function headers(bool $expectJson): array
    {
        $headers = [
            'User-Agent' => $this->userAgent,
            'Accept-Encoding' => 'gzip, deflate',
            'Accept-Language' => 'en,ru;q=0.8,uz;q=0.6',
        ];

        // JSON holatida Accept ni acceptJson() qo'yadi
        if (! $expectJson) {
            $headers['Accept'] = 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8';
        }

        return $headers;
    }

    /**
     * Cache kaliti — URL + query ning sha1'i.
     * Query oldindan saralanadi, shunda parametr tartibi kalitni o'zgartirmaydi.
     *
     * @param  array<string, mixed>  $query
     */
    protected function cacheKey(string $kind, string $url, array $query): string
    {
        ksort($query);

        return self::CACHE_PREFIX.$kind.':'.sha1($url.'?'.http_build_query($query));
    }

    protected function hostOf(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_HOST) ?: 'unknown');
    }
}
