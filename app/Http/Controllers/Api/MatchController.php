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
    public function index(Request $request): JsonResponse
    {
        $query = SportMatch::with(['sport', 'primaryChannel'])
            ->orderByDesc('kickoff_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('date')) {
            $query->whereDate('kickoff_at', $request->date);
        }

        $matches = $query->paginate($request->integer('per_page', 20));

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
            'slug' => 'nullable|string|max:300|unique:sport_matches,slug',
        ]);

        $validated['slug'] = $validated['slug']
            ?? Str::slug($validated['home_team'].'-vs-'.$validated['away_team'].'-'.now()->format('Y-m-d'));

        // Nomlarni FK larga aylantiramiz. API shartnomasi O'ZGARMAYDI —
        // u hamon `home_team` matnini qabul qiladi (CLAUDE.md: eski API
        // orqaga moslik uchun ishlaydi) — lekin endi nom `teams` yozuviga
        // bog'lanadi. Topilmasa 422, jim o'tmaydi.
        $validated = $resolver->resolve($validated);

        $match = SportMatch::create($validated);

        return response()->json($match->load('sport', 'primaryChannel'), 201);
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

        $validated = $resolver->resolve($validated, $match);

        $match->update($validated);

        return response()->json($match->fresh('sport', 'primaryChannel'));
    }

    public function updateScore(Request $request, SportMatch $match, MatchInputResolver $resolver): JsonResponse
    {
        $validated = $request->validate([
            'score' => 'required|string|max:20',
            'status' => 'sometimes|in:scheduled,live,finished,postponed,cancelled',
        ]);

        // "2-1" matni home_score/away_score sonlariga ham yoziladi —
        // `score` ustuni olib tashlangach shular haqiqat manbai bo'ladi.
        $validated = $resolver->resolve($validated, $match);

        $match->update($validated);

        return response()->json(['id' => $match->id, 'score' => $match->score, 'status' => $match->status]);
    }

    public function updateStatus(Request $request, SportMatch $match): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:scheduled,live,finished,postponed,cancelled',
        ]);

        $match->update($validated);

        return response()->json(['id' => $match->id, 'status' => $match->status]);
    }
}
