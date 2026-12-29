<?php

namespace App\Http\Controllers;

use App\Models\SportMatch;
use App\Models\Standing;
use App\Models\Team;
use App\Services\SeoService;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Jamoa sahifasi — kelgusi o'yinlar, natijalar, jadvaldagi o'rni.
 *
 * MUHIM: bu yerda TASHQI SO'ROV YO'Q. Barcha ma'lumot o'z bazamizdan:
 * `matches` (matches:fetch to'ldiradi) va `standings` (standings:sync).
 * ESPN'da `teams/{id}` endpointi bor, lekin u bizga yangi narsa bermaydi —
 * shuning uchun yangi tashqi bog'liqlik qo'shmaymiz.
 */
class TeamController extends Controller
{
    protected const CACHE_TTL = 600;

    /** Sahifada ko'rsatiladigan o'yinlar soni (har bir bo'lim uchun). */
    protected const MATCH_LIMIT = 10;

    public function __construct(
        protected SeoService $seoService,
    ) {}

    public function show(string $locale, Team $team)
    {
        $team->load('sport:id,name,slug,icon,is_active');

        $data = $this->cached("team.{$team->slug}", self::CACHE_TTL, function () use ($team) {
            return [
                'upcoming' => $this->matchesFor($team, upcoming: true)->map->getKey()->all(),
                'recent' => $this->matchesFor($team, upcoming: false)->map->getKey()->all(),
                'standing' => $this->standingFor($team)?->getKey(),
            ];
        });

        // Cache'da faqat ID lar saqlanadi — modellarni har safar yangi
        // holatda (va eager-load bilan) o'qiymiz, aks holda cache'dagi
        // seriyalangan model eskirgan hisob bilan ko'rinardi.
        $upcoming = $this->hydrateMatches($data['upcoming']);
        $recent = $this->hydrateMatches($data['recent']);
        $standing = $data['standing']
            ? Standing::with(['league:id,name,slug,logo,is_active,has_standings,sports_category_id,provider_code,tiebreakers', 'team:id,name,slug,logo'])
                ->find($data['standing'])
            : null;

        // Jadvalga havola faqat ko'rsatish mumkin bo'lganda (standings.show
        // nofaol/jadvalsiz ligada 404 beradi)
        $standingsLeague = $standing?->league;
        if ($standingsLeague && (! $standingsLeague->is_active || ! $standingsLeague->has_standings)) {
            $standingsLeague = null;
        }

        $title = __(':team — Fixtures, Results and Standings', ['team' => $team->name]);
        $description = __('Follow :team fixtures, results, form and league position on SPORTTV.PRO', [
            'team' => $team->name,
        ]);

        $seo = $this->seoService->meta($title, $description, $team->logo_url);
        $hreflangs = $this->seoService->hreflangsForRoute('team.show', ['team' => $team->slug]);

        return view('pages.team.show', compact(
            'team', 'upcoming', 'recent', 'standing', 'standingsLeague', 'seo', 'hreflangs'
        ));
    }

    /* ──────────────────────── ma'lumot ──────────────────────── */

    /**
     * Jamoaning o'yinlari — uy va mehmon o'yinlari birga.
     *
     * @return Collection<int, SportMatch>
     */
    protected function matchesFor(Team $team, bool $upcoming): Collection
    {
        $query = SportMatch::query()
            ->where(fn ($q) => $q->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id));

        if ($upcoming) {
            $query->whereIn('status', ['scheduled', 'live'])
                ->where('kickoff_at', '>=', now()->subHours(3))
                ->orderBy('kickoff_at');
        } else {
            $query->whereIn('status', ['finished'])
                ->orderByDesc('kickoff_at');
        }

        return $query->limit(self::MATCH_LIMIT)->get();
    }

    /** Joriy mavsumdagi jadval qatori (bir nechta liga bo'lsa — eng yuqorisi). */
    protected function standingFor(Team $team): ?Standing
    {
        return Standing::query()
            ->where('team_id', $team->id)
            ->whereHas('league', fn ($q) => $q->where('is_active', true)->where('has_standings', true))
            ->orderBy('position')
            ->first();
    }

    /**
     * ID lar bo'yicha o'yinlarni eager-load bilan o'qiydi va tartibni saqlaydi.
     *
     * preventLazyLoading yoqilgan — view jamoa nomlari va kanalni ko'rsatadi,
     * shuning uchun relation'lar shu yerda yuklanadi.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, SportMatch>
     */
    protected function hydrateMatches(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $matches = SportMatch::query()
            ->whereIn('id', $ids)
            ->with([
                'sport:id,name,slug,icon',
                'homeTeam:id,name,short_name,slug,logo',
                'awayTeam:id,name,short_name,slug,logo',
                'league:id,name,slug',
            ])
            ->get()
            ->keyBy('id');

        // Cache'dagi tartibni saqlaymiz (whereIn uni buzadi)
        return collect($ids)
            ->map(fn (int $id) => $matches->get($id))
            ->filter()
            ->values();
    }

    /**
     * Cache — bo'sh natijani ham saqlaydi.
     *
     * `Cache::remember` null/bo'sh qiymatni cache qilmaydi, shuning uchun
     * o'yini yo'q jamoada har bir tashrifda so'rov qayta ketardi.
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
