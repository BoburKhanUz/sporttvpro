<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MatchController extends Controller
{
    /**
     * Import qulfi guruhi => formadagi maydonlari.
     *
     * `league_logo`, `season` va matn ustunlari bu yerda yo'q: ular formada
     * yo'q, FK dan hosil bo'ladi va guruh bilan birga qulflanadi.
     */
    private const LOCK_FORM_FIELDS = [
        'home_team' => ['home_team_id'],
        'away_team' => ['away_team_id'],
        'league' => ['league_id'],
        'score' => ['home_score', 'away_score'],
        'status' => ['status'],
        'kickoff' => ['kickoff_at'],
        'venue' => ['venue'],
        'sport' => ['sports_category_id'],
    ];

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

        $seen = $this->formValues($match);
        $homeTeamId = $seen['home_team_id'];
        $awayTeamId = $seen['away_team_id'];

        return view('admin.matches.edit', [
            ...compact('match', 'sports', 'channels', 'homeTeamId', 'awayTeamId', 'seen'),
            ...$this->selectOptions(),
        ]);
    }

    public function update(Request $request, SportMatch $match)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        [$validated, $locks] = $this->detectEdits($request, $request->validate($this->rules($match)), $match);

        $validated = $this->withLegacyColumns($validated, $match);

        $validated = $this->withLogos($request, $validated, $match);

        $broadcastChannels = $validated['broadcast_channels'] ?? [];
        unset($validated['broadcast_channels']);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        $match->setImportLocks($locks);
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
            'seen' => 'nullable|array',
            'seen.*' => 'nullable|string',
            'seen.kickoff_at' => 'nullable|date',
            'unlock' => 'nullable|array',
            'unlock.*' => Rule::in(array_keys(SportMatch::IMPORT_LOCK_GROUPS)),
        ];
    }

    /**
     * Formada ko'rinadigan (bazadagi emas!) qiymatlar.
     *
     * Farqi muhim: eski yozuvda FK va sonli hisob bo'sh, forma esa ularni nom
     * va "2-1" matnidan to'ldiradi; vaqt soniyasiz ko'rinadi. Bazadagi qiymat
     * bilan solishtirsak admin tegmagan maydon ham "o'zgargan" chiqardi.
     *
     * @return array<string, mixed>
     */
    private function formValues(SportMatch $match): array
    {
        // Backfill yurmagan eski yozuvda FK bo'sh — select bo'sh ochilib,
        // admin jamoani qayta izlamasin deb nom bo'yicha taklif qilamiz.
        $sportId = $match->sports_category_id;

        return [
            'home_team_id' => $match->home_team_id ?? Team::matchByName((string) $match->home_team, $sportId)?->id,
            'away_team_id' => $match->away_team_id ?? Team::matchByName((string) $match->away_team, $sportId)?->id,
            'league_id' => $match->league_id,
            'home_score' => $match->home_score_display,
            'away_score' => $match->away_score_display,
            'status' => $match->status,
            'kickoff_at' => $match->kickoff_at->format('Y-m-d\TH:i'),
            // TrimStrings yuborilgan qiymatni qirqadi — taqqoslash teng bo'lsin.
            'venue' => trim((string) $match->venue),
            'sports_category_id' => $match->sports_category_id,
        ];
    }

    /**
     * Admin nimani HAQIQATAN o'zgartirganini aniqlaydi va yangi qulflar
     * ro'yxatini qaytaradi.
     *
     * Forma hamma maydonni yuboradi, shuning uchun yuborilgan qiymat admin
     * formani OCHGANDA ko'rgan qiymat (`seen`) bilan solishtiriladi. Bazadagi
     * joriy qiymat bilan solishtirish yetmaydi: forma ochiq turganda import
     * hisobni 1-0 dan 2-0 ga o'zgartirsa, formadagi eski 1-0 "admin tahriri"
     * bo'lib ko'rinardi — hisob ortga qaytib, ustiga qulflanib ham qolardi.
     *
     * Shu sabab admin tegmagan guruh bazadagi JORIY qiymatida qoldiriladi.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function detectEdits(Request $request, array $data, SportMatch $match): array
    {
        $current = $this->formValues($match);
        $seen = ($data['seen'] ?? []) + $current;
        $unlock = $data['unlock'] ?? [];
        unset($data['seen'], $data['unlock']);

        $locks = $match->locked_fields ?? [];

        foreach (self::LOCK_FORM_FIELDS as $group => $fields) {
            $edited = in_array($group, ['home_team', 'away_team'], true) && $request->hasFile("{$group}_logo");

            foreach ($fields as $field) {
                $edited = $edited || (array_key_exists($field, $data)
                    && $this->comparable($field, $data[$field]) !== $this->comparable($field, $seen[$field]));
            }

            if ($edited) {
                // Import yozmaydigan (external_id siz) o'yinda qulfning foydasi
                // yo'q, zarari bor: matches:finish uni hech qachon tugatmasdi.
                if ($match->external_id !== null) {
                    $locks[] = $group;
                }

                continue;
            }

            foreach ($fields as $field) {
                $data[$field] = $current[$field];
            }

            if ($group === 'kickoff') {
                // Formadagi qiymat soniyasiz — bazadagisi aniqroq
                unset($data['kickoff_at']);
            }
        }

        // Yechish oxirida: admin ochiq so'ragan amal tahrirdan ustun turadi.
        return [$data, array_values(array_diff($locks, $unlock))];
    }

    /** Forma satr, baza son/null beradi — bir xil ko'rinishga keltiramiz. */
    private function comparable(string $field, mixed $value): string
    {
        return $field === 'kickoff_at' && filled($value)
            ? Carbon::parse($value)->format('Y-m-d H:i')
            : (string) $value;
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
