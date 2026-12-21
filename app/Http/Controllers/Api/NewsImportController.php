<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NewsImportController extends Controller
{
    /**
     * List imports with optional status filter.
     * n8n can use ?status=failed to find items needing retry.
     */
    public function index(Request $request): JsonResponse
    {
        $query = NewsImport::with(['category', 'sport', 'news'])
            ->orderByDesc('created_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 20))
        );
    }

    /**
     * Check if a URL was already imported (deduplication).
     * GET /api/v1/news/imports/check?url=https://...
     */
    public function check(Request $request): JsonResponse
    {
        $request->validate(['url' => 'required|url']);

        $existing = NewsImport::where('source_url', $request->url)->first();

        return response()->json([
            'exists' => (bool) $existing,
            'import' => $existing,
        ]);
    }

    /**
     * Step 1 — n8n saves a freshly parsed raw article.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_url'          => 'required|url|max:1000|unique:news_imports,source_url',
            'source_name'         => 'nullable|string|max:200',
            'source_title'        => 'required|string|max:500',
            'source_content'      => 'required|string',
            'source_image_url'    => 'nullable|url|max:1000',
            'source_published_at' => 'nullable|date',
            'source_language'     => 'nullable|string|max:10',
            'news_category_id'    => 'nullable|integer|exists:news_categories,id',
            'sports_category_id'  => 'nullable|integer|exists:sports_categories,id',
            'metadata'            => 'nullable|array',
        ]);

        $import = NewsImport::create($validated);

        return response()->json($import, 201);
    }

    /**
     * Step 2 — n8n marks the import as "processing" before calling AI.
     */
    public function markProcessing(NewsImport $import): JsonResponse
    {
        if ($import->status === 'completed') {
            return response()->json(['error' => 'Already completed'], 409);
        }

        $import->markProcessing();

        return response()->json(['id' => $import->id, 'status' => $import->status]);
    }

    /**
     * Step 3 — n8n submits AI-generated translations and publishes the news.
     *
     * Expected body:
     * {
     *   "translations": [
     *     { "lang": "en", "title": "...", "excerpt": "...", "content": "..." },
     *     { "lang": "uz", "title": "...", "excerpt": "...", "content": "..." },
     *     { "lang": "ru", "title": "...", "excerpt": "...", "content": "..." }
     *   ],
     *   "is_featured": false,
     *   "published_at": "2026-05-19T12:00:00Z"
     * }
     */
    public function publish(Request $request, NewsImport $import): JsonResponse
    {
        if ($import->status === 'completed') {
            return response()->json(['error' => 'Already published', 'news_id' => $import->news_id], 409);
        }

        $validated = $request->validate([
            'translations'           => 'required|array|min:1',
            'translations.*.lang'    => 'required|string|size:2',
            'translations.*.title'   => 'required|string|max:300',
            'translations.*.excerpt' => 'nullable|string|max:1000',
            'translations.*.content' => 'required|string',
            'is_featured'            => 'boolean',
            'published_at'           => 'nullable|date',
            'tags'                   => 'nullable|array',
            'tags.*'                 => 'string|max:100',
        ]);

        try {
            DB::transaction(function () use ($validated, $import) {
                $news = News::create([
                    'news_category_id'   => $import->news_category_id,
                    'sports_category_id' => $import->sports_category_id,
                    'image_path'         => $import->source_image_url,
                    'source_name'        => $import->source_name,
                    'source_url'         => $import->source_url,
                    'status'             => 'published',
                    'is_featured'        => $validated['is_featured'] ?? false,
                    'published_at'       => $validated['published_at'] ?? now(),
                ]);

                foreach ($validated['translations'] as $t) {
                    $lang = Language::where('code', $t['lang'])->first();
                    if (! $lang) {
                        continue;
                    }

                    $baseSlug = Str::slug($t['title']);
                    $slug     = $baseSlug;
                    $counter  = 1;
                    while (NewsTranslation::where('language_id', $lang->id)->where('slug', $slug)->exists()) {
                        $slug = $baseSlug.'-'.$counter++;
                    }

                    NewsTranslation::create([
                        'news_id'     => $news->id,
                        'language_id' => $lang->id,
                        'title'       => $t['title'],
                        'slug'        => $slug,
                        'excerpt'     => $t['excerpt'] ?? null,
                        'content'     => $t['content'],
                    ]);
                }

                // Tags: parser tomonidan aniqlangan + Gemini tomonidan taklif qilingan
                $tagSlugs = array_unique(array_merge(
                    $import->metadata['suggested_tags'] ?? [],
                    $validated['tags'] ?? []
                ));

                if (! empty($tagSlugs)) {
                    $tagIds = collect($tagSlugs)->map(function (string $slug) {
                        return NewsTag::firstOrCreate(
                            ['slug' => $slug],
                            ['name' => ucwords(str_replace('-', ' ', $slug))]
                        )->id;
                    })->filter()->values()->toArray();

                    $news->tags()->sync($tagIds);
                }

                $import->update(['status' => 'completed', 'news_id' => $news->id]);
            });

            return response()->json([
                'success' => true,
                'news_id' => $import->fresh()->news_id,
            ], 201);
        } catch (\Throwable $e) {
            $import->markFailed($e->getMessage());

            return response()->json(['error' => 'Publish failed', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Mark an import as failed (e.g. AI call failed in n8n).
     */
    public function markFailed(Request $request, NewsImport $import): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $import->markFailed($validated['reason'] ?? 'Unknown error from n8n');

        return response()->json(['id' => $import->id, 'status' => $import->status, 'retry_count' => $import->retry_count]);
    }
}
