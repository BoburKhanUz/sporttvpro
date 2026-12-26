<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MatchController extends Controller
{
    public function index(Request $request)
    {
        $query = SportMatch::with([
            'sport:id,name', 'primaryChannel:id,name',
            // display*() helperlari relation yuklanmagan bo'lsa eski matnga tushadi
            'homeTeam:id,name', 'awayTeam:id,name', 'league:id,name',
        ])
            ->latest('kickoff_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('sport')) {
            $query->where('sports_category_id', $request->sport);
        }
        if ($request->filled('q')) {
            // Nomlar FK jadvallaridan izlanadi: ro'yxatda ko'rinadigan nom ham
            // o'sha yerdan keladi, matn ustuni esa eskirgan bo'lishi mumkin.
            // whereLike — Postgres'da ILIKE, SQLite'da LIKE (testlar uchun).
            $byName = fn ($t) => $t->where(fn ($n) => $n
                ->whereLike('name', "%{$request->q}%")
                ->orWhereLike('short_name', "%{$request->q}%"));

            $query->where(fn ($s) => $s
                ->whereHas('homeTeam', $byName)
                ->orWhereHas('awayTeam', $byName)
                ->orWhereHas('league', $byName)
            );
        }
        if ($request->filled('no_channel')) {
            $query->whereNull('channel_id');
        }

        $matches = $query->paginate(30)->withQueryString();
        $sports = SportsCategory::active()->orderBy('sort_order')->get(['id', 'name']);

        return view('admin.matches.index', compact('matches', 'sports'));
    }

    public function create()
    {
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $channels = Channel::active()->orderBy('name')->get(['id', 'name']);

        return view('admin.matches.create', [
            ...compact('sports', 'channels'),
            ...$this->selectOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $this->withLegacyColumns($request->validate($this->rules()));

        $validated = $this->withLogos($request, $validated);

        $broadcastChannels = $validated['broadcast_channels'] ?? [];
        unset($validated['broadcast_channels']);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        $match = SportMatch::create($validated);

        if ($broadcastChannels) {
            $match->channels()->sync($broadcastChannels);
        }

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match created successfully.');
    }

    public function edit(SportMatch $match)
    {
        $match->load(['channels', 'homeTeam', 'awayTeam', 'league']);
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $channels = Channel::active()->orderBy('name')->get(['id', 'name']);

        // Backfill yurmagan eski yozuvda FK bo'sh — select bo'sh ochilib,
        // admin jamoani qayta izlamasin deb nom bo'yicha taklif qilamiz.
        $sportId = $match->sports_category_id;
        $homeTeamId = $match->home_team_id ?? Team::matchByName((string) $match->home_team, $sportId)?->id;
        $awayTeamId = $match->away_team_id ?? Team::matchByName((string) $match->away_team, $sportId)?->id;

        return view('admin.matches.edit', [
            ...compact('match', 'sports', 'channels', 'homeTeamId', 'awayTeamId'),
            ...$this->selectOptions(),
        ]);
    }

    public function update(Request $request, SportMatch $match)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $this->withLegacyColumns($request->validate($this->rules($match)), $match);

        $validated = $this->withLogos($request, $validated, $match);

        $broadcastChannels = $validated['broadcast_channels'] ?? [];
        unset($validated['broadcast_channels']);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        $match->update($validated);
        $match->channels()->sync($broadcastChannels);

        // Mini-jadval jamoalar atrofida kesiladi va 10 daqiqa kesh'lanadi —
        // jamoa almashganda eski jamoaning oynasi qolib ketmasin.
        Cache::forget("match.standings.{$match->id}");

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match updated successfully.');
    }

    public function destroy(SportMatch $match)
    {
        $this->deleteUploadedLogo($match->home_team_logo);
        $this->deleteUploadedLogo($match->away_team_logo);

        $match->delete();

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match deleted successfully.');
    }

    /**
     * Jamoa va liga FK orqali tanlanadi, nom qo'lda yozilmaydi.
     *
     * Ommaviy sahifalar nomni FK dan, hisobni home_score/away_score dan oladi.
     * Admin ilgari faqat matn ustunlariga yozardi va tahriri saytda
     * KO'RINMASDI — xatosiz, jimgina.
     *
     * @return array<string, mixed>
     */
    private function rules(?SportMatch $match = null): array
    {
        return [
            'home_team_id' => 'required|integer|exists:teams,id|different:away_team_id',
            'away_team_id' => 'required|integer|exists:teams,id',
            'league_id' => 'nullable|integer|exists:leagues,id',
            'kickoff_at' => 'required|date',
            'status' => 'required|in:scheduled,live,finished,postponed,cancelled',
            'sports_category_id' => 'nullable|exists:sports_categories,id',
            'channel_id' => 'nullable|exists:channels,id',
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('matches', 'slug')->ignore($match)],
            'venue' => 'nullable|string|max:255',
            // Bittasi bo'sh qolsa hisob umuman chiqmaydi, shuning uchun juft.
            // 255 — ustun unsignedTinyInteger.
            'home_score' => 'nullable|required_with:away_score|integer|min:0|max:255',
            'away_score' => 'nullable|required_with:home_score|integer|min:0|max:255',
            'description' => 'nullable|string',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'is_featured' => 'boolean',
            'home_team_logo' => 'nullable|image|max:2048',
            'away_team_logo' => 'nullable|image|max:2048',
            'broadcast_channels' => 'nullable|array',
            'broadcast_channels.*' => 'exists:channels,id',
        ];
    }

    /**
     * Eski matn ustunlarini FK dan KO'CHIRIB yozadi.
     *
     * Ular hali turibdi (home_team/away_team — NOT NULL) va slug, API javobi
     * hamda ayrim buyruqlar ularni o'qiydi. Bir tomondan yozilsa ikkita
     * haqiqat manbai yana ajralib ketadi. Ustunlar o'chirilganda (ROADMAP
     * 5.7) shu metod ham o'chadi.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withLegacyColumns(array $data, ?SportMatch $match = null): array
    {
        $data['home_team'] = Team::findOrFail($data['home_team_id'])->name;
        $data['away_team'] = Team::findOrFail($data['away_team_id'])->name;

        $home = $data['home_score'] ?? null;
        $away = $data['away_score'] ?? null;

        // Kalitlar har doim yoziladi: hisob tozalansa eski "2-1" matni
        // score_display ning zaxira yo'li orqali qaytib chiqmasin.
        $data['home_score'] = $home;
        $data['away_score'] = $away;
        $data['score'] = $home === null ? null : "{$home}-{$away}";

        $league = isset($data['league_id']) ? League::findOrFail($data['league_id']) : null;
        $data['league_id'] = $league?->id;

        // Ligasi FK ga bog'lanmagan eski yozuv: select bo'sh turadi, lekin bu
        // admin ligani olib tashladi degani emas — matnni saqlab qolamiz.
        if ($league === null && $match !== null && $match->league_id === null) {
            return $data;
        }

        $data['league'] = $league?->name;

        if ($match === null || $match->league_id !== $league?->id) {
            $data['league_logo'] = $league?->logo_url;
            // Mavsumsiz tugagan o'yin standings:compute hisobiga kirmaydi.
            $data['season'] = $league?->current_season;
        }

        return $data;
    }

    /**
     * Yangi fayl yuklansa — o'sha; aks holda jamoa almashgan bo'lsa yangi
     * jamoaning logosi. Aks holda yangi nom yonida eski jamoa logosi qolardi.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withLogos(Request $request, array $data, ?SportMatch $match = null): array
    {
        foreach (['home', 'away'] as $side) {
            $column = "{$side}_team_logo";
            $teamId = (int) $data["{$side}_team_id"];
            unset($data[$column]);

            if ($request->hasFile($column)) {
                $data[$column] = $request->file($column)->store('matches', 'public');
            } elseif ($match === null || ($match->{"{$side}_team_id"} ?? $teamId) !== $teamId) {
                // FK bo'sh eski yozuv "almashgan" hisoblanmaydi — unda jamoa
                // endi bog'lanyapti, mavjud logosi to'g'ri.
                $data[$column] = Team::findOrFail($teamId)->logo;
            } else {
                continue;
            }

            $this->deleteUploadedLogo($match?->{$column});
        }

        return $data;
    }

    /**
     * Faqat shu forma yuklagan faylni o'chiradi: qiymat tashqi URL yoki
     * `teams` dan ko'chirilgan yo'l ham bo'lishi mumkin — ikkinchisini
     * o'chirsak jamoaning o'z logosi hamma sahifada yo'qolardi.
     */
    private function deleteUploadedLogo(?string $path): void
    {
        if ($path !== null && str_starts_with($path, 'matches/')) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Selectlar uchun ro'yxatlar. Jamoalar sport bo'yicha guruhlanadi:
     * bir xil nomli klublar turli sportda uchraydi.
     *
     * @return array<string, mixed>
     */
    private function selectOptions(): array
    {
        return [
            'teamGroups' => Team::with('sport:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'sports_category_id'])
                ->groupBy(fn (Team $team) => $team->sport?->name ?? '—'),
            // Nofaol ligalar ham: eski o'yinni saqlaganda ligasi tushib qolmasin.
            'leagues' => League::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
