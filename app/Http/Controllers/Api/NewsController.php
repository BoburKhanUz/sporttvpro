<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsTranslation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NewsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = News::with(['translations', 'category'])
            ->orderByDesc('published_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $news = $query->paginate($request->integer('per_page', 20));

        return response()->json($news);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status'            => 'in:draft,published,archived',
            'is_featured'       => 'boolean',
            'published_at'      => 'nullable|date',
            'image_path'        => 'nullable|string|max:500',
            'source_name'       => 'nullable|string|max:200',
            'source_url'        => 'nullable|url|max:500',
            'news_category_id'  => 'nullable|integer|exists:news_categories,id',
            'sports_category_id'=> 'nullable|integer|exists:sports_categories,id',
            'translations'      => 'required|array|min:1',
            'translations.*.lang' => 'required|string|size:2',
            'translations.*.title'   => 'required|string|max:300',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'nullable|string',
            'translations.*.slug'    => 'nullable|string|max:300',
        ]);

        DB::transaction(function () use ($validated, &$news) {
            $news = News::create([
                'news_category_id'   => $validated['news_category_id'] ?? null,
                'sports_category_id' => $validated['sports_category_id'] ?? null,
                'image_path'         => $validated['image_path'] ?? null,
                'source_name'        => $validated['source_name'] ?? null,
                'source_url'         => $validated['source_url'] ?? null,
                'status'             => $validated['status'] ?? 'draft',
                'is_featured'        => $validated['is_featured'] ?? false,
                'published_at'       => $validated['published_at'] ?? null,
            ]);

            foreach ($validated['translations'] as $t) {
                $lang = Language::where('code', $t['lang'])->first();
                if (! $lang) {
                    continue;
                }

                $slug = $t['slug'] ?? Str::slug($t['title']);

                NewsTranslation::create([
                    'news_id'     => $news->id,
                    'language_id' => $lang->id,
                    'title'       => $t['title'],
                    'slug'        => $slug,
                    'excerpt'     => $t['excerpt'] ?? null,
                    'content'     => $t['content'] ?? null,
                ]);
            }
        });

        return response()->json($news->load('translations'), 201);
    }

    public function update(Request $request, News $news): JsonResponse
    {
        $validated = $request->validate([
            'status'            => 'sometimes|in:draft,published,archived',
            'is_featured'       => 'sometimes|boolean',
            'published_at'      => 'sometimes|nullable|date',
            'image_path'        => 'sometimes|nullable|string|max:500',
            'source_name'       => 'sometimes|nullable|string|max:200',
            'source_url'        => 'sometimes|nullable|url|max:500',
            'news_category_id'  => 'sometimes|nullable|integer|exists:news_categories,id',
            'sports_category_id'=> 'sometimes|nullable|integer|exists:sports_categories,id',
            'translations'      => 'sometimes|array',
            'translations.*.lang'    => 'required_with:translations|string|size:2',
            'translations.*.title'   => 'required_with:translations|string|max:300',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated, $news) {
            $news->update(collect($validated)->except('translations')->toArray());

            foreach ($validated['translations'] ?? [] as $t) {
                $lang = Language::where('code', $t['lang'])->first();
                if (! $lang) {
                    continue;
                }

                $news->translations()->updateOrCreate(
                    ['language_id' => $lang->id],
                    ['title' => $t['title'], 'excerpt' => $t['excerpt'] ?? null, 'content' => $t['content'] ?? null]
                );
            }
        });

        return response()->json($news->fresh('translations'));
    }

    public function destroy(News $news): JsonResponse
    {
        $news->delete();

        return response()->json(['deleted' => true]);
    }
}
