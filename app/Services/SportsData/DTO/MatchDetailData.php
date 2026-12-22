<?php

namespace App\Services\SportsData\DTO;

/**
 * Bitta o'yinning batafsil ma'lumoti — match sahifasidagi bloklar uchun.
 *
 * ESPN manbasi: `/summary?event={id}` — aynan shu bloklarni qaytaradi
 * (tasdiqlangan: `rosters`, `lastFiveGames`, `broadcasts`, `standings`,
 * `news`, `videos`, `pickcenter`).
 *
 * MUHIM: maydonlar ataylab `array` — ESPN har bir sport uchun turlicha struktura
 * qaytaradi (futbolda `rosters[].roster[].athlete`, NFL'da `boxscore.players`),
 * shuning uchun qat'iy DTO'ga solish parserni sindiradi. View'lar bu massivlarni
 * `data_get()` bilan o'qisin.
 *
 * Bo'sh blok — bu XATO EMAS: ESPN ko'p ligada sostavni faqat o'yindan ~1 soat
 * oldin beradi. Bo'sh javobni log/alert qilmang (isEmpty() ga qarang).
 */
final readonly class MatchDetailData
{
    /**
     * @param  array<int|string, mixed>  $lineups  Sostavlar — ESPN `rosters[]`.
     * @param  array<int|string, mixed>  $lastFiveGames  Oxirgi 5 o'yin — ESPN `lastFiveGames[]`.
     * @param  array<int|string, mixed>  $broadcasts  Translyatsiyalar — ESPN `broadcasts[]`.
     * @param  array<int|string, mixed>  $standings  Mini jadval — ESPN `standings.groups[]`.
     * @param  array<int|string, mixed>  $events  O'yin voqealari — ESPN `keyEvents[]`.
     * @param  array<int|string, mixed>|null  $odds  Koeffitsiyentlar — ESPN `pickcenter[]`.
     */
    public function __construct(
        // Sostavlar. ESPN: `rosters[]` — har bir element `team` va `roster[]`
        // (`athlete.displayName`, `position.abbreviation`, `starter`, `jersey`, `subbedIn/Out`).
        public array $lineups = [],

        // Ikkala jamoaning oxirgi 5 o'yini. ESPN: `lastFiveGames[]` — `team` +
        // `events[]` (`score`, `gameResult`, `opponent`). H2H va forma bloki uchun.
        public array $lastFiveGames = [],

        // Translyatsiya qiluvchilar. ESPN: `broadcasts[]` — `market`,
        // `media.shortName`, `lang`, `region`. Saytdagi kanallarga moslashtirish uchun.
        public array $broadcasts = [],

        // O'yin kontekstidagi mini turnir jadvali.
        // ESPN: `standings.groups[].standings.entries[]`.
        // DIQQAT: bu XOM massiv — StandingRow[] EMAS. To'liq va normallashtirilgan
        // jadval kerak bo'lsa SportsDataProvider::standings() ishlatilsin.
        public array $standings = [],

        // Voqealar: gollar, kartochkalar, almashtirishlar. ESPN: `keyEvents[]` /
        // `commentary[]` — `clock.displayValue`, `type.text`, `athletesInvolved[]`.
        public array $events = [],

        // Bukmeker koeffitsiyentlari. ESPN: `pickcenter[]` — `provider.name`,
        // `homeTeamOdds`, `overUnder`, `spread`. null = provider bermadi.
        // Qonuniy sabablarga ko'ra ba'zi hududlarda ko'rsatilmasligi mumkin —
        // shuning uchun bo'sh massiv emas, alohida nullable maydon.
        public ?array $odds = null,

        // Ikki jamoaning o'zaro uchrashuvlari (head-to-head).
        // ESPN: `seasonseries[]` — jonli tekshirilgan (2026-12-22), tuzilishi:
        //   summary       "AVL leads series 3-0-2"
        //   seriesScore   "3-2-0"
        //   shortSummary  "Last 5 Matchups"
        //   events[]      har birida `date`, `statusType`, va `competitors[]`
        //                 (`homeAway`, `score`, `winner`, `team.displayName`)
        // DIQQAT: `lastFiveGames` dan FARQ QILADI — u har bir jamoaning
        // IXTIYORIY raqibga qarshi oxirgi 5 o'yini, bu esa faqat shu IKKI
        // jamoa o'rtasidagi uchrashuvlar.
        public array $h2h = [],
    ) {}

    /**
     * Hech bir blok to'lmagan — provider javob berdi, lekin foydali narsa yo'q.
     * Controller shunga qarab "ma'lumot hali yo'q" holatini ko'rsatadi.
     * Bu XATO EMAS — log/alert qilinmasin.
     */
    public function isEmpty(): bool
    {
        // lineups uchun hasLineups() — chunki ESPN o'yinchisiz "jamoa qobig'ini"
        // ham qaytaradi va sodda `=== []` tekshiruvi uni to'la deb hisoblardi
        return ! $this->hasLineups()
            && $this->lastFiveGames === []
            && $this->broadcasts === []
            && $this->standings === []
            && $this->events === []
            && $this->h2h === []
            && ($this->odds === null || $this->odds === []);
    }

    /**
     * Sostavda HAQIQATAN o'yinchi bormi.
     *
     * DIQQAT: `lineups !== []` ni tekshirish YETARLI EMAS. ESPN kelajakdagi
     * o'yinda ham `rosters` massivini qaytaradi — ichida har bir jamoa uchun
     * bittadan element bo'ladi, lekin `roster` kaliti UMUMAN BO'LMAYDI
     * (jonli tekshirilgan 2026-12-22: 2 ta element, 0 ta o'yinchi).
     * Sodda tekshiruv natijasida sahifada bo'sh sostav bloki chiqardi.
     */
    public function hasLineups(): bool
    {
        foreach ($this->lineups as $team) {
            if (! is_array($team)) {
                continue;
            }

            // Futbol: rosters[].roster[] · ba'zi sportlarda athletes[]
            $players = $team['roster'] ?? $team['athletes'] ?? [];

            if (is_array($players) && $players !== []) {
                return true;
            }
        }

        return false;
    }

    public function hasEvents(): bool
    {
        return $this->events !== [];
    }

    public function hasH2h(): bool
    {
        return $this->h2h !== [];
    }

    public function hasForm(): bool
    {
        return $this->lastFiveGames !== [];
    }

    /**
     * Keshlash yoki JSON ustunga yozish uchun.
     *
     * @return array<string, array<int|string, mixed>|null>
     */
    public function toArray(): array
    {
        return [
            'lineups' => $this->lineups,
            'last_five_games' => $this->lastFiveGames,
            'broadcasts' => $this->broadcasts,
            'standings' => $this->standings,
            'events' => $this->events,
            'odds' => $this->odds,
            'h2h' => $this->h2h,
        ];
    }

    /**
     * toArray() dan qayta tiklash — Cache::remember() ichida saqlangan massivni
     * DTO'ga aylantiradi. camelCase kalitlarni ham qabul qiladi.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            lineups: (array) ($data['lineups'] ?? []),
            lastFiveGames: (array) ($data['last_five_games'] ?? $data['lastFiveGames'] ?? []),
            broadcasts: (array) ($data['broadcasts'] ?? []),
            standings: (array) ($data['standings'] ?? []),
            events: (array) ($data['events'] ?? []),
            odds: isset($data['odds']) ? (array) $data['odds'] : null,
            h2h: (array) ($data['h2h'] ?? []),
        );
    }
}
