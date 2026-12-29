<?php

namespace App\Services\Live;

use App\Models\SportMatch;
use App\Support\LogoUrl;
use Illuminate\Support\Facades\Cache;

/**
 * Jonli skorbord — yengil JSON, API va bosh sahifa vidjeti uchun.
 *
 * ──────────────────── NEGA KESH O'QISH YO'LIDA ────────────────────
 * ROADMAP 6.2 "hisoblarni Redis'ga (DB'ga emas)" deb yozilgan edi. Men
 * ATAYLAB boshqacha qildim va sababini yozib qo'yyapman.
 *
 * YOZISH yo'li allaqachon arzon: `matches:fetch --scores` har 5 daqiqada
 * yuradi, faqat O'ZGARGAN qatorlarni saqlaydi (`isDirty()` tekshiruvi) va
 * bu 16 liga uchun bir necha UPDATE degani. Uni Redis orqali o'tkazib,
 * keyin batch bilan DB'ga yozish faqat YANGI nosozlik yo'lini qo'shardi:
 * Redis yiqilsa hisoblar YO'QOLARDI, DB esa haqiqat manbai bo'lib qolishi
 * kerak.
 *
 * YUK esa O'QISHDA: har bir tomoshabin har 30 soniyada so'rov yuboradi.
 * 500 ta bir vaqtdagi tomoshabin = daqiqasiga 1000 so'rov. Kesh aynan shu
 * yerda kerak — bitta so'rov natijasi 30 soniya hammaga xizmat qiladi.
 *
 * `Cache::` fasadi ishlatiladi, `Redis::` emas: mahalliy muhitda
 * `CACHE_STORE=file`, production'da Redis. Drayverni kod bilmasligi kerak.
 */
class LiveScoreboard
{
    /** Kesh kaliti — literal emas, `SitemapCacheObserver` ham shuni tozalaydi. */
    public const CACHE_KEY = 'live.scoreboard';

    /**
     * Kesh muddati.
     *
     * 30 soniya ataylab: `matches:fetch --scores` har 5 DAQIQADA yuradi,
     * ya'ni undan tez-tez yangilashning ma'nosi yo'q. 30s — kesh bilan
     * manba yangilanishi orasidagi kechikish 30 soniyadan oshmasligini
     * kafolatlaydi va shu bilan birga yukni 10 barobar kamaytiradi.
     */
    public const TTL = 30;

    /**
     * Jonli va yaqin o'yinlar ro'yxati.
     *
     * @return array{updated_at: string, live: list<array<string, mixed>>, upcoming: list<array<string, mixed>>}
     */
    public function payload(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL, fn () => $this->build());
    }

    /** Keshni chetlab o'tib qayta quradi (buyruqlar uchun). */
    public function refresh(): array
    {
        $payload = $this->build();

        Cache::put(self::CACHE_KEY, $payload, self::TTL);

        return $payload;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{updated_at: string, live: list<array<string, mixed>>, upcoming: list<array<string, mixed>>}
     */
    private function build(): array
    {
        // Bitta so'rovda ikkala guruh ham: jonli + keyingi 6 soat.
        // `with()` ochiq — `preventLazyLoading()` yoqilgan.
        //
        // FAQAT HAQIQIY USTUNLAR: bu yerda `logo_url` turgan edi, u esa
        // `Team` ning accessor'i. SQLite noma'lum nomni satr deb qabul qilib
        // xato bermaydi, Postgres esa 42703 bilan yiqiladi — ya'ni jonli
        // o'yin paydo bo'lishi bilan bosh sahifa 500 qaytarardi.
        $matches = SportMatch::query()
            ->with(['homeTeam:id,name', 'awayTeam:id,name', 'league:id,name'])
            ->where(function ($q) {
                $q->where('status', 'live')
                    ->orWhere(fn ($q2) => $q2->where('status', 'scheduled')
                        ->whereBetween('kickoff_at', [now(), now()->addHours(6)])
                    );
            })
            ->orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")
            ->orderBy('kickoff_at')
            ->limit(40)
            ->get();

        $rows = $matches->map(fn (SportMatch $m) => $this->row($m));

        return [
            'updated_at' => now()->toIso8601String(),
            'live' => $rows->where('is_live', true)->values()->all(),
            'upcoming' => $rows->where('is_live', false)->values()->all(),
        ];
    }

    /**
     * Bitta o'yin — ataylab YENGIL.
     *
     * Faqat skorbord chizish uchun kerakli maydonlar. Butun modelni JSON
     * qilib yubormaymiz: javob har 30 soniyada har bir tomoshabinga
     * ketadi, ortiqcha bayt shu yerda ko'payib ketadi.
     *
     * @return array<string, mixed>
     */
    private function row(SportMatch $match): array
    {
        $isLive = $match->status === 'live';

        return [
            'id' => $match->id,
            'slug' => $match->slug,
            'home' => $match->displayHomeTeam(),
            'away' => $match->displayAwayTeam(),
            'home_logo' => LogoUrl::at($match->home_team_logo_url, 16),
            'away_logo' => LogoUrl::at($match->away_team_logo_url, 16),
            'home_score' => $match->home_score,
            'away_score' => $match->away_score,
            'minute' => $isLive ? $match->minute : null,
            'league' => $match->displayLeague(),
            'is_live' => $isLive,
            // ISO8601 — vaqtni brauzer O'Z mintaqasida ko'rsatadi
            // (resources/js/local-time.js bilan bir xil yondashuv).
            'kickoff_at' => $match->kickoff_at?->toIso8601String(),
        ];
    }
}
