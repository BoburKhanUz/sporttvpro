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

    /* ─────────────────────────────────────────────────────
     * Ko'rsatishga tayyor shakl — shablon XOM tuzilmani bilmasin
     * ───────────────────────────────────────────────────── */

    /**
     * ESPN `keyEvents[]` ni voqealar lentasiga aylantiradi.
     *
     * NEGA AYNAN SHU YERDA: shablon `$detail` sifatida aynan SHU DTO ni
     * oladi (MatchController::matchDetail()), Eloquent modelini EMAS.
     * Normallashtirishni blade ichida yozsak, shablon ESPN tuzilmasiga
     * bog'lanib qolardi (`type.text`, `clock.displayValue`,
     * `participants[].athlete.displayName`) va manba o'zgarganda tuzatish
     * view'dan qidirilardi.
     *
     * SHOVQIN OLIB TASHLANADI: "Start Delay" / "End Delay" kabi texnik
     * yozuvlar (bitta o'yinda 12 tagacha) foydalanuvchiga hech narsa
     * bermaydi, lekin lentani bosib ketadi. Jonli sinovda 32 ta xom
     * yozuvdan 20 tasi qoldi.
     *
     * @return list<array{minute: string, type: string, icon: string, title: string, team: ?string, players: list<string>, highlight: bool}>
     */
    public function timeline(): array
    {
        $out = [];

        foreach ($this->events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $raw = trim((string) data_get($event, 'type.text', ''));

            if ($raw === '' || self::isNoise($raw)) {
                continue;
            }

            $kind = self::classify($raw, (bool) data_get($event, 'scoringPlay', false));

            $players = [];
            foreach ((array) data_get($event, 'participants', []) as $participant) {
                $name = trim((string) data_get($participant, 'athlete.displayName', ''));

                if ($name !== '') {
                    $players[] = $name;
                }
            }

            $team = trim((string) data_get($event, 'team.displayName', ''));

            $out[] = [
                'minute' => trim((string) data_get($event, 'clock.displayValue', '')),
                'type' => $kind,
                'icon' => self::ICONS[$kind] ?? 'fa-circle',
                // `shortText` qisqaroq va o'qishga qulayroq; bo'lmasa turi.
                'title' => trim((string) data_get($event, 'shortText', '')) ?: $raw,
                'team' => $team !== '' ? $team : null,
                'players' => $players,
                // Gol va qizil kartochka lentada ajralib tursin.
                'highlight' => in_array($kind, ['goal', 'own-goal', 'red-card'], true),
            ];
        }

        return $out;
    }

    /** Lentada ko'rsatilmaydigan texnik yozuvlar. */
    private static function isNoise(string $type): bool
    {
        $needle = mb_strtolower($type);

        foreach (['delay', 'var decision', 'official'] as $noise) {
            if (str_contains($needle, $noise)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ESPN matnini BARQAROR ichki turga aylantiradi.
     *
     * Shablondagi rang va ikonka shu turga bog'lanadi, ESPN matniga emas —
     * manba so'zni o'zgartirsa ham ko'rinish buzilmaydi.
     */
    private static function classify(string $type, bool $scoring): string
    {
        $t = mb_strtolower($type);

        return match (true) {
            str_contains($t, 'own goal') => 'own-goal',
            str_contains($t, 'penalty') && str_contains($t, 'miss') => 'penalty-miss',
            $scoring || str_contains($t, 'goal') => 'goal',
            str_contains($t, 'yellow') => 'yellow-card',
            str_contains($t, 'red') => 'red-card',
            str_contains($t, 'substitution') => 'substitution',
            str_contains($t, 'kickoff') => 'kickoff',
            str_contains($t, 'halftime') => 'halftime',
            str_contains($t, 'end') => 'end',
            default => 'other',
        };
    }

    /** Ichki tur → Font Awesome ikonkasi. */
    private const ICONS = [
        'goal' => 'fa-futbol',
        'own-goal' => 'fa-futbol',
        'penalty-miss' => 'fa-ban',
        'yellow-card' => 'fa-square',
        'red-card' => 'fa-square',
        'substitution' => 'fa-right-left',
        'kickoff' => 'fa-play',
        'halftime' => 'fa-hourglass-half',
        'end' => 'fa-flag-checkered',
        'other' => 'fa-circle',
    ];

    /**
     * ESPN `broadcasts[]` ni ko'rsatishga tayyor ro'yxatga aylantiradi.
     *
     * Bir xil kanal bir necha marta (til va region bo'yicha) kelishi
     * mumkin — nom bo'yicha BIRLASHTIRILADI, aks holda ro'yxat takrorlarga
     * to'lardi.
     *
     * @return list<array{name: string, type: ?string, countries: list<string>}>
     */
    public function broadcastList(): array
    {
        $byName = [];

        foreach ($this->broadcasts as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) (data_get($row, 'media.name')
                ?: data_get($row, 'media.shortName')
                ?: data_get($row, 'media.callLetters', '')));

            if ($name === '') {
                continue;
            }

            $byName[$name] ??= [
                'name' => $name,
                'type' => trim((string) data_get($row, 'type.longName', '')) ?: null,
                'countries' => [],
            ];

            $region = mb_strtoupper(trim((string) data_get($row, 'region', '')));

            if ($region !== '' && ! in_array($region, $byName[$name]['countries'], true)) {
                $byName[$name]['countries'][] = $region;
            }
        }

        return array_values($byName);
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
