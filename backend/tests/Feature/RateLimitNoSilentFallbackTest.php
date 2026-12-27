<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\RateLimitedException;
use App\Services\SportsData\Providers\ComputedProvider;
use App\Services\SportsData\SportsDataManager;
use App\Services\SportsData\Support\PoliteClient;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * SO'ROV CHEGARASI NOSOZLIKNI YASHIRMASIN.
 *
 * ──────────────────── JONLI SINOVDA TOPILGAN XATO ────────────────────
 * `matches:fetch` 16 ta liga × 7 kun = 112 so'rov yuboradi (ESPN sana
 * ORALIG'INI qo'llamaydi, har kun alohida so'rov), ichki chegara esa
 * 30/daqiqa. Oqim shunday edi:
 *
 *   PoliteClient: chegara tugadi → RateLimitedException
 *   SportsDataManager: ProviderException ushladi → `computed` driveriga tushdi
 *   ComputedProvider::fixtures(): BAZADAGI `matches` dan o'qiydi — ya'ni biz
 *     aynan to'ldirmoqchi bo'lgan jadvaldan → bo'sh Collection
 *   FetchMatchesCommand: "✔ NBA: 0 ta o'yin", xato 0, exit SUCCESS
 *
 * Ya'ni NOSOZLIK MUVAFFAQIYAT BELGISI BILAN ko'rsatilardi va har bir to'liq
 * yurishda takrorlanardi. ESPN'da o'sha kuni 15 ta NBA o'yini bor edi.
 *
 * Ikki tomonlama tuzatildi va shu test ikkalasini ham qo'riqlaydi:
 *   1. PoliteClient o'z chegarasi uchun KUTADI (chegara biznikiki — "ruxsat
 *      yo'q" emas, "navbat kelmadi" degani);
 *   2. SportsDataManager chegara xatosida ZAXIRAGA TUSHMAYDI, uni yuqoriga
 *      otadi — chaqiruvchi haqiqiy nosozlikni ko'rsin.
 */
class RateLimitNoSilentFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear('sportsdata:example.test');
        Sleep::fake();
    }

    private function league(): League
    {
        return League::factory()->create([
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
            'current_season' => '2026-2027',
        ]);
    }

    /* ───────────── 1) PoliteClient o'z chegarasi uchun kutadi ───────────── */

    public function test_oz_chegaramiz_tugaganda_kutamiz_va_sorov_bajariladi(): void
    {
        Http::fake(['example.test/*' => Http::response(['ok' => true], 200)]);

        // Sleep soxtalashtirilgani uchun test VAQTI o'tmaydi, ya'ni chegara
        // oynasi o'z-o'zidan ochilmaydi. Uxlash sodir bo'lganda limiterni
        // qo'lda tozalab, "daqiqa o'tdi" holatini taqlid qilamiz — shunda
        // tekshirilayotgan narsa aynan "kutgandan KEYIN so'rov bajariladimi"
        // bo'ladi.
        $slept = 0;
        Sleep::whenFakingSleep(function () use (&$slept): void {
            $slept++;
            RateLimiter::clear('sportsdata:example.test');
        });

        // Chegara: daqiqasiga 2 ta. Uchinchi so'rov kutishga tushishi kerak.
        $client = new PoliteClient(perMinute: 2, maxRetries: 0, timeout: 5, defaultTtl: 0, maxWaitSeconds: 65);

        for ($i = 0; $i < 3; $i++) {
            $result = $client->get('https://example.test/api', ['i' => $i], ttl: 0);
            $this->assertSame(['ok' => true], $result);
        }

        $this->assertSame(1, $slept, 'Uchinchi so\'rov oldidan aynan bir marta kutilishi kerak edi.');

        // ENG MUHIMI: uchala so'rov ham HAQIQATAN yuborilgan. Ilgari
        // uchinchisi exception bilan tugab, `computed` ga tushardi.
        Http::assertSentCount(3);
    }

    /**
     * Oyna ochilmasa sikl ABADIY aylanmasligi kerak.
     *
     * Soxta Sleep bilan vaqt umuman o'tmaydi — ya'ni bu "chegara negadir
     * bo'shamayapti" holatining aniq modeli (haqiqatda: soat orqaga ketdi,
     * kesh drayveri timer'ni saqlamadi). Kutishlar soni cheklangani uchun
     * kod oxiri taslim bo'lib, HALOL xato otishi shart.
     */
    public function test_oyna_ochilmasa_cheksiz_aylanmaydi(): void
    {
        Http::fake(['example.test/*' => Http::response(['ok' => true], 200)]);

        $client = new PoliteClient(perMinute: 1, maxRetries: 0, timeout: 5, defaultTtl: 0, maxWaitSeconds: 65);

        $client->get('https://example.test/api', ['i' => 1], ttl: 0);

        $this->expectException(RateLimitedException::class);

        // Soxta Sleep — oyna hech qachon ochilmaydi.
        $client->get('https://example.test/api', ['i' => 2], ttl: 0);
    }

    /**
     * Kutish chegaradan uzun bo'lsa — jim qolmaymiz, exception otamiz.
     * `maxWaitSeconds = 0` eski xulqni qaytaradi.
     */
    public function test_kutish_ochirilgan_bolsa_exception_otiladi(): void
    {
        Http::fake(['example.test/*' => Http::response(['ok' => true], 200)]);

        $client = new PoliteClient(perMinute: 1, maxRetries: 0, timeout: 5, defaultTtl: 0, maxWaitSeconds: 0);

        $client->get('https://example.test/api', ['i' => 1], ttl: 0);

        $this->expectException(RateLimitedException::class);

        $client->get('https://example.test/api', ['i' => 2], ttl: 0);
    }

    /* ───────────── 2) Manager chegarada zaxiraga tushmaydi ───────────── */

    /**
     * ENG MUHIM TEST: chegara xatosi `computed` ga TUSHMASLIGI va yuqoriga
     * otilishi kerak. Aks holda chaqiruvchi bo'sh ro'yxat olib, uni
     * "o'yin yo'q ekan" deb qabul qiladi.
     */
    public function test_chegara_xatosida_zaxiraga_tushilmaydi(): void
    {
        $league = $this->league();

        $manager = app(SportsDataManager::class);
        $manager->extend('espn', fn () => new class implements SportsDataProvider
        {
            public function name(): string
            {
                return 'espn';
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, ?string $season = null): Collection
            {
                throw RateLimitedException::forHost('site.api.espn.com', 32, 'https://x');
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                throw RateLimitedException::forHost('site.api.espn.com', 32, 'https://x');
            }

            public function liveScores(League $league): Collection
            {
                throw RateLimitedException::forHost('site.api.espn.com', 32, 'https://x');
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        });

        $this->expectException(RateLimitedException::class);

        $manager->fixtures($league, CarbonPeriod::create(today(), today()->addDay()));
    }

    /**
     * Oddiy ProviderException esa HAMON zaxiraga tushadi — ESPN formatni
     * o'zgartirsa sayt ma'lumotsiz qolmasligi kerak. Bu xulq saqlanishi shart,
     * aks holda tuzatish kerakli zaxirani ham o'chirib yuborardi.
     */
    public function test_oddiy_provider_xatosida_zaxira_hamon_ishlaydi(): void
    {
        $league = $this->league();

        $manager = app(SportsDataManager::class);
        $manager->extend('espn', fn () => new class implements SportsDataProvider
        {
            public function name(): string
            {
                return 'espn';
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, ?string $season = null): Collection
            {
                throw new ProviderException('format o\'zgardi');
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                throw new ProviderException('format o\'zgardi');
            }

            public function liveScores(League $league): Collection
            {
                return collect();
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        });

        // Yiqilmaydi — `computed` javob beradi (bazada match yo'q, ya'ni bo'sh).
        $result = $manager->fixtures($league, CarbonPeriod::create(today(), today()->addDay()));

        $this->assertInstanceOf(Collection::class, $result);
    }

    /**
     * `computed` driveri fixture'ni BAZADAN o'qishini qayd etadi.
     *
     * Aynan shu sabab uni fixture uchun zaxira qilib bo'lmaydi: u tashqi
     * manbani almashtirmaydi, faqat o'zimiz allaqachon bilgan narsani
     * qaytaradi. Shartnoma o'zgarsa bu test ogohlantiradi.
     */
    public function test_computed_fixtureni_bazadan_oqiydi(): void
    {
        $league = $this->league();

        $computed = app(SportsDataManager::class)->driver(ComputedProvider::NAME);

        $this->assertTrue(
            $computed->fixtures($league, CarbonPeriod::create(today(), today()->addDay()))->isEmpty(),
            'Bazada match yo\'q, lekin computed bo\'sh bo\'lmagan ro\'yxat qaytardi — '
            .'demak u tashqi manbaga chiqyapti yoki shartnoma o\'zgargan.'
        );
    }
}
