<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SportMatch;
use App\Services\SportsData\MatchInputResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MatchController extends Controller
{
    private const RELATIONS = ['sport', 'primaryChannel', 'homeTeam', 'awayTeam', 'league'];

    public function index(Request $request): JsonResponse
    {
        $query = SportMatch::with(self::RELATIONS)
            ->orderByDesc('kickoff_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('date')) {
            $query->whereDate('kickoff_at', $request->date);
        }

        $matches = $query->paginate($request->integer('per_page', 20))
            ->through($this->present(...));

        return response()->json($matches);
    }

    public function store(Request $request, MatchInputResolver $resolver): JsonResponse
    {
        $validated = $request->validate([
            'home_team' => 'required|string|max:200',
            'away_team' => 'required|string|max:200',
            'kickoff_at' => 'required|date',
            'status' => 'in:scheduled,live,finished,postponed,cancelled',
            'league' => 'nullable|string|max:200',
            'venue' => 'nullable|string|max:200',
            'score' => 'nullable|string|max:20',
            'description' => 'nullable|string',
            'home_team_logo' => 'nullable|string|max:500',
            'away_team_logo' => 'nullable|string|max:500',
            'sports_category_id' => 'nullable|integer|exists:sports_categories,id',
            'channel_id' => 'nullable|integer|exists:channels,id',
            'is_featured' => 'boolean',
            'slug' => 'nullable|string|max:255|unique:matches,slug',
        ]);

        $validated['slug'] ??= $this->uniqueSlug($validated['home_team'], $validated['away_team']);

        // Nomlarni FK larga aylantiramiz. API shartnomasi O'ZGARMAYDI —
        // u hamon `home_team` matnini qabul qiladi (CLAUDE.md: eski API
        // orqaga moslik uchun ishlaydi) — lekin endi nom `teams` yozuviga
        // bog'lanadi. Topilmasa 422, jim o'tmaydi.
        $validated = $resolver->resolve($validated);

        $match = SportMatch::create($validated);

        return response()->json($this->present($match->load(self::RELATIONS)), 201);
    }

    public function update(Request $request, SportMatch $match, MatchInputResolver $resolver): JsonResponse
    {
        $validated = $request->validate([
            'home_team' => 'sometimes|string|max:200',
            'away_team' => 'sometimes|string|max:200',
            'kickoff_at' => 'sometimes|date',
            'status' => 'sometimes|in:scheduled,live,finished,postponed,cancelled',
            'league' => 'sometimes|nullable|string|max:200',
            'venue' => 'sometimes|nullable|string|max:200',
            'score' => 'sometimes|nullable|string|max:20',
            'description' => 'sometimes|nullable|string',
            'home_team_logo' => 'sometimes|nullable|string|max:500',
            'away_team_logo' => 'sometimes|nullable|string|max:500',
            'sports_category_id' => 'sometimes|nullable|integer|exists:sports_categories,id',
            'channel_id' => 'sometimes|nullable|integer|exists:channels,id',
            'is_featured' => 'sometimes|boolean',
        ]);

        [$validated, $skipped] = $this->withoutLocked($validated, $match);
        $validated = $resolver->resolve($validated, $match);

        $match->update($validated);

        return response()->json([...$this->present($match->fresh(self::RELATIONS)), ...$skipped]);
    }

    public function updateScore(Request $request, SportMatch $match, MatchInputResolver $resolver): JsonResponse
    {
        $validated = $request->validate([
            'score' => 'required|string|max:20',
            'status' => 'sometimes|in:scheduled,live,finished,postponed,cancelled',
        ]);

        [$validated, $skipped] = $this->withoutLocked($validated, $match);

        $validated = $resolver->resolve($validated, $match);

        $match->update($validated);

        return response()->json(['id' => $match->id, 'score' => $match->score_display, 'status' => $match->status, ...$skipped]);
    }

    public function updateStatus(Request $request, SportMatch $match): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:scheduled,live,finished,postponed,cancelled',
        ]);

        [$validated, $skipped] = $this->withoutLocked($validated, $match);

        $match->update($validated);

        return response()->json(['id' => $match->id, 'status' => $match->status, ...$skipped]);
    }

    /**
     * Javobning TARIXIY shakli: `home_team`, `away_team`, `league`, `score` —
     * matn. Bazada bu ustunlar yo'q, lekin tashqi mijozlar ularni o'qiydi.
     *
     * Usiz mijoz `score` ni umuman topolmasdi, `home_team` va `league` o'rnida
     * esa satr emas, butun jamoa/liga OBYEKTI kelardi: Eloquent `homeTeam`
     * relation'ini aynan `home_team` kaliti bilan chiqaradi.
     *
     * @return array<string, mixed>
     */
    private function present(SportMatch $match): array
    {
        return [
            ...$match->toArray(),
            'home_team' => $match->displayHomeTeam(),
            'away_team' => $match->displayAwayTeam(),
            'league' => $match->displayLeague(),
            'score' => $match->score_display,
        ];
    }

    /**
     * Admin qulflagan maydonlarni so'rovdan olib tashlaydi.
     *
     * API — tashqi avtomatika, ya'ni import bilan bir xil huquqda. Xato
     * qaytarmaymiz (qolgan maydonlar yozilishi kerak), lekin jim ham o'tmaymiz:
     * nima yozilmagani `skipped_locked` da aytiladi. Qulf bo'lmasa kalit
     * umuman chiqmaydi — eski mijozlar uchun javob shakli o'zgarmaydi.
     *
     * Resolver'dan OLDIN chaqiriladi: baribir yozilmaydigan nom 422 bermasin.
     *
     * @param  array<string, mixed>  $validated
     * @return array{0: array<string, mixed>, 1: array{skipped_locked?: list<string>}}
     */
    private function withoutLocked(array $validated, SportMatch $match): array
    {
        $skipped = array_values(array_filter(array_keys($validated), $match->isImportLocked(...)));

        return [
            array_diff_key($validated, array_flip($skipped)),
            $skipped ? ['skipped_locked' => $skipped] : [],
        ];
    }

    /**
     * Sana — YUBORILGAN kun, shuning uchun bir juftlikning ikki o'yini bir
     * kunda kiritilsa slug to'qnashadi. Shakl o'zgarmaydi (eski havolalar),
     * faqat to'qnashganda raqam qo'shiladi.
     */
    private function uniqueSlug(string $home, string $away): string
    {
        // Ustun varchar(255), ikkita nom esa 200 tadan belgi bo'lishi mumkin
        $base = Str::limit(Str::slug($home.'-vs-'.$away), 235, '').'-'.now()->format('Y-m-d');
        $slug = $base;

        for ($i = 1; SportMatch::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
