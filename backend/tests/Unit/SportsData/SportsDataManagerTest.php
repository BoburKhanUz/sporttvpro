<?php

namespace Tests\Unit\SportsData;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Providers\ComputedProvider;
use App\Services\SportsData\Providers\EspnProvider;
use App\Services\SportsData\Providers\WikipediaProvider;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * SportsDataManager — driver tanlash va ZAXIRAGA TUSHISH mantig'i.
 *
 * NEGA BU TEST BOR: avvalgi pipeline'da xatolar "catch { return []; }" bilan
 * yutilgan va TheSportsDB kaliti o'lganini oylar davomida hech kim sezmagan.
 * Manager shu xatoni takrorlamasligi kerak — zaxiraga tushish ISHLASHI,
 * lekin HECH QACHON JIMGINA sodir bo'lmasligi kerak (Log::error majburiy).
 *
 * DB ga tegilmaydi: League obyektlari saqlanmaydi, soxta driverlar esa
 * tarmoqqa ham, bazaga ham chiqmaydi.
 */
class SportsDataManagerTest extends TestCase
{
    protected SportsDataManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        // Konfiguratsiyani aniq belgilaymiz — .env dagi SPORTS_DATA_DRIVER
        // testni tasodifan o'zgartirib yubormasin
        config([
            'sports_data.default' => 'espn',
            'sports_data.fallback' => 'computed',
        ]);

