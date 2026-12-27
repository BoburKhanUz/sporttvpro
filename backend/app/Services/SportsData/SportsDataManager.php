<?php

namespace App\Services\SportsData;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\Monitoring\AlertService;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\Exceptions\ProviderException;
use App\Services\SportsData\Exceptions\RateLimitedException;
use App\Services\SportsData\Exceptions\SeasonMismatchException;
use App\Services\SportsData\Support\PoliteClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sport ma'lumot driverlarini boshqaruvchi — Laravel Manager naqshi.
 *
 * VAZIFASI: chaqiruvchi kod (command, controller, job) QAYSI manbadan
 * ma'lumot kelayotganini BILMASLIGI kerak. U faqat `League` beradi, manager
 * esa `leagues.provider` ustuniga qarab to'g'ri driverni topadi.
 *
 * ENG MUHIM QISMI — ZAXIRAGA TUSHISH (withFallback).
 * ESPN endpointlari hujjatlashtirilmagan: ular istalgan kuni o'zgarishi,
 * yopilishi yoki formatni almashtirishi mumkin. Shunday bo'lganda sayt
 * ma'lumotsiz qolmasligi uchun manager avtomatik 'computed' driveriga
 * o'tadi — u tashqi tarmoqqa chiqmaydi, jadvalni bazadagi tugagan
 * matchlardan hisoblaydi.
 *
 * LEKIN zaxiraga tushish JIMGINA SODIR BO'LMAYDI. Har bir bunday holat
 * Log::error ga tushadi. Sabab: avvalgi pipeline'da xatolar
 * "catch { return []; }" bilan yutilgan va TheSportsDB kaliti o'lganini
 * oylar davomida hech kim sezmagan. Shu xato takrorlanmasin.
 *
 * Misol:
 *   $rows = app(SportsDataManager::class)->standings($league);
 *   // ESPN ishlasa — ESPN'dan, ishlamasa — hisoblangan jadval.
 */
class SportsDataManager
{
    /**
     * Yaratilgan driverlar — har bir driver bir marta quriladi.
     *
     * @var array<string, SportsDataProvider>
     */
    protected array $drivers = [];

    /**
     * extend() orqali qo'shilgan maxsus quruvchilar (asosan testlar uchun).
     *
     * @var array<string, Closure>
     */
    protected array $customCreators = [];

    public function __construct(
        protected Container $app,
    ) {}

    /* ─────────────────────────────────────────────────────
     * Driver tanlash
     * ───────────────────────────────────────────────────── */

    /**
     * Nom bo'yicha driver: 'espn' | 'wikipedia' | 'computed' | 'thesportsdb'.
     *
     * Nom berilmasa — config('sports_data.default').
     *
     * @throws ProviderException Driver sozlanmagan, klassi yo'q yoki
     *                           interfeysni bajarmaydi
     */
    public function driver(?string $name = null): SportsDataProvider
    {
        $name = $this->normalizeName($name ?? $this->getDefaultDriver());

        return $this->drivers[$name] ??= $this->resolve($name);
    }

    /**
     * Liga uchun mos driver.
     *
     * Tanlash tartibi:
     *   1. `leagues.provider` ustunidagi driver (bo'sh bo'lsa — sukut driver)
     *   2. Agar u sozlanmagan / qurilmadi / `supports()` = false bo'lsa —
     *      zaxira driver ('computed')
     *
     * Har bir pasayish Log::warning bilan qayd etiladi: liga noto'g'ri
     * sozlangani (masalan provider='espn', lekin provider_code bo'sh)
     * ko'rinmay qolmasin.
     *
     * HECH QACHON null qaytarmaydi — chaqiruvchi doim ishlaydigan driver oladi.
     */
    public function forLeague(League $league): SportsDataProvider
    {
        $requested = $this->normalizeName($league->provider ?: $this->getDefaultDriver());
        $fallback = $this->getFallbackDriver();

        if ($requested === $fallback) {
            return $this->driver($fallback);
        }

        if (! $this->hasDriver($requested)) {
            Log::warning('SportsData: liga uchun driver sozlanmagan, zaxiraga o\'tilmoqda', [
                'league_id' => $league->id,
                'league' => $league->slug,
                'requested' => $requested,
                'fallback' => $fallback,
                'reason' => 'driver_not_configured',
            ]);

            return $this->driver($fallback);
        }

        try {
            $driver = $this->driver($requested);
        } catch (Throwable $e) {
            Log::warning('SportsData: driverni qurib bo\'lmadi, zaxiraga o\'tilmoqda', [
                'league_id' => $league->id,
                'league' => $league->slug,
                'requested' => $requested,
                'fallback' => $fallback,
                'reason' => 'driver_build_failed',
                'error' => $e->getMessage(),
            ]);

            return $this->driver($fallback);
        }

        // supports() tarmoqqa chiqmaydi — bu faqat konfiguratsiya tekshiruvi
        if (! $driver->supports($league)) {
            Log::warning('SportsData: driver bu liga bilan ishlay olmaydi, zaxiraga o\'tilmoqda', [
                'league_id' => $league->id,
                'league' => $league->slug,
                'requested' => $requested,
                'provider_code' => $league->provider_code,
                'fallback' => $fallback,
                'reason' => 'unsupported_league',
            ]);

            return $this->driver($fallback);
        }

        return $driver;
    }

