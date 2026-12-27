<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\League;
use App\Models\News;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Services\LanguageService;
use App\Services\Live\LiveScoreboard;
use App\Services\SeoService;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    /**
     * Bosh sahifadagi turnir jadvali vidjetining cache kaliti.
     *
     * KONSTANTA, chunki uni UCH joy tozalashi kerak: SitemapCacheObserver
     * (model hodisalarida), `standings:sync` va `standings:compute` (ular
     * `upsert()` ishlatadi — upsert model hodisasini OTMAYDI). Satrni har
     * joyda qo'lda yozsak, biri yangilanmay qolib vidjet eskirardi.
     */
    public const CACHE_KEY_STANDINGS = 'home.standings';

    public function __construct(
        protected LanguageService $languageService,
        protected SeoService $seoService,
        protected LiveScoreboard $liveScoreboard,
    ) {}

    public function __invoke(string $locale)
    {
        $langId = $this->languageService->getIdByCode($locale);

        // Live Now — active channels with streams (cache 2 min)
        $liveNow = Cache::remember("home.live.{$locale}", 120, fn () => Channel::watchable()
            ->with('sport:id,name,slug,icon')
            ->limit(8)
            ->get()
        );

        // Featured / Live Matches (cache 1 min — live data changes fast)
        $featuredMatches = Cache::remember('home.matches', 60, fn () => SportMatch::query()
            // Boshlanib ketgan-u holati yangilanmagan o'yin sahifa boshida "kelgusi"
            // bo'lib turib qolmasin; 15 daqiqa — hisob yangilanishini kutish uchun.
            ->where(fn ($q) => $q->where('status', 'live')
                ->orWhere(fn ($q2) => $q2->where('status', 'scheduled')->where('kickoff_at', '>', now()->subMinutes(15))))
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")
            ->orderBy('kickoff_at')
            ->limit(6)
            ->get()
        );

        // Latest News with current locale translations (cache 5 min)
        $latestNews = Cache::remember("home.news.{$locale}", 300, fn () => News::published()
            ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at')
            ->limit(6)
            ->get()
        );

        // Featured News (cache 5 min)
        $featuredNews = Cache::remember("home.featured.{$locale}", 300, fn () => News::published()
            ->featured()
            ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at')
            ->first()
        );

        // Sports Categories (cache 1 hour) — HAMMA faol sport: yangiligi yo'g'i
        // yashirilsa, yangi o'rnatishda 20 tadan 3 tasi ko'rinib qolardi
        $sportsCategories = Cache::remember('home.categories', 3600, fn () => SportsCategory::active()
            ->orderBy('sort_order')
            ->get()
        );

        // Turnir jadvali vidjeti — TOP 5 qator (cache 5 daqiqa)
        //
        // TANLOV: BITTA liga (sort_order bo'yicha birinchisi), bir nechta ligadan
        // 5 tadan EMAS. Sabablari:
        //   1. Bosh sahifa allaqachon uzun — bir nechta mini-jadval uni cho'zadi;
        //   2. Har bir qo'shimcha liga alohida so'rov degani (mavsumni aniqlash +
        //      qatorlar), vidjetning narxi kontentidan qimmatga tushardi;
        //   3. "Hamma liga" ehtiyoji uchun /standings sahifasi allaqachon bor.
        //
        // Cache kaliti ATAYIN tilga bog'lanmagan ('home.matches' va
        // 'home.categories' kabi): cache'da faqat Standing/League modellari
        // saqlanadi, ulardagi nomlar xom ustunlardan keladi. Tarjima qilinadigan
        // yagona narsa — ustun sarlavhalari, ular esa view'da, cache'dan
        // TASHQARIDA hosil bo'ladi.
        $standingsWidget = $this->cached(self::CACHE_KEY_STANDINGS, 300, function (): array {
            // Jadvali BO'SH liga tanlanmasligi kerak — aks holda vidjet
            // "sarlavha bor, jadval yo'q" holatiga tushardi.
            $league = League::active()
                ->withStandings()
                ->whereHas('standings')
                ->orderBy('sort_order')
                ->first(['id', 'slug', 'name', 'sports_category_id', 'provider_code', 'tiebreakers']);

            if (! $league) {
                return ['league' => null, 'groups' => null];
            }

            // Eng so'nggi mavjud mavsum BAZADAN olinadi — provider'ga murojaat
            // qilinmaydi (StandingsController'dagi qoida: ko'rsatish ≠ sinxronlash).
            $season = Standing::where('league_id', $league->id)->max('season');

            // ordered() 'group' → 'position' bo'yicha saralaydi, shuning uchun
            // limit(5) birinchi guruhning top-5 ini beradi (guruhsiz ligada
            // 'group' = '' bo'lgani uchun bu oddiy top-5).
            // preventLazyLoading yoqilgan — team'ni eager-load qilamiz.
            $rows = Standing::where('league_id', $league->id)
                ->when($season !== null, fn ($q) => $q->where('season', $season))
                ->ordered()
                ->with('team:id,name,short_name,slug,logo')
                ->limit(5)
                ->get();

            return [
                'league' => $league,
                'groups' => $rows->isEmpty() ? null : $rows->groupBy('group'),
            ];
        });

        /** @var Collection<string, Collection<int, Standing>>|null $homeStandings */
        $homeStandings = $standingsWidget['groups'];
        $homeStandingsLeague = $standingsWidget['league'];

        // Jonli skorbord — BIRINCHI chizish serverda.
        //
        // Vidjetni bo'sh yuborib, keyin JS bilan to'ldirish mumkin edi, lekin
        // unda sahifa ochilganda bir lahza bo'sh quti ko'rinardi va JS'siz
        // brauzer hamda qidiruv tizimlari hech narsa ko'rmasdi. Payload
        // o'zi 30 soniya kesh'langan (LiveScoreboard::TTL), ya'ni bu
        // qo'shimcha so'rov emas — Alpine faqat KEYINGI yangilashlarni oladi.
        $liveScoreboard = $this->liveScoreboard->payload();

        // SEO
        $seo = $this->seoService->meta(
            __('Live Sports TV & News'),
            __('Watch live sports channels and read the latest sports news on SPORTTV.PRO'),
        );
        $hreflangs = $this->seoService->hreflangsForRoute('home');

        return view('pages.home', compact(
            'liveNow',
            'featuredMatches',
            'latestNews',
            'featuredNews',
            'sportsCategories',
            'homeStandings',
            'homeStandingsLeague',
            'liveScoreboard',
            'seo',
            'hreflangs',
        ));
    }

    /**
     * Cache::remember o'rnini bosuvchi — BO'SH/null natijani ham saqlaydi.
     *
     * Cache::remember callback null qaytarsa uni "cache'da yo'q" deb biladi va
     * har bir sahifa ko'rinishida so'rovni QAYTA bajaradi (yuqoridagi
     * 'home.featured' kalitida aynan shu muammo bor: featured maqola bo'lmasa
     * cache hech qachon ishlamaydi). Sentinel obyekt "yo'q" va "bo'sh"
     * holatlarini ajratadi.
     *
     * StandingsController::cached() bilan bir xil naqsh — umumiy trait'ga
     * chiqarish kerak, lekin bu ikkala controller tashqarisidagi o'zgarish.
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
