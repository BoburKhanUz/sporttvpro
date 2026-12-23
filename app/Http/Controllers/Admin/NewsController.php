<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsTag;
use App\Models\NewsTranslation;
use App\Models\SportsCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NewsController extends Controller
{
    public function index()
    {
        $news = News::with(['category:id,name', 'sport:id,name', 'translations:id,news_id,language_id,title', 'tags:id,name'])
            ->latest()
            ->paginate(20);

        return view('admin.news.index', compact('news'));
    }

    public function create()
    {
        $categories = NewsCategory::active()->get();
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $languages = Language::enabled()->orderBy('sort_order')->get();
        $tags = NewsTag::orderBy('name')->get();

        return view('admin.news.create', compact('categories', 'sports', 'languages', 'tags'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'news_category_id' => 'nullable|exists:news_categories,id',
            'sports_category_id' => 'nullable|exists:sports_categories,id',
            'source_name' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:2048',
            'status' => 'required|in:draft,ready,published,archived',
            'is_featured' => 'boolean',
            'image' => 'nullable|image|max:5120',
            'published_at' => 'nullable|date',
            'tags_string' => 'nullable|string|max:2000',
            'translations' => 'required|array|min:1',
            'translations.*.language_id' => 'required|exists:languages,id',
            'translations.*.title' => 'required|string|max:255',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'required|string',
            'translations.*.meta_title' => 'nullable|string|max:255',
            'translations.*.meta_description' => 'nullable|string|max:500',
        ]);

        $newsData = collect($validated)->only([
            'news_category_id', 'sports_category_id', 'source_name',
            'source_url', 'status', 'is_featured', 'published_at',
        ])->toArray();

        if ($request->hasFile('image')) {
            $newsData['image_path'] = $request->file('image')->store('news', 'public');
        }

        $news = News::create($newsData);

        // Translations
        foreach ($validated['translations'] as $trData) {
            $trData['content'] = $this->sanitizeHtml($trData['content']);
            if (isset($trData['excerpt'])) {
                $trData['excerpt'] = $this->sanitizeHtml($trData['excerpt']);
            }
            $slug = Str::slug($trData['title']) ?: 'news';
            $baseSlug = $slug;
            $counter = 1;
            while (NewsTranslation::where('language_id', $trData['language_id'])->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $trData['slug'] = $slug;
            $news->translations()->create($trData);
        }

        // Tags — create or find by name
        if (! empty($validated['tags_string'])) {
            $tagNames = array_filter(array_map('trim', explode(',', $validated['tags_string'])));
            $tagIds = [];
            foreach ($tagNames as $name) {
                $tag = NewsTag::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name]
                );
                $tagIds[] = $tag->id;
            }
            $news->tags()->sync($tagIds);
        }

        return redirect()->route('admin.news.index')
            ->with('success', 'News created successfully.');
    }

    public function edit(News $news)
    {
        $news->load(['translations', 'tags']);
        $categories = NewsCategory::active()->get();
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $languages = Language::enabled()->orderBy('sort_order')->get();
        $tags = NewsTag::orderBy('name')->get();

        return view('admin.news.edit', compact('news', 'categories', 'sports', 'languages', 'tags'));
    }

    public function update(Request $request, News $news)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'news_category_id' => 'nullable|exists:news_categories,id',
            'sports_category_id' => 'nullable|exists:sports_categories,id',
            'source_name' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:2048',
            'status' => 'required|in:draft,ready,published,archived',
            'is_featured' => 'boolean',
            'image' => 'nullable|image|max:5120',
            'published_at' => 'nullable|date',
            'tags_string' => 'nullable|string|max:2000',
            'translations' => 'required|array|min:1',
            'translations.*.language_id' => 'required|exists:languages,id',
            'translations.*.title' => 'required|string|max:255',
            'translations.*.excerpt' => 'nullable|string',
            'translations.*.content' => 'required|string',
            'translations.*.meta_title' => 'nullable|string|max:255',
            'translations.*.meta_description' => 'nullable|string|max:500',
        ]);

        $newsData = collect($validated)->only([
            'news_category_id', 'sports_category_id', 'source_name',
            'source_url', 'status', 'is_featured', 'published_at',
        ])->toArray();

        // Clean up old image when replacing
        if ($request->hasFile('image')) {
            if ($news->image_path) {
                Storage::disk('public')->delete($news->image_path);
            }
            $newsData['image_path'] = $request->file('image')->store('news', 'public');
        }

        $news->update($newsData);

        // Smart upsert translations (preserves IDs/timestamps)
        $existingIds = $news->translations()->pluck('id', 'language_id');
        $incomingLanguageIds = [];

        foreach ($validated['translations'] as $trData) {
            $trData['content'] = $this->sanitizeHtml($trData['content']);
            if (isset($trData['excerpt'])) {
                $trData['excerpt'] = $this->sanitizeHtml($trData['excerpt']);
            }
            $slug = Str::slug($trData['title']) ?: 'news';
            $baseSlug = $slug;
            $counter = 1;
            while (NewsTranslation::where('language_id', $trData['language_id'])
                ->where('slug', $slug)
                ->where('news_id', '!=', $news->id)
                ->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $trData['slug'] = $slug;
            $langId = $trData['language_id'];
            $incomingLanguageIds[] = $langId;

            if ($existingIds->has($langId)) {
                $news->translations()->where('language_id', $langId)->update($trData);
            } else {
                $news->translations()->create($trData);
            }
        }

        // Remove translations for languages no longer in form
        $news->translations()->whereNotIn('language_id', $incomingLanguageIds)->delete();

        // Tags — create or find by name
        if (! empty($validated['tags_string'])) {
            $tagNames = array_filter(array_map('trim', explode(',', $validated['tags_string'])));
            $tagIds = [];
            foreach ($tagNames as $name) {
                $tag = NewsTag::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name]
                );
                $tagIds[] = $tag->id;
            }
            $news->tags()->sync($tagIds);
        } else {
            $news->tags()->sync([]);
        }

        return redirect()->route('admin.news.index')
            ->with('success', 'News updated successfully.');
    }

    public function destroy(News $news)
    {
        // Clean up image
        if ($news->image_path) {
            Storage::disk('public')->delete($news->image_path);
        }

        $news->delete();

        return redirect()->route('admin.news.index')
            ->with('success', 'News deleted successfully.');
    }

    /**
     * HTML tozalash — HTMLPurifier, `news` profili.
     *
     * ILGARI BU YERDA `strip_tags($html, $allowed)` TURARDI va bu xavfli edi:
     * `strip_tags` TEGLARNI filtrlaydi, ATRIBUTLARNI esa umuman tekshirmaydi.
     * `<a>` oq ro'yxatda bo'lgani uchun `<a onclick="steal()">` yoki
     * `<a href="javascript:...">` bemalol o'tardi — maqola matni esa
     * shablonda `{!! !!}` bilan XOM chiqadi.
     *
     * Asosiy himoya endi MODELDA (NewsTranslation::setContentAttribute), u
     * uchala yozish yo'lini ham qoplaydi. Bu metod esa `excerpt` uchun
     * kerak (unga mutator qo'yilmagan) va `content` uchun ikkinchi qavat
     * bo'lib qoladi — purifier idempotent, ya'ni zarar qilmaydi.
     */
    private function sanitizeHtml(string $html): string
    {
        return clean($html, 'news');
    }

    /**
     * Handle image uploads from TinyMCE editor.
     */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'upload' => 'required|image|max:5120', // 5 MB — CKEditor sends file as 'upload'
        ]);

        $path = $request->file('upload')->store('news', 'public');

        return response()->json([
            'url' => asset('storage/'.$path), // CKEditor 5 expects 'url'
        ]);
    }
}