    /* ─────────────────────────────────────────────────────
     * Qulay metodlar — chaqiruvchi driver bilan ishlamaydi
     * ───────────────────────────────────────────────────── */

    /**
     * Liganing turnir jadvali.
     *
     * $season null bo'lsa — `leagues.current_season`, u ham bo'sh bo'lsa
     * joriy sana bo'yicha hisoblanadi (seasonFor()).
     *
     * Jadvalsiz liga (kubok, `has_standings = false`) uchun darhol bo'sh
     * Collection: tashqi so'rov ham, zaxiraga tushish ham bekorga bo'lmaydi.
     *
     * @return Collection<int, DTO\StandingRow>
     */
    public function standings(League $league, ?string $season = null): Collection
    {
        return $this->standingsWithSource($league, $season)['rows'];
    }

    /**
     * Jadval VA uni haqiqatan bergan driver nomi.
     *
     * Nom kerak, chunki zaxira ishga tushganda qatorlar `leagues.provider`
     * dan emas, `computed` dan keladi. Bazaga "espn" deb yozilsa, keyin
     * ishonchli jadvalni hisoblab chiqarilganidan ajratib bo'lmaydi.
     *
     * @param  bool  $allowFallback  false — manba yiqilsa zaxira EMAS, xato
     * @return array{rows: Collection<int, DTO\StandingRow>, source: string}
     *
     * @throws ProviderException
     */
    public function standingsWithSource(League $league, ?string $season = null, bool $allowFallback = true): array
    {
        $source = $this->getFallbackDriver();

        if (! $league->has_standings) {
            return ['rows' => collect(), 'source' => $source];
        }

        $season = $season ?: $this->seasonFor($league);

        $rows = $this->withFallback(
            $league,
            function (SportsDataProvider $provider) use ($league, $season, &$source) {
                $source = $provider->name();

                return $provider->standings($league, $season);
            },
            ['operation' => 'standings', 'season' => $season],
            $allowFallback,
        );

        return ['rows' => $rows, 'source' => $source];
    }

    /**
     * Berilgan oraliqdagi o'yinlar.
     *
     * $period null bo'lsa — bugundan config('sports_data.fixtures.default_days')
     * kun oldinga. DIQQAT: ESPN scoreboard bitta KUNNI qaytaradi, ya'ni
     * oraliq uzunligi to'g'ridan-to'g'ri so'rovlar soniga aylanadi —
     * shuning uchun max_days bilan cheklanadi.
     *
     * @return Collection<int, DTO\FixtureData>
     */
    public function fixtures(League $league, ?CarbonPeriod $period = null): Collection
    {
        $period ??= $this->defaultPeriod();

        return $this->withFallback(
            $league,
            fn (SportsDataProvider $provider) => $provider->fixtures($league, $period),
            ['operation' => 'fixtures'],
        );
    }

    /**
     * Jonli efirdagi o'yinlar.
     *
     * Har 1-2 daqiqada chaqiriladi, shuning uchun zaxiraga tushish ham
     * arzon bo'lishi kerak — 'computed' tarmoqqa chiqmaydi.
     *
     * @return Collection<int, DTO\FixtureData>
     */
    public function liveScores(League $league): Collection
    {
        return $this->withFallback(
            $league,
            fn (SportsDataProvider $provider) => $provider->liveScores($league),
            ['operation' => 'live'],
        );
    }

