<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\Standing;
use App\Services\SeoService;
use App\Services\SportsData\SportsDataManager;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Turnir jadvallari (standings) — ommaviy sahifalar.
 *
 * Ma'lumot bazadan o'qiladi, tashqi provider'ga MUROJAAT QILINMAYDI:
 * sinxronizatsiya `standings:sync` buyrug'ining ishi. Controller faqat
 * ko'rsatadi — shu sabab sahifa provider ishdan chiqqanda ham ochiladi.
 */
class StandingsController extends Controller
{
    /** Cache TTL (sekund) — ro'yxat ham, jadval ham. */
    protected const CACHE_TTL = 600;

    public function __construct(
        protected SeoService $seoService,
        protected SportsDataManager $sportsData,
    ) {}

    /**
     * Jadvali bor ligalar ro'yxati, sport bo'yicha guruhlangan.
     */
    public function index(string $locale)
    {
        // DIQQAT: cache'da XOM liga to'plami saqlanadi, guruhlangan natija emas.
        // Sabab: SportsCategory::$name accessor'i __() orqali tarjima qilinadi,
        // ya'ni guruh kalitlari TILGA BOG'LIQ. Agar guruhlangan holda saqlansak,
        // birinchi til kalitlari boshqa tillarga ham chiqib ketardi.
        $leagues = $this->cached('standings.index', self::CACHE_TTL, fn () => League::active()
            ->withStandings()
            ->with('sport:id,name,icon')
            ->orderBy('sort_order')
            ->get()
        );

        /** @var Collection<string, Collection<int, League>> $leaguesBySport */
        $leaguesBySport = $leagues->groupBy(
            fn (League $league) => $league->sport?->name ?? __('Other'),
        );

        $seo = $this->seoService->meta(
            __('Standings'),
            __('Follow league tables, points, goal difference and form for top football and sports competitions on SPORTTV.PRO'),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('standings.index');

        return view('pages.standings.index', compact('leaguesBySport', 'seo', 'hreflangs'));
    }

    /**
     * Bitta liganing jadvali.
     */
    public function show(string $locale, League $league)
    {
        // Noma'lum/o'chirilgan liga 200 bilan bo'sh sahifa QAYTARMAYDI — 404.
        abort_if(! $league->is_active || ! $league->has_standings, 404);

        $season = $this->resolveSeason($league);
        $data = $this->seasonData($league, $season);

        // Mavsum endigina almashtirilgan, yangi jadval hali kelmagan bo'lsa
        // bo'sh sahifa o'rniga oxirgi bor mavsum ko'rsatiladi. ?season= bilan
        // aniq so'ralganda esa boshqasini ko'rsatish chalg'itardi.
        if ($data['groups']->isEmpty() && $data['seasons'] !== [] && ! request()->filled('season')) {
            $season = $data['seasons'][0];
            $data = $this->seasonData($league, $season);
        }

        /** @var Collection<string, Collection<int, Standing>> $groups */
        $groups = $data['groups'];
        $seasons = $data['seasons'];

        $seo = $this->seoService->meta(
            __(':league Standings', ['league' => $league->name]),
            $league->usesWinPercent()
                ? __('Current :league table: position, played, won, drawn, lost, goal difference and win percentage.', ['league' => $league->name])
                : __('Current :league table: position, played, won, drawn, lost, goal difference and points.', ['league' => $league->name]),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('standings.show', ['league' => $league->slug]);

        return view('pages.standings.show', compact(
            'league', 'groups', 'season', 'seasons', 'seo', 'hreflangs',
        ));
    }

    /**
     * @return array{groups: Collection<string, Collection<int, Standing>>, seasons: list<string>}
     */
    protected function seasonData(League $league, string $season): array
    {
        return $this->cached(
            "standings.{$league->slug}.{$season}",
            self::CACHE_TTL,
            function () use ($league, $season) {
                // preventLazyLoading yoqilgan — team'ni albatta eager-load qilamiz.
                $rows = Standing::where('league_id', $league->id)
                    ->forSeason($season)
                    ->ordered()
                    ->with('team:id,name,short_name,slug,logo')
                    ->get();

                return [
                    // Guruhsiz liga uchun 'group' = '' => kalit ham ''.
                    'groups' => $rows->groupBy('group'),
                    'seasons' => Standing::where('league_id', $league->id)
                        ->distinct()
                        ->orderByDesc('season')
                        ->pluck('season')
                        ->all(),
                ];
            },
        );
    }

    /**
     * ?season= parametri — faqat tozalangan qiymat qabul qilinadi.
     *
     * Qiymat cache kalitiga qo'shilgani uchun filtrsiz o'tkazib bo'lmaydi:
     * aks holda tashqi so'rov cache'ni cheksiz kalit bilan to'ldirishi mumkin.
     */
    protected function resolveSeason(League $league): string
    {
        $requested = request()->query('season');

        if (is_string($requested) && preg_match('/^[A-Za-z0-9\-]{1,20}$/', $requested)) {
            return $requested;
        }

        return $this->sportsData->seasonFor($league);
    }

    /**
     * Cache::remember o'rnini bosuvchi — BO'SH/null natijani ham saqlaydi.
     *
     * Cache::remember `get()` null qaytarsa, uni "cache'da yo'q" deb biladi va
     * callback'ni har safar qayta ishga tushiradi. Bu yerda sentinel obyekt bilan "yo'q" va "bo'sh"
     * holatlari ajratiladi.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    protected function cached(string $key, int $ttl, Closure $callback): mixed
    {
        $sentinel = new \stdClass;
        $value = Cache::get($key, $sentinel);

        if ($value === $sentinel) {
            $value = $callback();
            Cache::put($key, $value, $ttl);
        }

        return $value;
    }
}
