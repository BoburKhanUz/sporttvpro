<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsTranslation;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NewsController extends Controller
{
    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $query = News::with(['translations', 'category'])
            ->orderByDesc('published_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Javobda maqolalarning to'liq matni bor — cheksiz sahifa butun
        // jadvalni xotiraga tortardi.
        $perPage = max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', 20)));

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $languageIds = $this->languageIds();

        $validated = $request->validate([
            'status' => 'in:draft,published,archived',
            'is_featured' => 'boolean',
            'published_at' => 'nullable|date',
            'image_path' => 'nullable|string|max:255',
            'source_name' => 'nullable|string|max:200',
            'source_url' => 'nullable|url|max:500',
            'news_category_id' => 'nullable|integer|exists:news_categories,id',
            'sports_category_id' => 'nullable|integer|exists:sports_categories,id',
            'translations' => 'required|array|min:1',
            'translations.*.lang' => ['required', 'string', 'distinct', Rule::in(array_keys($languageIds))],
            // 255 — ustun uzunligi: uzunroq qiymat Postgres'da 500 berardi.
            'translations.*.title' => 'required|string|max:255',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'required|string',
            'translations.*.slug' => 'nullable|string|max:255',
        ]);

        $news = $this->write(function () use ($validated, $languageIds): News {
            $news = News::create([
                'news_category_id' => $validated['news_category_id'] ?? null,
                'sports_category_id' => $validated['sports_category_id'] ?? null,
                'image_path' => $validated['image_path'] ?? null,
                'source_name' => $validated['source_name'] ?? null,
                'source_url' => $validated['source_url'] ?? null,
                'status' => $validated['status'] ?? 'draft',
                'is_featured' => $validated['is_featured'] ?? false,
                'published_at' => $validated['published_at'] ?? null,
            ]);

            foreach ($validated['translations'] as $index => $t) {
                $this->createTranslation($news, $t, $languageIds[$t['lang']], $index);
            }

            return $news;
        });

        return response()->json($news->load('translations'), 201);
    }

    public function update(Request $request, News $news): JsonResponse
    {
        $languageIds = $this->languageIds();

        $validated = $request->validate([
            'status' => 'sometimes|in:draft,published,archived',
            'is_featured' => 'sometimes|boolean',
            'published_at' => 'sometimes|nullable|date',
            'image_path' => 'sometimes|nullable|string|max:255',
            'source_name' => 'sometimes|nullable|string|max:200',
            'source_url' => 'sometimes|nullable|url|max:500',
            'news_category_id' => 'sometimes|nullable|integer|exists:news_categories,id',
            'sports_category_id' => 'sometimes|nullable|integer|exists:sports_categories,id',
            'translations' => 'sometimes|array',
            'translations.*.lang' => ['required', 'string', 'distinct', Rule::in(array_keys($languageIds))],
            'translations.*.title' => 'required|string|max:255',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'nullable|string',
            'translations.*.slug' => 'nullable|string|max:255',
        ]);

        $this->write(function () use ($validated, $news, $languageIds): void {
            // Qayta urinishda model bekor qilingan qiymatlarni "saqlangan" deb
            // hisoblaydi va update() hech narsa yozmasdi.
            $news->refresh();
            $news->update(collect($validated)->except('translations')->toArray());

            foreach ($validated['translations'] ?? [] as $index => $t) {
                $languageId = $languageIds[$t['lang']];
                $translation = $news->translations()->where('language_id', $languageId)->first();

                if (! $translation) {
                    $this->createTranslation($news, $t, $languageId, $index);

                    continue;
                }

                // Slug ataylab tegilmaydi: maqolaning ommaviy manzili o'zgarib
                // ketmasin.
                $attributes = ['title' => $t['title']];

                if (array_key_exists('excerpt', $t)) {
                    $attributes['excerpt'] = $t['excerpt'];
                }

                // Faqat sarlavhani tuzatgan mijoz maqola matnini yo'qotmasin.
                if (isset($t['content'])) {
                    $attributes['content'] = $t['content'];
                }

                $translation->update($attributes);
            }
        });

        return response()->json($news->fresh('translations'));
    }

    public function destroy(News $news): JsonResponse
    {
        $news->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * Yoqilgan tillar: kod => id. Keshdan emas, bazadan — endigina yoqilgan
     * til bir soat 422 bermasin.
     *
     * @return array<string, int>
     */
    private function languageIds(): array
    {
        return Language::enabled()->pluck('id', 'code')->all();
    }

    /** @param  array<string, mixed>  $t */
    private function createTranslation(News $news, array $t, int $languageId, int|string $index): void
    {
        if (! isset($t['content'])) {
            throw ValidationException::withMessages([
                "translations.{$index}.content" => 'Content is required for a new translation.',
            ]);
        }

        $slug = $t['slug'] ?? null;

        // Mijoz aniq so'ragan slugni jimgina boshqasiga almashtirmaymiz — u
        // havolani o'zi yasayotgan bo'lishi mumkin.
        if ($slug !== null && NewsTranslation::slugTaken($slug, $languageId)) {
            throw ValidationException::withMessages([
                "translations.{$index}.slug" => 'The slug has already been taken for this language.',
            ]);
        }

        $news->translations()->create([
            'language_id' => $languageId,
            'title' => $t['title'],
            'slug' => $slug ?? NewsTranslation::uniqueSlug(null, $t['title'], $languageId),
            'excerpt' => $t['excerpt'] ?? null,
            'content' => $t['content'],
        ]);
    }

    /**
     * Slug bandligini tekshirish va yozish orasida parallel so'rov o'sha slugni
     * egallab olishi mumkin. Qayta urinish band slugni endi ko'radi va
     * keyingisini tanlaydi (aniq slug bo'lsa — 422).
     */
    private function write(Closure $callback): mixed
    {
        return retry(
            3,
            fn () => DB::transaction($callback),
            when: fn (\Throwable $e): bool => $e instanceof UniqueConstraintViolationException,
        );
    }
}