    /**
     * Bitta o'yinning batafsil ma'lumoti.
     *
     * Match ligaga bog'langan bo'lsa — shu liganing driveri, aks holda
     * sukut driver ishlatiladi.
     *
     * DIQQAT: Model::preventLazyLoading() yoqilgan, shuning uchun `league`
     * relation'i OLDINDAN yuklangan bo'lishi kerak:
     *   SportMatch::with('league')->find($id)
     * Yuklanmagan bo'lsa — lazy load qilib exception chiqarmaymiz, balki
     * sukut driverga tushamiz va ogohlantiramiz.
     */
    public function matchDetail(SportMatch $match): ?MatchDetailData
    {
        $league = $this->leagueOf($match);

        if (! $league instanceof League) {
            return $this->driver()->matchDetail($match);
        }

        return $this->withFallback(
            $league,
            fn (SportsDataProvider $provider) => $provider->matchDetail($match),
            ['operation' => 'detail', 'match_id' => $match->id],
        );
    }

    /* ─────────────────────────────────────────────────────
     * Zaxiraga tushish
     * ───────────────────────────────────────────────────── */

    /**
     * $fn ni liga driveri bilan bajaradi; ProviderException otilsa —
     * zaxira driver bilan QAYTA bajaradi.
     *
     * NEGA MAJBURIY: ESPN hujjatlashtirilmagan endpoint. U formatni
     * o'zgartirsa yoki yopilsa, butun sayt bo'sh jadval ko'rsatmasligi kerak.
     *
     * Zaxiraga tushish Log::error ga tushadi (warning emas) — bu NORMAL
     * holat emas, monitoring ko'rishi va kimdir driverni tuzatishi kerak.
     *
     * Zaxira ham xato bersa — exception yuqoriga otiladi. Jimgina bo'sh
     * natija qaytarish TAQIQLANGAN: sinxron komandasi uni "liga bo'shab
     * qolibdi" deb tushunib, bazadagi haqiqiy jadvalni o'chirib yuborishi
     * mumkin.
     *
     * @template TReturn
     *
     * @param  callable(SportsDataProvider, League): TReturn  $fn
     * @param  array<string, mixed>  $context  Log uchun qo'shimcha ma'lumot
     * @param  bool  $allowFallback  false — ogohlantirish baribir ketadi, lekin
     *                               zaxira o'rniga xato yuqoriga otiladi
     * @return TReturn
     *
     * @throws ProviderException
     */
    public function withFallback(League $league, callable $fn, array $context = [], bool $allowFallback = true)
    {
        $provider = $this->forLeague($league);
        $fallback = $this->getFallbackDriver();

        // forLeague() driver sozlanmagan yoki kod noto'g'ri bo'lsa zaxirani
        // O'ZI qaytaradi — u holda ham ruxsatsiz zaxira ishlatilmasin.
        if (! $allowFallback
            && $provider->name() === $fallback
            && $this->normalizeName($league->provider ?: $this->getDefaultDriver()) !== $fallback) {
            throw new ProviderException(
                "Liga driveri ishlamayapti: [{$league->provider}], zaxiraga ruxsat berilmagan",
                array_merge($context, ['league' => $league->slug, 'reason' => 'fallback_not_allowed']),
            );
        }

        try {
            return $fn($provider, $league);
        } catch (RateLimitedException $e) {
            // ─────────────── JONLI SINOVDA TOPILGAN XATO ───────────────
            // So'rov chegarasida ZAXIRAGA TUSHMAYMIZ — xatoni yuqoriga
            // otamiz. Ikki sabab:
            //
            //  1. Bu VAQTINCHALIK holat: manba singani emas, shunchaki
            //     navbat kelmagani. Zaxiraga tushish esa "asosiy manba
            //     yiqildi" degan signal beradi va Telegram'ga bekorga
            //     ogohlantirish yuboradi.
            //  2. `computed` driveri fixture'ni BAZADAGI `matches` dan
            //     o'qiydi — ya'ni biz aynan to'ldirmoqchi bo'lgan
            //     jadvaldan. Chegaraga urilganda u bo'sh ro'yxat qaytarardi
            //     va `matches:fetch` buni "✔ NBA: 0 ta o'yin" deb, NOSOZLIKNI
            //     MUVAFFAQIYAT BELGISI BILAN ko'rsatardi. 16 liga × 7 kun =
            //     112 so'rov, chegara 30/daqiqa — demak bu HAR BIR to'liq
            //     yurishda takrorlanardi.
            //
            // PoliteClient endi o'z chegaramiz uchun KUTADI, shuning uchun bu
            // yergacha faqat kutish haqiqatan uzun bo'lganda yetib kelinadi.
            Log::error('SportsData: so\'rov chegarasi — zaxiraga TUSHILMADI, xato yuqoriga otildi', array_merge(
                $e->context(),
                $context,
                ['league_id' => $league->id, 'league' => $league->slug, 'provider' => $provider->name()],
            ));

            throw $e;
        } catch (SeasonMismatchException $e) {
            // Manba SOG'LOM, faqat mavsum boshqa: "manba yiqildi" signali ham,
            // zaxira hisob ham bu yerda noto'g'ri bo'lardi.
            throw $e;
        } catch (ProviderException $e) {
            // Allaqachon zaxirada edik — tushadigan joy qolmadi
            if ($provider->name() === $fallback) {
                throw $e;
            }

            $logContext = array_merge(
                $e->context(),
                $context,
                [
                    'league_id' => $league->id,
                    'league' => $league->slug,
                    'provider' => $provider->name(),
                    'fallback' => $fallback,
                    'message' => $e->getMessage(),
                ],
            );

            Log::error($allowFallback
                ? 'SportsData: asosiy manba ishlamadi, zaxira driver ishga tushdi'
                : 'SportsData: asosiy manba ishlamadi, zaxira ataylab ishlatilmadi', $logContext);

            // Ogohlantirish — ESPN hujjatlashtirilmagan endpoint, istalgan kuni
            // o'zgarishi mumkin. Zaxiraga tushish "ishlashda davom etdik" demak,
            // lekin bu JIMGINA sodir bo'lmasligi kerak: aks holda sayt oylab
            // hisoblangan ma'lumot bilan ishlab, hech kim bilmay qolardi —
            // aynan shu loyihani o'ldirgan naqsh.
            app(AlertService::class)->providerBroken(
                $provider->name(),
                $e->getMessage(),
                $logContext,
            );

            if (! $allowFallback) {
                throw $e;
            }

            return $fn($this->driver($fallback), $league);
        }
    }

