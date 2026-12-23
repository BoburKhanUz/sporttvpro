<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsCategory;
use App\Models\NewsSource;
use App\Models\SportsCategory;
use Illuminate\Http\Request;

/**
 * RSS manbalarni boshqarish.
 *
 * Ilgari 63 ta manba `config/news_sources.php` da qattiq yozilgan edi —
 * manba qo'shish, o'chirish yoki URL tuzatish uchun DEPLOY kerak bo'lardi.
 *
 * Salomatlik ustunlari (`last_checked_at`, `fail_count`, `last_item_at`)
 * shu yerda KO'RSATILADI, lekin TAHRIRLANMAYDI — ularni faqat
 * `news:check-sources` yozadi. Qo'lda o'zgartirish mumkin bo'lsa,
 * ko'rsatkichga ishonib bo'lmasdi.
 */
class NewsSourceController extends Controller
{
    public function index(Request $request)
    {
        $sources = NewsSource::query()
            ->with(['sportsCategory:id,name', 'newsCategory:id,name'])
            // Nosog'lom manbalar YUQORIDA: admin panelga kirishdan maqsad
            // ko'pincha "nima ishlamayapti" ni ko'rish.
            ->when($request->query('filter') === 'unhealthy', fn ($q) => $q->unhealthy())
            ->when($request->query('filter') === 'disabled', fn ($q) => $q->where('enabled', false))
            ->orderByDesc('fail_count')
            ->ordered()
            ->paginate(30)
            ->withQueryString();

        return view('admin.news-sources.index', [
            'sources' => $sources,
            'unhealthyCount' => NewsSource::unhealthy()->count(),
            'disabledCount' => NewsSource::where('enabled', false)->count(),
            'filter' => $request->query('filter'),
        ]);
    }

    public function create()
    {
        return view('admin.news-sources.create', $this->formOptions());
    }

    public function store(Request $request)
    {
        $source = NewsSource::create($this->validated($request));

        return redirect()->route('admin.news-sources.index')
            ->with('success', "Manba qo'shildi: {$source->name}");
    }

    public function edit(NewsSource $newsSource)
    {
        return view('admin.news-sources.edit', array_merge(
            $this->formOptions(),
            ['newsSource' => $newsSource],
        ));
    }

    public function update(Request $request, NewsSource $newsSource)
    {
        $newsSource->update($this->validated($request, $newsSource));

        return redirect()->route('admin.news-sources.index')
            ->with('success', "Manba yangilandi: {$newsSource->name}");
    }

    public function destroy(NewsSource $newsSource)
    {
        $name = $newsSource->name;
        $newsSource->delete();

        return redirect()->route('admin.news-sources.index')
            ->with('success', "Manba o'chirildi: {$name}");
    }

    /**
     * Nosozlik hisobini nolga tushiradi.
     *
     * NEGA ALOHIDA AMAL: URL tuzatilgandan keyin manba "nosog'lom" bo'lib
     * turaverardi — keyingi haftalik tekshiruvgacha. Bu tugma adminga
     * "men tuzatdim, qayta sinab ko'r" deyish imkonini beradi.
     */
    public function resetHealth(NewsSource $newsSource)
    {
        $newsSource->forceFill([
            'fail_count' => 0,
            'last_error' => null,
        ])->save();

        return back()->with('success', "Nosozlik hisobi tozalandi: {$newsSource->name}");
    }

    /* ── yordamchilar ── */

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'sportsCategories' => SportsCategory::orderBy('name')->get(['id', 'name']),
            'newsCategories' => NewsCategory::orderBy('name')->get(['id', 'name']),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?NewsSource $existing = null): array
    {
        $request->merge(['enabled' => $request->boolean('enabled')]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            // `rss` UNIQUE: bir xil manbani ikki marta qo'shish = har maqola
            // uchun ikki marta tashqi so'rov. Config'da aynan shu xato bor
            // edi — ikkita manba bir xil URL ga ishora qilardi.
            'rss' => [
                'required',
                'url',
                'max:500',
                'unique:news_sources,rss'.($existing ? ','.$existing->id : ''),
            ],
            'language' => 'required|string|size:2',
            'sports_category_id' => 'nullable|exists:sports_categories,id',
            'news_category_id' => 'nullable|exists:news_categories,id',
            'enabled' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
            'default_tags' => 'nullable|string|max:500',
        ]);

        // Teglar formada vergul bilan ajratilgan matn, bazada JSON massiv.
        $validated['default_tags'] = collect(explode(',', (string) ($validated['default_tags'] ?? '')))
            ->map(fn ($tag) => trim($tag))
            ->filter()
            ->values()
            ->all();

        $validated['sort_order'] ??= 0;

        return $validated;
    }
}