        $this->manager = new SportsDataManager($this->app);
    }

    /* ─────────────────────────────────────────────────────
     * 1. driver() — nom bo'yicha to'g'ri klass
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function driver_nom_boyicha_togri_providerni_qaytaradi(): void
    {
        $this->assertInstanceOf(EspnProvider::class, $this->manager->driver('espn'));
        $this->assertInstanceOf(WikipediaProvider::class, $this->manager->driver('wikipedia'));
        $this->assertInstanceOf(ComputedProvider::class, $this->manager->driver('computed'));
    }

    #[Test]
    public function driver_nomi_config_kaliti_bilan_bir_xil(): void
    {
        // name() `leagues.provider` va `standings.source` ustunlariga yoziladi —
        // mos kelmasa zaxira tekshiruvi (name() === $fallback) buziladi
        $this->assertSame('espn', $this->manager->driver('espn')->name());
        $this->assertSame('wikipedia', $this->manager->driver('wikipedia')->name());
        $this->assertSame('computed', $this->manager->driver('computed')->name());
    }

    #[Test]
    public function driver_nomi_katta_harf_va_boshliq_probellarga_bardosh_beradi(): void
    {
        // `leagues.provider` ustuniga qo'lda 'ESPN ' deb yozib qo'yilishi mumkin
        $this->assertInstanceOf(EspnProvider::class, $this->manager->driver('  ESPN  '));
    }

    #[Test]
    public function nom_berilmasa_sukut_driver_ishlatiladi(): void
    {
        $this->assertInstanceOf(EspnProvider::class, $this->manager->driver());

        config(['sports_data.default' => 'computed']);
        $this->manager->forgetDrivers();

        $this->assertInstanceOf(ComputedProvider::class, $this->manager->driver());
    }

    #[Test]
    public function bir_xil_driver_qayta_qurilmaydi(): void
    {
        $this->assertSame($this->manager->driver('espn'), $this->manager->driver('espn'));
    }

    /* ─────────────────────────────────────────────────────
     * 2. forLeague() — League->provider bo'yicha tanlash
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function forleague_liganing_provider_ustuni_boyicha_driver_tanlaydi(): void
    {
        Log::spy();

        $espnLeague = $this->league(['provider' => 'espn', 'provider_code' => 'soccer/eng.1']);
        $wikiLeague = $this->league(['provider' => 'wikipedia', 'provider_code' => '2026–27_Uzbekistan_Super_League']);
        $computedLeague = $this->league(['provider' => 'computed', 'provider_code' => null]);

        $this->assertInstanceOf(EspnProvider::class, $this->manager->forLeague($espnLeague));
        $this->assertInstanceOf(WikipediaProvider::class, $this->manager->forLeague($wikiLeague));
        $this->assertInstanceOf(ComputedProvider::class, $this->manager->forLeague($computedLeague));

        // To'g'ri sozlangan ligalarda hech qanday ogohlantirish bo'lmasligi kerak
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
    }

    #[Test]
    public function forleague_providersiz_liga_uchun_ham_ishlaydigan_driver_qaytaradi(): void
    {
        Log::spy();

        // provider bo'sh → sukut driver ('espn') so'raladi, lekin EspnProvider
        // supports() = false qaytaradi (provider ustuni 'espn' emas) → zaxira
        $league = $this->league(['provider' => '', 'provider_code' => null]);

        $this->assertInstanceOf(ComputedProvider::class, $this->manager->forLeague($league));

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'unsupported_league'
        );
    }

    #[Test]
    public function forleague_provider_code_bosh_bolsa_zaxiraga_tushadi(): void
    {
        Log::spy();

        // provider='espn', lekin provider_code yo'q — ESPN bunday liga bilan ishlay olmaydi
        $league = $this->league(['provider' => 'espn', 'provider_code' => null]);

        $this->assertInstanceOf(ComputedProvider::class, $this->manager->forLeague($league));

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'unsupported_league'
                && ($context['requested'] ?? null) === 'espn'
                && ($context['fallback'] ?? null) === 'computed'
        );
    }

    #[Test]
    public function forleague_notanish_driver_uchun_ogohlantirib_zaxiraga_tushadi(): void
    {
        Log::spy();

        $league = $this->league(['provider' => 'sportradar', 'provider_code' => 'x']);

        $this->assertInstanceOf(ComputedProvider::class, $this->manager->forLeague($league));

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'driver_not_configured'
                && ($context['requested'] ?? null) === 'sportradar'
        );
    }

    #[Test]
    public function forleague_driver_qurilmasa_ham_zaxiraga_tushadi(): void
    {
        Log::spy();

        // 'thesportsdb' config'da BOR, lekin TheSportsDbProvider klassi YO'Q —
        // ya'ni hasDriver() = true, resolve() esa ProviderException otadi.
        // forLeague buni ushlab, zaxiraga o'tishi kerak.
        $league = $this->league(['provider' => 'thesportsdb', 'provider_code' => '4328']);

        $this->assertInstanceOf(ComputedProvider::class, $this->manager->forLeague($league));

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ($context['reason'] ?? null) === 'driver_build_failed'
        );
    }

    /* ─────────────────────────────────────────────────────
     * 3. KRITIK — zaxiraga tushish JIMGINA sodir bo'lmaydi
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function asosiy_driver_xato_bersa_zaxiraga_otadi_va_log_error_yozadi(): void
    {
        Log::spy();

        $broken = new FakeProvider('espn', onStandings: function (): Collection {
            // Aynan TheSportsDB stsenariysi: 200 OK, lekin JSON emas
            throw ProviderException::notJson(
                'https://site.web.api.espn.com/apis/v2/sports/soccer/eng.1/standings',
                "The old '3' Free Sports API key is permanently disabled",
                200,
            );
        });

        $fallbackRow = $this->row();
        $computed = new FakeProvider('computed', onStandings: fn () => collect([$fallbackRow]));

        $this->manager->extend('espn', fn () => $broken);
        $this->manager->extend('computed', fn () => $computed);

        $league = $this->league(['provider' => 'espn', 'provider_code' => 'soccer/eng.1']);

        $rows = $this->manager->standings($league);

        // Natija ZAXIRADAN keldi, bo'sh emas
        $this->assertCount(1, $rows);
        $this->assertSame($fallbackRow, $rows->first());
        $this->assertSame(1, $broken->standingsCalls);
        $this->assertSame(1, $computed->standingsCalls);

        // ENG MUHIM TEKSHIRUV: jimgina o'tib ketilmadi.
        //
        // atLeast()->once() — Faza 8 dan keyin zaxiraga tushish AlertService orqali
        // ogohlantirish ham yuboradi, u esa o'z navbatida Log::error yozadi. Ya'ni
        // 'error' endi IKKI marta chaqiriladi: (1) zaxira haqidagi texnik yozuv,
        // (2) "ALERT [provider.broken.espn] ..." yozuvi. Quyidagi withArgs aynan
        // BIRINCHISINI tekshiradi, shuning uchun tekshiruv kuchi saqlanadi.
        Log::shouldHaveReceived('error')->atLeast()->once()->withArgs(
            fn (string $message, array $context) => str_contains($message, 'zaxira')
                && ($context['provider'] ?? null) === 'espn'
                && ($context['fallback'] ?? null) === 'computed'
                && ($context['operation'] ?? null) === 'standings'
                // Asl xatoning konteksti ham saqlanib qolgan — yutilmagan
                && ($context['reason'] ?? null) === 'not_json'
                && str_contains((string) ($context['snippet'] ?? ''), 'permanently disabled')
        );

        // Faza 8: zaxiraga tushish ogohlantirish ham yuborishi SHART —
        // aks holda sayt oylab hisoblangan ma'lumot bilan ishlab, hech kim
        // bilmay qolardi (aynan shu loyihani o'ldirgan naqsh).
        Log::shouldHaveReceived('error')->atLeast()->once()->withArgs(
            fn (string $message) => str_contains($message, 'ALERT [provider.broken.espn]')
        );
    }

    #[Test]
    public function zaxira_driver_ham_xato_bersa_exception_yuqoriga_otiladi(): void
    {
        Log::spy();

        $this->manager->extend('computed', fn () => new FakeProvider('computed', onStandings: function (): Collection {
            throw new ProviderException('Zaxira ham ishlamadi', ['reason' => 'computed_failed']);
        }));

        $league = $this->league(['provider' => 'computed', 'provider_code' => null]);

        // Jimgina bo'sh Collection qaytarish TAQIQLANGAN: sinxron komandasi
        // uni "liga bo'shab qolibdi" deb tushunib, bazani tozalab yuborishi mumkin
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Zaxira ham ishlamadi');

        $this->manager->standings($league);
    }

    #[Test]
    public function provider_exception_bolmagan_xato_ushlanmaydi(): void
    {
        Log::spy();

        $this->manager->extend('espn', fn () => new FakeProvider('espn', onStandings: function (): Collection {
            throw new RuntimeException('Dasturchi xatosi — yashirilmasin');
        }));

        $league = $this->league(['provider' => 'espn', 'provider_code' => 'soccer/eng.1']);

        // Kod xatosini zaxira bilan "yamab" qo'yish eng yomoni bo'lardi
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dasturchi xatosi');

        $this->manager->standings($league);

        Log::shouldNotHaveReceived('error');
    }

    #[Test]
    public function fixtures_va_live_uchun_ham_zaxira_ishlaydi(): void
    {
        Log::spy();

        $this->manager->extend('espn', fn () => new FakeProvider('espn',
            onFixtures: function (): Collection {
                throw ProviderException::httpError('https://site.api.espn.com/x/scoreboard', 503);
            },
            onLive: function (): Collection {
                throw ProviderException::httpError('https://site.api.espn.com/x/scoreboard', 503);
            },
        ));

        $computed = new FakeProvider('computed');
        $this->manager->extend('computed', fn () => $computed);

        $league = $this->league(['provider' => 'espn', 'provider_code' => 'soccer/eng.1']);

        $this->assertTrue($this->manager->fixtures($league)->isEmpty());
        $this->assertTrue($this->manager->liveScores($league)->isEmpty());

        $this->assertSame(1, $computed->fixturesCalls);
        $this->assertSame(1, $computed->liveCalls);

        // Ikki marta zaxiraga tushdi (fixtures + liveScores), har biri uchun
        // texnik yozuv + ALERT yozuvi = 4 ta error. Aniq sonni emas, ikkala
        // operatsiya ham LOGLANGANINI tekshiramiz — bu testning asl maqsadi.
        Log::shouldHaveReceived('error')->atLeast()->times(2)->withArgs(
            fn (string $message) => str_contains($message, 'zaxira')
        );
    }

    /* ─────────────────────────────────────────────────────
     * 4. Noma'lum driver nomi
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function notanish_driver_nomi_sorovida_exception_otiladi(): void
    {
        // TANLANGAN XULQ: driver() JIMGINA zaxiraga tushmaydi — u ProviderException
        // otadi. Zaxiraga tushish FAQAT forLeague()/withFallback() darajasida,
        // ya'ni log yozilgan holda sodir bo'ladi.
        try {
            $this->manager->driver('sportradar');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('driver_not_configured', $e->context()['reason'] ?? null);
            $this->assertSame('sportradar', $e->context()['driver'] ?? null);
            $this->assertStringContainsString('sozlanmagan', $e->getMessage());
        }
    }

    #[Test]
    public function klassi_yoq_driver_sorovida_exception_otiladi(): void
    {
        // config/sports_data.php da 'thesportsdb' bor, klass esa yo'q
        try {
            $this->manager->driver('thesportsdb');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('class_not_found', $e->context()['reason'] ?? null);
        }
    }

    #[Test]
    public function hasdriver_faqat_sozlangan_driverlar_uchun_true(): void
    {
        $this->assertTrue($this->manager->hasDriver('espn'));
        $this->assertTrue($this->manager->hasDriver('WIKIPEDIA'));
        $this->assertTrue($this->manager->hasDriver('computed'));
        $this->assertFalse($this->manager->hasDriver('sportradar'));
    }

    #[Test]
    public function interfeysni_bajarmaydigan_driver_qabul_qilinmaydi(): void
    {
        $this->manager->extend('espn', fn () => new \stdClass);

        try {
            $this->manager->driver('espn');
            $this->fail('ProviderException kutilgan edi');
        } catch (ProviderException $e) {
            $this->assertSame('invalid_contract', $e->context()['reason'] ?? null);
        }
    }

    /* ─────────────────────────────────────────────────────
     * 5. Mavsum (season) aniqlash
     * ───────────────────────────────────────────────────── */

    #[Test]
    public function season_null_bolsa_liganing_current_season_ustunidan_olinadi(): void
    {
        Log::spy();

        $fake = new FakeProvider('espn');
        $this->manager->extend('espn', fn () => $fake);

        $league = $this->league([
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
            'current_season' => '2024-2025',
        ]);

        $this->manager->standings($league);

        $this->assertSame('2024-2025', $fake->lastSeason);
    }

    #[Test]
    public function season_aniq_berilsa_current_season_dan_ustun_turadi(): void
    {
        Log::spy();

        $fake = new FakeProvider('espn');
        $this->manager->extend('espn', fn () => $fake);

        $league = $this->league(['current_season' => '2024-2025']);

        $this->manager->standings($league, '2019-2020');

        $this->assertSame('2019-2020', $fake->lastSeason);
    }

    #[Test]
    public function current_season_bosh_bolsa_sana_boyicha_hisoblanadi(): void
    {
        Log::spy();
        CarbonImmutable::setTestNow('2026-12-21');

        $fake = new FakeProvider('espn');
        $this->manager->extend('espn', fn () => $fake);

        // sports_category_id = 1 (futbol) — mavsumi ikki yilga cho'ziladi
        $soccer = $this->league(['sports_category_id' => 1, 'current_season' => null]);
        $this->manager->standings($soccer);
        $this->assertSame('2026-2027', $fake->lastSeason);

        // sports_category_id = 17 (beysbol) — bitta yil ichida tugaydi
        $baseball = $this->league(['sports_category_id' => 17, 'current_season' => null]);
        $this->manager->standings($baseball);
        $this->assertSame('2026', $fake->lastSeason);

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function jadvalsiz_liga_uchun_provider_umuman_chaqirilmaydi(): void
    {
        Log::spy();

        $fake = new FakeProvider('espn');
        $this->manager->extend('espn', fn () => $fake);

        $league = $this->league(['has_standings' => false]);

        $this->assertTrue($this->manager->standings($league)->isEmpty());
        $this->assertSame(0, $fake->standingsCalls);
    }

    /* ─────────────────────────────────────────────────────
     * Yordamchilar
     * ───────────────────────────────────────────────────── */

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function league(array $attributes = []): League
    {
        $league = new League;

        // forceFill — model saqlanmaydi, DB ga umuman tegilmaydi
        $league->forceFill(array_merge([
            'id' => 1,
            'slug' => 'test-league',
            'name' => 'Test League',
            'sports_category_id' => 1,
            'provider' => 'espn',
            'provider_code' => 'soccer/eng.1',
            'current_season' => '2026-2027',
            'has_standings' => true,
            'is_active' => true,
        ], $attributes));

        return $league;
    }

    protected function row(): StandingRow
    {
        return new StandingRow(
            externalTeamId: '359',
            teamName: 'Arsenal',
            teamLogo: null,
            position: 1,
            played: 10,
            won: 8,
            drawn: 1,
            lost: 1,
            goalsFor: 20,
            goalsAgainst: 7,
            goalDiff: 13,
            points: 25,
        );
    }
}