    /* ─────────────────────────────────────────────────────
     * Sozlama yordamchilari
     * ───────────────────────────────────────────────────── */

    public function getDefaultDriver(): string
    {
        return (string) config('sports_data.default', 'espn');
    }

    public function getFallbackDriver(): string
    {
        return (string) config('sports_data.fallback', 'computed');
    }

    /**
     * Shu nomdagi driver konfiguratsiyada bormi?
     */
    public function hasDriver(string $name): bool
    {
        $name = $this->normalizeName($name);

        return isset($this->customCreators[$name])
            || is_array(config("sports_data.providers.{$name}"));
    }

    /**
     * Maxsus driver qo'shish — testlarda soxta provider ulash uchun.
     *
     * @param  Closure(Container, array<string, mixed>): SportsDataProvider  $callback
     */
    public function extend(string $name, Closure $callback): static
    {
        $name = $this->normalizeName($name);

        $this->customCreators[$name] = $callback;
        unset($this->drivers[$name]);

        return $this;
    }

    /**
     * Qurilgan driverlarni unutish (test izolyatsiyasi uchun).
     */
    public function forgetDrivers(): static
    {
        $this->drivers = [];

        return $this;
    }

    /**
     * Driver sozlamalari massivi.
     *
     * @return array<string, mixed>
     */
    public function configFor(string $name): array
    {
        return (array) config('sports_data.providers.'.$this->normalizeName($name), []);
    }

