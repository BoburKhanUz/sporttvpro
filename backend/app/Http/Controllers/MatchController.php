<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Stream;
use App\Services\SeoService;
use App\Services\SportsData\DTO\MatchDetailData;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MatchController extends Controller
{
    /** Mini turnir jadvali cache TTL (sekund). */
    protected const MINI_STANDINGS_TTL = 600;

    /** O'ynayotgan jamoa atrofidan olinadigan qatorlar soni (± o'rin). */
    protected const MINI_STANDINGS_SPREAD = 2;

    /** Tafsilot (forma/H2H/sostav) sahifa keshi — tashqi so'rov EMAS, DB o'qishi. */
    protected const MATCH_DETAIL_TTL = 300;

    public function __construct(
        protected SeoService $seoService,
    ) {}

    public function index(string $locale, ?string $sport = null)
    {
        $activeSport = null;
        if ($sport) {
            // Yo'q yoki o'chirilgan sport butun ro'yxatni 200 bilan qaytarmasin:
            // qidiruv tizimi uchun bu cheksiz dublikat sahifa (CategoryController kabi 404).
            $activeSport = SportsCategory::active()->where('slug', $sport)->firstOrFail();
        }

        $liveQuery = SportMatch::live()
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'channels:id,name,slug', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderBy('kickoff_at');

        $upcomingQuery = SportMatch::upcoming()
            ->with(['sport:id,name,icon', 'primaryChannel:id,name,slug', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderBy('kickoff_at')
            ->limit(20);

        if ($activeSport) {
            $liveQuery->where('sports_category_id', $activeSport->id);
            $upcomingQuery->where('sports_category_id', $activeSport->id);
        }

        $liveMatches = $liveQuery->get();
        $upcomingMatches = $upcomingQuery->get();

        // Sana bo'yicha tekis guruhlash (Flashscore uslubi)
        $upcomingByDate = $upcomingMatches
            ->groupBy(fn ($m) => $m->kickoff_at->format('Y-m-d'));

        // Backward compat
        $upcomingByLeague = $upcomingMatches
            ->groupBy(fn (SportMatch $m) => (string) $m->displayLeague())
            ->map(fn ($matches) => [
                'logo' => $matches->first()->league_logo,
                'matches' => $matches,
            ]);

        $sportsCategories = SportsCategory::active()
            ->whereHas('matches', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->withCount(['matches' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            $activeSport ? __('Live :sport Matches', ['sport' => $activeSport->name]) : __('Live Matches'),
            $activeSport
                ? __('Watch live :sport matches on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Watch live sports matches streaming now on SPORTTV.PRO'),
            // Umumiy ro'yxat hech qachon yopilmaydi; bo'sh sport sahifasi esa hech narsa bermaydi
            noindex: $activeSport !== null && $liveMatches->isEmpty() && $upcomingMatches->isEmpty(),
        );
        $hreflangs = $this->seoService->hreflangsForRoute(
            'matches.index',
            $activeSport ? ['sport' => $activeSport->slug] : [],
        );

        return view('pages.match.index', compact('liveMatches', 'upcomingMatches', 'upcomingByLeague', 'upcomingByDate', 'sportsCategories', 'activeSport', 'seo', 'hreflangs'));
    }

    /**
     * Tugagan o'yinlar, kunma-kun. Kun berilmasa — natija bor oxirgi kun:
     * "bugun" ertalab deyarli har doim bo'sh bo'lardi.
     */
    public function results(Request $request, string $locale, ?string $sport = null)
    {
        $activeSport = $sport ? SportsCategory::active()->where('slug', $sport)->firstOrFail() : null;

        $finished = fn () => SportMatch::query()
            ->where('status', 'finished')
            ->when($activeSport, fn ($q) => $q->where('sports_category_id', $activeSport->id));

        $asked = $request->query('date');
        $latest = Carbon::parse($finished()->max('kickoff_at') ?? now())->startOfDay();
        $day = is_string($asked) && Carbon::hasFormat($asked, 'Y-m-d')
            ? Carbon::createFromFormat('!Y-m-d', $asked)
            : $latest;
        $nextDay = $day->copy()->addDay();

        $matches = $finished()
            ->where('kickoff_at', '>=', $day)->where('kickoff_at', '<', $nextDay)
            ->with(['homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            ->orderBy('kickoff_at')->orderBy('id')
            ->get();

        // Tugmalar natijasi yo'q kunlarni sakrab o'tadi — bo'sh sahifa ochilmasin
        $previous = $finished()->where('kickoff_at', '<', $day)->max('kickoff_at');
        $next = $finished()->where('kickoff_at', '>=', $nextDay)->min('kickoff_at');

        // Oxirgi kun manzilsiz sahifaning o'zi — ikkita bir xil sahifa bo'lmasin
        $query = $day->equalTo($latest) ? [] : ['date' => $day->toDateString()];

        $seo = $this->seoService->meta(
            $activeSport ? __(':sport Results', ['sport' => $activeSport->name]) : __('Match Results'),
            $activeSport
                ? __('Final scores of finished :sport matches, day by day, on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Final scores of finished matches, day by day, on SPORTTV.PRO'),
            query: $query,
            // Istalgan sana ochiladi — o'yinsiz kunlar cheksiz bo'sh sahifa
            noindex: $matches->isEmpty(),
        );

        return view('pages.match.results', [
            'matchesByLeague' => $matches->groupBy(fn (SportMatch $m) => (string) $m->displayLeague())->sortKeys(),
            'day' => $day,
            'previousDay' => $previous ? Carbon::parse($previous)->toDateString() : null,
            'nextDay' => $next ? Carbon::parse($next)->toDateString() : null,
            'activeSport' => $activeSport,
            'sportsCategories' => SportsCategory::active()
                ->whereHas('matches', fn ($q) => $q->where('status', 'finished'))
                ->orderBy('sort_order')->get(),
            'seo' => $seo,
            'hreflangs' => $this->seoService->hreflangsForRoute('matches.results', ($activeSport ? ['sport' => $activeSport->slug] : []) + $query),
        ]);
    }

    public function show(string $locale, SportMatch $match)
    {
        $match->load([
            'sport:id,name,slug,icon',
            // Nomi, mini jadval va unga havola uchun.
            'league',
            // O'chirilgan kanal sahifasi 404 — match sahifasi ham uni ko'rsatmasin
            'primaryChannel' => fn ($q) => $q->active()->with('activeStreams'),
            'channels' => fn ($q) => $q->active()->with('activeStreams'),
            // Nomi va jamoa sahifasiga havola uchun.
            'homeTeam:id,name,slug,logo',
            'awayTeam:id,name,slug,logo',
            // Sostav/forma/H2H — `matches:sync-details` cron tomonidan to'ldiriladi.
            // Yo'q bo'lishi XATO EMAS: cron hali yurmagan yoki o'yin ESPN
            // qoplamagan ligada bo'lishi mumkin.
            'detail',
        ]);

        abort_if(in_array($match->status, ['cancelled']), 404);

        // Asosiy kanal birinchi, keyin translyatsiya kanallari
        $channels = collect([$match->primaryChannel])->concat($match->channels)
            ->filter()
            ->keyBy('id');

        $playable = Channel::playableStreamsAcross($channels);

        // Havola pleyerda birinchi ochiladigan oqim kanaliga olib borsin
        $watchChannel = $channels->get($playable->first()?->channel_id);

        $streams = $playable->map(fn (Stream $s) => $s->toPlayer(
            $s->channel_id === $match->channel_id
                ? $s->label
                : $channels[$s->channel_id]->name.' — '.$s->label,
        ));

        // Oqimsiz o'yin sahifasi boshi berk ko'cha bo'lmasin
        $watchGuide = collect();
        $openChannels = collect();
        if ($streams->isEmpty() && $match->status !== 'finished') {
            $watchGuide = collect(config('watch_guide.leagues')[$match->league?->slug] ?? [])
                ->map(fn (string $key) => config("watch_guide.providers.{$key}"));
            $openChannels = Channel::watchable()
                ->where('sports_category_id', $match->sports_category_id)
                ->with('sport:id,name,slug,icon')
                ->limit(4)
                ->get();
        }

        // Liga o'z YouTube kanalida ko'rsatsa, efir boshlangach shu yerda ochiladi.
        // Oldinroq qo'yilmaydi: efir yo'q paytda YouTube xato oynasini chizadi.
        $started = $match->status === 'live'
            || ($match->status === 'scheduled' && $match->kickoff_at->isPast());
        $youtubeLive = $started && $streams->isEmpty()
            ? config('watch_guide.youtube_live')[$match->league?->slug] ?? null
            : null;

        // Related matches (same sport, same day)
        $relatedMatches = SportMatch::active()
            ->where('id', '!=', $match->id)
            ->where(function ($q) use ($match) {
                $q->where('sports_category_id', $match->sports_category_id)
                    ->orWhereDate('kickoff_at', $match->kickoff_at->toDateString());
            })
            ->with(['sport:id,name,icon', 'homeTeam:id,name,short_name,slug,logo', 'awayTeam:id,name,short_name,slug,logo', 'league:id,name,short_name,slug,logo'])
            // Avval shu sport: aks holda futbol sahifasini o'sha kungi NFL o'yinlari to'ldirardi
            ->orderByRaw('case when sports_category_id = ? then 0 else 1 end', [$match->sports_category_id])
            ->orderBy('kickoff_at')
            ->limit(6)
            ->get();

        // Mini turnir jadvali. Liga bog'lanmagan yoki jadval hali yo'q bo'lsa
        // null bo'ladi — bu XATO EMAS, sahifa shundayam to'liq ishlaydi.
        $standingsLeague = $this->standingsLeague($match);
        $miniStandings = $standingsLeague
            ? $this->miniStandings($match, $standingsLeague)
            : null;
        $miniStandingsTeams = $miniStandings
            ? $this->highlightedTeamNames($miniStandings, $match)
            : [];

        // Tafsilot bloklari: forma, H2H, sostav, voqealar.
        // DTO qaytadi (model emas) — view'lar bir xil shakl bilan ishlashi uchun.
        // null = cron hali tafsilot saqlamagan yoki hamma blok bo'sh.
        $detail = $this->matchDetail($match);

        [$title, $description] = $this->seoTexts($match, $streams->isNotEmpty() || $youtubeLive !== null);

        $seo = $this->seoService->meta($match->meta_title ?? $title, $match->meta_description ?? $description);
        $hreflangs = $this->seoService->hreflangsForRoute('matches.show', ['match' => $match->slug]);

        return view('pages.match.show', compact(
            'match', 'streams', 'watchChannel', 'relatedMatches', 'seo', 'hreflangs',
            'miniStandings', 'miniStandingsTeams', 'standingsLeague', 'detail', 'watchGuide', 'openChannels', 'youtubeLive',
        ));
    }

    /**
     * Sarlavha va tavsif sahifada BOR narsani aytsin: "jonli translyatsiya"
     * oqimsiz o'yinda ham yozilardi va qidiruvdan kelgan odam aldanib chiqib ketardi.
     *
     * @return array{string, string}
     */
    protected function seoTexts(SportMatch $match, bool $watchable): array
    {
        $names = ['home' => $match->displayHomeTeam(), 'away' => $match->displayAwayTeam()];
        $facts = $names + [
            'league' => $match->displayLeague() ?: ($match->sport?->name ?? __('Matches')),
            'date' => $match->kickoff_at->isoFormat('LL'),
        ];

        if ($match->status === 'finished') {
            return [
                $match->score_display
                    ? __(':home :score :away — Final Score', $names + ['score' => $match->score_display])
                    : __(':home vs :away — Match Result', $names),
                __(':home vs :away, :league, :date: final score and match details.', $facts),
            ];
        }

        return $watchable
            ? [
                __(':home vs :away Live Stream', $names),
                __('Watch :home vs :away live: :league, :date. Free stream, kickoff time and score.', $facts),
            ]
            : [
                __(':home vs :away — Kickoff Time and Score', $names),
                __(':home vs :away, :league, :date: kickoff time, live score and where to watch.', $facts),
            ];
    }

    /* ──────────────────── O'yin tafsiloti ──────────────────── */

    /**
     * Saqlangan tafsilotni DTO sifatida qaytaradi.
     *
     * Ma'lumot `match_details` jadvalidan o'qiladi — bu yerda TASHQI SO'ROV
     * YO'Q. Tashqi so'rovni `matches:sync-details` cron bajaradi, aks holda
     * har bir tashrif ESPN'ga so'rov bo'lib, `PoliteClient` ning daqiqasiga
     * 20 so'rov chegarasi darhol tugardi.
     *
     * Cache kaliti `matches:sync-details` tomonidan tozalanadi — yangi
     * tafsilot TTL kutmasdan darhol ko'rinadi.
     */
    protected function matchDetail(SportMatch $match): ?MatchDetailData
    {
        if (! $match->relationLoaded('detail') || $match->detail === null) {
            return null;
        }

        $data = $this->cached(
            "match.detail.{$match->id}",
            self::MATCH_DETAIL_TTL,
            fn () => $match->detail->toData()->toArray(),
        );

        $detail = MatchDetailData::fromArray((array) $data);

        // Hamma blok bo'sh bo'lsa view uchun null — bo'sh karta chiqmasin
        return $detail->isEmpty() ? null : $detail;
    }

    /* ──────────────────── Mini turnir jadvali ──────────────────── */

    /**
     * O'yinga bog'langan liga — faqat jadvali ko'rsatish mumkin bo'lsa.
     *
     * Faol bo'lmagan yoki jadvalsiz ligaga havola standings.show'da 404 beradi,
     * shuning uchun bunday ligalarda blok umuman ko'rsatilmaydi.
     */
    protected function standingsLeague(SportMatch $match): ?League
    {
        // preventLazyLoading yoqilgan — relation yuklanmagan bo'lsa tegmaymiz.
        if (! $match->league_id || ! $match->relationLoaded('league')) {
            return null;
        }

        $league = $match->getRelation('league');

        if (! $league instanceof League || ! $league->is_active || ! $league->has_standings) {
            return null;
        }

        return $league;
    }

    /**
     * Ikki o'ynayotgan jamoa ATROFIDAGI qatorlar, guruh bo'yicha ajratilgan.
     *
     * Jamoalar turli guruhda bo'lsa (masalan NBA konferensiyalari) har bir
     * guruh o'z oynasi bilan qaytadi. Jadval topilmasa null.
     *
     * @return Collection<string, Collection<int, Standing>>|null
     */
    protected function miniStandings(SportMatch $match, League $league): ?Collection
    {
        return $this->cached(
            "match.standings.{$match->id}",
            self::MINI_STANDINGS_TTL,
            function () use ($match, $league): ?Collection {
                // FK'lar bo'sh bo'lsa (jamoalar hali noma'lum) ularni jadvalda
                // topib bo'lmaydi — blokni ko'rsatmaymiz.
                $teamIds = $this->matchTeamIds($match);
                if ($teamIds === []) {
                    return null;
                }

                $season = $this->standingsSeason($match, $league);
                if ($season === null) {
                    return null;
                }

                // preventLazyLoading — team'ni albatta eager-load qilamiz.
                $rows = Standing::where('league_id', $league->id)
                    ->forSeason($season)
                    ->ordered()
                    ->with('team:id,name,short_name,slug,logo')
                    ->get();

                /** @var Collection<string, Collection<int, Standing>> $groups */
                $groups = $rows->groupBy('group')
                    ->map(fn (Collection $groupRows) => $this->windowAround($groupRows, $teamIds))
                    ->filter(fn (?Collection $window) => $window !== null && $window->isNotEmpty());

                return $groups->isEmpty() ? null : $groups;
            },
        );
    }

    /**
     * Bitta guruh ichidan jamoalar atrofidagi ±SPREAD oynani kesib oladi.
     *
     * Guruhda birorta ham qidirilayotgan jamoa bo'lmasa null (guruh tashlanadi).
     *
     * @param  Collection<int, Standing>  $rows
     * @param  list<int>  $teamIds
     * @return Collection<int, Standing>|null
     */
    protected function windowAround(Collection $rows, array $teamIds): ?Collection
    {
        $targets = $rows->filter(
            fn (Standing $row) => in_array((int) $row->team_id, $teamIds, true),
        );

        if ($targets->isEmpty()) {
            return null;
        }

        $keep = [];
        foreach ($targets as $target) {
            $position = (int) $target->position;
            for ($p = $position - self::MINI_STANDINGS_SPREAD; $p <= $position + self::MINI_STANDINGS_SPREAD; $p++) {
                $keep[$p] = true;
            }
        }

        // Ikki oyna orasida BITTA qatorlik teshik qolsa to'ldiramiz — aks holda
        // jadvalda sababsiz uzilish ko'rinadi.
        $positions = array_keys($keep);
        sort($positions);
        foreach ($positions as $i => $position) {
            if (($positions[$i + 1] ?? null) === $position + 2) {
                $keep[$position + 1] = true;
            }
        }

        return $rows
            ->filter(fn (Standing $row) => isset($keep[(int) $row->position]))
            ->values();
    }

    /**
     * Qaysi mavsum jadvali ko'rsatiladi.
     *
     * O'yinning o'z mavsumi ustun turadi, undan keyin liganing joriy mavsumi;
     * ikkalasi ham jadvalda bo'lmasa — bazadagi eng yangi mavsum.
     * Umuman qator bo'lmasa null.
     */
    protected function standingsSeason(SportMatch $match, League $league): ?string
    {
        $available = Standing::where('league_id', $league->id)
            ->distinct()
            ->orderByDesc('season')
            ->pluck('season');

        if ($available->isEmpty()) {
            return null;
        }

        foreach ([$match->season, $league->current_season] as $candidate) {
            if (filled($candidate) && $available->contains($candidate)) {
                return (string) $candidate;
            }
        }

        return (string) $available->first();
    }

    /**
     * O'yinning jamoa FK'lari (bo'shlari tashlab yuborilgan).
     *
     * @return list<int>
     */
    protected function matchTeamIds(SportMatch $match): array
    {
        return array_values(array_unique(array_map(
            'intval',
            array_filter([$match->home_team_id, $match->away_team_id]),
        )));
    }

    /**
     * View'da ajratib ko'rsatiladigan jamoa nomlari — komponent chiqaradigan
     * matn bilan AYNAN bir xil bo'lishi kerak (display_name, aks holda name).
     *
     * @param  Collection<string, Collection<int, Standing>>  $groups
     * @return list<string>
     */
    protected function highlightedTeamNames(Collection $groups, SportMatch $match): array
    {
        $teamIds = $this->matchTeamIds($match);

        return $groups
            ->flatten(1)
            ->filter(fn (Standing $row) => in_array((int) $row->team_id, $teamIds, true))
            ->map(fn (Standing $row) => $row->relationLoaded('team')
                ? ($row->team?->display_name ?: $row->team?->name)
                : null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Cache::remember o'rnini bosuvchi — null natijani ham saqlaydi.
     *
     * Cache::remember null'ni "cache'da yo'q" deb biladi va callback'ni har
     * so'rovda qayta ishga tushirardi. Bu yerda "yo'q" va "bo'sh" holatlari
     * sentinel obyekt bilan ajratiladi (StandingsController'dagi kabi naqsh).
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