/**
 * Soxta driver — tarmoqqa ham, bazaga ham chiqmaydi.
 * Har bir metod uchun ixtiyoriy closure berish mumkin.
 */
class FakeProvider implements SportsDataProvider
{
    public int $standingsCalls = 0;

    public int $fixturesCalls = 0;

    public int $liveCalls = 0;

    public int $detailCalls = 0;

    public ?string $lastSeason = null;

    public function __construct(
        protected string $driverName = 'espn',
        protected ?Closure $onStandings = null,
        protected ?Closure $onFixtures = null,
        protected ?Closure $onLive = null,
        protected bool $supportsEverything = true,
    ) {}

    public function standings(League $league, string $season): Collection
    {
        $this->standingsCalls++;
        $this->lastSeason = $season;

        return $this->onStandings ? ($this->onStandings)($league, $season) : collect();
    }

    public function fixtures(League $league, CarbonPeriod $period): Collection
    {
        $this->fixturesCalls++;

        return $this->onFixtures ? ($this->onFixtures)($league, $period) : collect();
    }

    public function liveScores(League $league): Collection
    {
        $this->liveCalls++;

        return $this->onLive ? ($this->onLive)($league) : collect();
    }

    public function matchDetail(SportMatch $match): ?MatchDetailData
    {
        $this->detailCalls++;

        return null;
    }

    public function supports(League $league): bool
    {
        return $this->supportsEverything;
    }

    public function name(): string
    {
        return $this->driverName;
    }
}