    /**
     * Ma'lumot turi bo'yicha cache TTL (sekund).
     *
     * $kind: 'standings' | 'fixtures' | 'live' | 'detail'.
     * Providerlar PoliteClient::get($url, $query, $ttl) ga shuni beradi —
     * jonli hisob 20 sekund, jadval esa bir soat yashashi uchun.
     */
    public function cacheTtl(string $name, string $kind, int $default = 60): int
    {
        $ttl = config('sports_data.providers.'.$this->normalizeName($name).".cache.{$kind}");

        return is_numeric($ttl) ? (int) $ttl : $default;
    }

    /**
     * Liga sportining kaliti: 'soccer', 'basketball', 'hockey'...
     *
     * ESPN kodi, bo'lmasa sports_category_id bo'yicha aniqlanadi — `sport` relation'ini
     * yuklash SHART EMAS (preventLazyLoading bilan muammo bo'lmasin).
     */
    public function sportKey(League $league): string
    {
        $keys = (array) config('sports_data.sport_keys', []);

        return (string) ($league->espnSportKey() ?? $keys[$league->sports_category_id] ?? 'default');
    }

    /**
     * Shu liga uchun ochko qoidasi: ['win' => 3, 'draw' => 1, 'loss' => 0].
     *
     * @return array<string, int|float>
     */
    public function pointsRules(League $league): array
    {
        $rules = (array) config('sports_data.points', []);

        return (array) ($rules[$this->sportKey($league)] ?? $rules['default'] ?? []);
    }

    /**
     * Shu liga uchun saralash ketma-ketligi: ['points:desc', 'goal_diff:desc'].
     *
     * `leagues.tiebreakers` JSON ustuni config'dagi sukut qiymatdan USTUN
     * turadi — liga o'z qoidasini (masalan shaxsiy uchrashuvlar) belgilay olsin.
     *
     * @return array<int, string>
     */
    public function tiebreakers(League $league): array
    {
        if (is_array($league->tiebreakers) && $league->tiebreakers !== []) {
            return array_values($league->tiebreakers);
        }

        $all = (array) config('sports_data.tiebreakers', []);

        return array_values((array) ($all[$this->sportKey($league)] ?? $all['default'] ?? []));
    }

    /**
     * Liganing joriy mavsumi.
     *
     * `current_season` to'ldirilgan bo'lsa — o'sha. Aks holda sana bo'yicha
     * hisoblanadi: futbol/basketbol/hokkey/NFL mavsumi ikki yilga cho'ziladi
     * ("2026-2027"), beysbol esa bitta yil ichida tugaydi ("2026").
     */
    public function seasonFor(League $league): string
    {
        if (filled($league->current_season)) {
            return (string) $league->current_season;
        }

        $splitSports = (array) config('sports_data.season.split_year_sports', []);
        $startMonth = (int) config('sports_data.season.start_month', 7);
        $now = CarbonImmutable::now();

        if (! in_array($league->sports_category_id, $splitSports, true)) {
            return (string) $now->year;
        }

        // Iyuldan keyin — yangi mavsum boshlandi; undan oldin — o'tgan yilniki
        $startYear = $now->month >= $startMonth ? $now->year : $now->year - 1;

        return $startYear.'-'.($startYear + 1);
    }

    /* ─────────────────────────────────────────────────────
     * Ichki
     * ───────────────────────────────────────────────────── */

    /**
     * Driverni config bo'yicha quradi.
     *
     * PoliteClient driverga KONTEKSTUAL bog'lanish orqali beriladi: har bir
     * provider o'z hostining rate_limit/timeout sozlamalari bilan tayyor
     * klient oladi. Shunda Wikipedia'ga daqiqasiga 10 ta, ESPN'ga 30 ta
     * so'rov chegarasi alohida ishlaydi.
     *
     * @throws ProviderException
     */
    protected function resolve(string $name): SportsDataProvider
    {
        $config = $this->configFor($name);

        if (isset($this->customCreators[$name])) {
            return $this->verify($name, $this->customCreators[$name]($this->app, $config));
        }

        if ($config === []) {
            throw new ProviderException(
                "SportsData driveri sozlanmagan: [{$name}] — config/sports_data.php ga qarang",
                ['driver' => $name, 'reason' => 'driver_not_configured'],
            );
        }

        $class = $config['class'] ?? null;

        if (! is_string($class) || ! class_exists($class)) {
            throw new ProviderException(
                "SportsData driver klassi topilmadi: [{$name}] => ".var_export($class, true),
                ['driver' => $name, 'class' => $class, 'reason' => 'class_not_found'],
            );
        }

        $client = $this->makeClient($name, $config);

        // Provider konstruktorida PoliteClient type-hint qilingan bo'lsa —
        // aynan shu driver uchun sozlangan nusxa tushadi
        $this->app->when($class)
            ->needs(PoliteClient::class)
            ->give(fn () => $client);

        // $config va $client nomli parametrlar bo'lsa to'ldiriladi; bo'lmasa
        // Laravel ularni e'tiborsiz qoldiradi
        $instance = $this->app->make($class, [
            'config' => $config,
            'client' => $client,
        ]);

        return $this->verify($name, $instance);
    }

