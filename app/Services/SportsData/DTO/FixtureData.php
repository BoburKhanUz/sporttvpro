<?php

namespace App\Services\SportsData\DTO;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Bitta o'yin (kelajakdagi, jonli yoki tugagan) — provider javobining
 * normallashtirilgan ko'rinishi.
 *
 * ESPN manbasi: `/scoreboard?dates=YYYYMMDD` → `events[].competitions[0]`
 * (`competitors[]`, `status.type.state`, `status.displayClock`, `venue`, `season`).
 *
 * Bu DTO `matches` jadvalining MATN ustunlariga (home_team, away_team, league)
 * mos keladi; FK'lar (league_id, home_team_id, away_team_id, sports_category_id)
 * sinxron komandasida Team::matchByName() orqali hal qilinadi.
 */
final readonly class FixtureData
{
    /** Boshlanmagan o'yin. ESPN: `status.type.state === 'pre'`. */
    public const STATUS_SCHEDULED = 'scheduled';

    /** Jonli efirda. ESPN: `state === 'in'`. */
    public const STATUS_LIVE = 'live';

    /** Tugagan. ESPN: `state === 'post'` + `completed === true`. */
    public const STATUS_FINISHED = 'finished';

    /** Keyinga surilgan. ESPN: `status.type.name === 'STATUS_POSTPONED'`. */
    public const STATUS_POSTPONED = 'postponed';

    /** Bekor qilingan. ESPN: `STATUS_CANCELED` / `STATUS_ABANDONED`. */
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * `matches.status` ustuniga yozilishi mumkin bo'lgan YAGONA qiymatlar.
     *
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_LIVE,
        self::STATUS_FINISHED,
        self::STATUS_POSTPONED,
        self::STATUS_CANCELLED,
    ];

    public function __construct(
        // Provider'dagi o'yin id'si: "espn:401671800" yoki xom "401671800".
        // `matches.external_id` bilan upsert kaliti sifatida ishlatiladi.
        public string $externalId,

        // Uy egasi nomi — matn: "Arsenal".
        // ESPN: `competitors[homeAway=home].team.displayName`.
        public string $homeTeamName,

        // Mehmon nomi — matn: "Chelsea".
        public string $awayTeamName,

        // Uy egasi logotipi, to'liq URL yoki null.
        // SUKUT QIYMATI YO'Q: keyingi $kickoffAt majburiy, PHP esa
        // majburiy parametrdan oldin ixtiyoriy parametrni taqiqlaydi.
        public ?string $homeTeamLogo,

        // Mehmon logotipi, to'liq URL yoki null.
        public ?string $awayTeamLogo,

        // Boshlanish vaqti — DOIM UTC'ga aylantirilgan bo'lsin.
        // ESPN `date` ni ISO-8601 Z formatida beradi: Carbon::parse($date)->utc().
        // Tip CarbonInterface — Carbon ham, CarbonImmutable ham, Laravel'ning
        // Illuminate\Support\Carbon'i ham to'g'ri keladi.
        public CarbonInterface $kickoffAt,

        // self::STATUSES dan BIRI. Xom holatni self::normalizeStatus() orqali
        // normallashtiring — har bir driver o'z xaritasini yozmasin.
        public string $status,

        // Uy egasi hisobi. Boshlanmagan o'yinda null — 0 EMAS!
        // (0:0 durrang bilan "hali o'ynalmagan" ni farqlash uchun.)
        public ?int $homeScore = null,

        // Mehmon hisobi yoki null.
        public ?int $awayScore = null,

        // Jonli o'yin daqiqasi (futbol: 1-90+; NBA/NFL'da null — u yerda chorak bor).
        // Faqat $status === 'live' bo'lganda ma'noga ega.
        public ?int $minute = null,

        // Liga nomi — matn: "Premier League". Eski `matches.league` ustuni uchun;
        // FK (league_id) chaqiruvchi tomonda qo'yiladi.
        public ?string $league = null,

        // Tur: "Matchday 17", "Quarterfinal" (ustun maks. 50 belgi).
        public ?string $round = null,

        // Stadion: "Emirates Stadium". ESPN: `competitions[0].venue.fullName`.
        public ?string $venue = null,

        // Mavsum: "2026-2027" yoki "2026" (ustun maks. 20 belgi).
        // League::$current_season bilan BIR XIL formatda bo'lsin.
        public ?string $season = null,
    ) {}

    /**
     * SportMatch modeliga upsert/updateOrCreate qilish uchun massiv.
     * Kalitlar `matches` jadvalining ustun nomlari bilan BIR XIL.
     *
     * Bu yerda YO'Q (chaqiruvchi qo'shadi): external_source, sports_category_id,
     * league_id, home_team_id, away_team_id, channel_id, slug.
     *
     * Eski `score` matn ustuni ham to'ldiriladi — bosqichma-bosqich o'tish uchun
     * (view'lar hali o'sha ustunni o'qiydi, Faza 5 oxirida olib tashlanadi).
     *
     * @return array<string, int|string|CarbonInterface|null>
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'home_team' => $this->homeTeamName,
            'away_team' => $this->awayTeamName,
            'home_team_logo' => $this->homeTeamLogo,
            'away_team_logo' => $this->awayTeamLogo,
            'league' => $this->league,
            'venue' => $this->venue,
            'kickoff_at' => $this->kickoffAt,
            'status' => $this->status,
            'score' => $this->scoreText(),
            'home_score' => $this->homeScore,
            'away_score' => $this->awayScore,
            'season' => $this->season,
            'round' => $this->round,
            'minute' => $this->minute,
        ];
    }

    /**
     * Faqat jonli yangilanishda o'zgaradigan maydonlar — `liveScores()` natijasini
     * yozishda butun qatorni (slug, logo, venue, description) ustiga yozmaslik uchun.
     *
     * @return array<string, int|string|null>
     */
    public function toLiveArray(): array
    {
        return [
            'status' => $this->status,
            'score' => $this->scoreText(),
            'home_score' => $this->homeScore,
            'away_score' => $this->awayScore,
            'minute' => $this->minute,
        ];
    }

    /** Eski `matches.score` ustuni uchun "2-1"; hisob yo'q bo'lsa null. */
    public function scoreText(): ?string
    {
        return $this->hasScore() ? $this->homeScore.'-'.$this->awayScore : null;
    }

    public function hasScore(): bool
    {
        return $this->homeScore !== null && $this->awayScore !== null;
    }

    public function isLive(): bool
    {
        return $this->status === self::STATUS_LIVE;
    }

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    /** Surilgan yoki bekor qilingan — bunday o'yin turnir jadvaliga hisoblanmaydi. */
    public function isOff(): bool
    {
        return in_array($this->status, [self::STATUS_POSTPONED, self::STATUS_CANCELLED], true);
    }

    /**
     * Xom provider holatini self::STATUSES dagi qiymatga keltiradi.
     *
     * BARCHA driverlar SHU metodni ishlatsin — aks holda har bir driver o'z
     * xaritasini yozadi va `matches.status` da bir-biriga mos kelmaydigan
     * qiymatlar paydo bo'ladi.
     *
     * $state — ESPN `status.type.state`: 'pre' | 'in' | 'post'.
     * $name  — ESPN `status.type.name`: 'STATUS_POSTPONED' va h.k. Surish/bekor
     *          qilish holatlari FAQAT shu maydonda ko'rinadi, `state` da emas.
     * $kickoffAt — holat noma'lum bo'lsa zaxira mezoni: vaqt o'tib ketgan bo'lsa
     *          'finished', aks holda 'scheduled'. Auditdagi topilma: bu argumentsiz
     *          noma'lum holat har sinxronda 'scheduled' ga qaytib, status tebranadi.
     */
    public static function normalizeStatus(
        ?string $state,
        ?string $name = null,
        ?CarbonInterface $kickoffAt = null,
    ): string {
        $name = Str::upper((string) $name);

        // Surish/bekor qilish `state` da ko'rinmaydi — avval `name` ni tekshiramiz
        if (str_contains($name, 'POSTPONED') || str_contains($name, 'DELAYED')) {
            return self::STATUS_POSTPONED;
        }

        if (str_contains($name, 'CANCEL') || str_contains($name, 'ABANDON') || str_contains($name, 'FORFEIT')) {
            return self::STATUS_CANCELLED;
        }

        return match (Str::lower((string) $state)) {
            'pre', 'scheduled' => self::STATUS_SCHEDULED,
            'in', 'live', 'inprogress' => self::STATUS_LIVE,
            'post', 'final', 'finished' => self::STATUS_FINISHED,
            // Noma'lum holat — kickoff vaqtiga qarab hal qilamiz
            default => $kickoffAt?->isPast() ? self::STATUS_FINISHED : self::STATUS_SCHEDULED,
        };
    }

    public static function isValidStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }
}