    /**
     * Shu driver uchun sozlangan HTTP klient.
     *
     * @param  array<string, mixed>  $config
     */
    protected function makeClient(string $name, array $config): PoliteClient
    {
        return new PoliteClient(
            perMinute: (int) ($config['rate_limit'] ?? 20),
            maxRetries: (int) ($config['retries'] ?? 3),
            timeout: (int) ($config['timeout'] ?? 15),
            defaultTtl: $this->cacheTtl($name, 'fixtures'),
            userAgent: (string) config('sports_data.user_agent', PoliteClient::USER_AGENT),
            maxWaitSeconds: (int) ($config['max_wait_seconds'] ?? 65),
        );
    }

    /**
     * Driver haqiqatan ham shartnomani bajaradimi va nomi config kaliti
     * bilan mos keladimi.
     *
     * Nom mosligi MUHIM: `standings.source` va `leagues.provider` ustunlariga
     * aynan `name()` yoziladi. Agar EspnProvider::name() 'espn' emas,
     * 'ESPN' qaytarsa — zaxiraga tushish tekshiruvi (`name() === $fallback`)
     * buzilib, cheksiz qayta urinish paydo bo'lishi mumkin.
     *
     * @throws ProviderException
     */
    protected function verify(string $name, mixed $instance): SportsDataProvider
    {
        if (! $instance instanceof SportsDataProvider) {
            throw new ProviderException(
                "SportsData driveri [{$name}] SportsDataProvider interfeysini bajarmaydi: "
                    .(is_object($instance) ? $instance::class : gettype($instance)),
                ['driver' => $name, 'reason' => 'invalid_contract'],
            );
        }

        if ($instance->name() !== $name) {
            Log::warning('SportsData: driver nomi config kaliti bilan mos emas', [
                'config_key' => $name,
                'driver_name' => $instance->name(),
                'class' => $instance::class,
            ]);
        }

        return $instance;
    }

    /**
     * Match'ning ligasi — faqat ALLAQACHON yuklangan relation'dan.
     *
     * preventLazyLoading yoqilgani uchun bu yerda `$match->league` ni
     * shunchaki o'qish mumkin emas: dev'da exception, prod'da esa N+1.
     */
    protected function leagueOf(SportMatch $match): ?League
    {
        if (! $match->league_id) {
            return null;
        }

        if (! $match->relationLoaded('league')) {
            Log::warning('SportsData: match uchun league relation yuklanmagan, sukut driver ishlatilmoqda', [
                'match_id' => $match->id,
                'league_id' => $match->league_id,
                'hint' => 'SportMatch::with(\'league\') bilan yuklang',
            ]);

            return null;
        }

        $league = $match->getRelation('league');

        return $league instanceof League ? $league : null;
    }

    /**
     * fixtures() uchun sukut oraliq: bugundan N kun oldinga.
     */
    protected function defaultPeriod(): CarbonPeriod
    {
        $days = (int) config('sports_data.fixtures.default_days', 7);
        $max = (int) config('sports_data.fixtures.max_days', 30);
        $days = max(1, min($days, $max));

        return CarbonPeriod::create(
            CarbonImmutable::today(),
            CarbonImmutable::today()->addDays($days - 1),
        );
    }

    /**
     * Driver nomi har doim kichik harfda — `leagues.provider` ustuniga
     * qo'lda 'ESPN' deb yozib qo'yilishi mumkin.
     */
    protected function normalizeName(string $name): string
    {
        return strtolower(trim($name));
    }
}
