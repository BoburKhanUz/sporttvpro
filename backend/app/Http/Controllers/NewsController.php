<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Models\NewsTag;
use App\Models\SportsCategory;
use App\Services\LanguageService;
use App\Services\SeoService;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function __construct(
        protected LanguageService $languageService,
        protected SeoService $seoService,
    ) {}

    public function index(string $locale, ?string $sport = null)
    {
        $langId = $this->languageService->getIdByCode($locale);

        $activeSport = null;
        if ($sport) {
            // Yo'q yoki o'chirilgan sport butun ro'yxatni 200 bilan qaytarmasin:
            // qidiruv tizimi uchun bu cheksiz dublikat sahifa (CategoryController kabi 404).
            $activeSport = SportsCategory::active()->where('slug', $sport)->firstOrFail();
        }

        $query = News::published()
            ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at');

        if ($activeSport) {
            $query->where('sports_category_id', $activeSport->id);
        }

        $news = $query->paginate(18)->withQueryString();
        // Oxirgi sahifadan keyingisi bo'sh ro'yxatni 200 bilan qaytarardi — cheksiz sahifalar
        abort_if($news->currentPage() > $news->lastPage(), 404);

        $sportsCategories = SportsCategory::active()
            ->hasNews()
            ->withCount(['news' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            $activeSport ? __(':sport — News', ['sport' => $activeSport->name]) : __('Sports News'),
            $activeSport
                ? __('Latest :sport news on SPORTTV.PRO', ['sport' => $activeSport->name])
                : __('Latest sports news on SPORTTV.PRO'),
            query: $news->onFirstPage() ? [] : ['page' => $news->currentPage()],
            noindex: $news->isEmpty(),
        );
        // Keyingi sahifalarda hreflang yo'q: tarjimalar soni tilga qarab farq
        // qiladi, boshqa tilda shu raqamli sahifa bo'lmasligi mumkin.
        $hreflangs = match (true) {
            ! $news->onFirstPage() => [],
            $activeSport !== null => $this->seoService->hreflangsForRoute('news.bySport', ['sport' => $activeSport->slug]),
            default => $this->seoService->hreflangsForRoute('news.index'),
        };

        return view('pages.news.index', compact('news', 'sportsCategories', 'activeSport', 'seo', 'hreflangs'));
    }

    public function byTag(string $locale, NewsTag $tag, Request $request)
    {
        $langId = $this->languageService->getIdByCode($locale);

        $news = News::published()
            ->whereHas('tags', fn ($q) => $q->where('news_tags.id', $tag->id))
            ->whereHas('translations', fn ($q) => $q->where('language_id', $langId))
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at')
            ->paginate(18)
            ->withQueryString();
        abort_if($news->currentPage() > $news->lastPage(), 404);

        $sportsCategories = SportsCategory::active()
            ->hasNews()
            ->withCount(['news' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('sort_order')
            ->get();

        $seo = $this->seoService->meta(
            __('#:tag — News', ['tag' => $tag->name]),
            __('News tagged with #:tag on SPORTTV.PRO', ['tag' => $tag->name]),
            query: $news->onFirstPage() ? [] : ['page' => $news->currentPage()],
            // Bitta maqolali teg sahifasi shu maqolaning nusxasi, xolos
            noindex: $news->total() < 2,
        );
        $hreflangs = $news->onFirstPage()
            ? $this->seoService->hreflangsForRoute('news.byTag', ['tag' => $tag->slug])
            : [];

        $activeTag = $tag;

        return view('pages.news.index', compact('news', 'sportsCategories', 'seo', 'hreflangs', 'activeTag'));
    }

    public function show(string $locale, News $news, string $slug)
    {
        $langId = $this->languageService->getIdByCode($locale);

        $news->load([
            'translations.language',
            'tags:id,name,slug',
            'category:id,name,slug',
            'sport:id,name,slug,icon',
        ]);

        $tr = $news->translations->firstWhere('language_id', $langId);
        abort_if(! $tr || ! $news->isPublished(), 404);

        // Redirect to correct slug if mismatch
        if ($slug !== $tr->slug) {
            return redirect()->route('news.show', [
                'locale' => $locale,
                'news' => $news->id,
                'slug' => $tr->slug,
            ], 301);
        }

        $readingTime = $tr->readingMinutes();

        // Related articles (same category or sport, exclude current)
        $relatedNews = News::published()
            ->where('id', '!=', $news->id)
            ->where(function ($q) use ($news) {
                if ($news->news_category_id) {
                    $q->where('news_category_id', $news->news_category_id);
                }
                if ($news->sports_category_id) {
                    $q->orWhere('sports_category_id', $news->sports_category_id);
                }
            })
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'category:id,name,slug',
                'sport:id,name,slug,icon',
            ])
            ->latest('published_at')
            ->take(4)
            ->get();

        // Build hreflang map from all translations
        $translationsMap = [];
        foreach ($news->translations as $translation) {
            $code = $translation->language?->code;
            if ($code) {
                $translationsMap[$code] = ['slug' => $translation->slug];
            }
        }
        $hreflangs = $this->seoService->hreflangsForNews($news->id, $translationsMap);

        // Til almashtirgich uchun: har tilning slug'i o'ziniki, tarjima yo'q
        // tilda esa maqola 404 beradi — o'sha tildagi yangiliklar ro'yxatiga
        // yo'naltiramiz. hreflang'ga bu zaxira QO'SHILMAYDI: u boshqa sahifa.
        $languageUrls = $hreflangs + $this->seoService->hreflangsForRoute('news.index');

        $seo = $this->seoService->articleMeta(
            $tr->meta_title ?? $tr->title,
            $tr->meta_description ?? ($tr->excerpt ?? ''),
            $news->image_url,
            $news->published_at?->toIso8601String(),
            // Shu tildagi MATN qachon o'zgargani: kategoriya yoki belgini almashtirish yangilash emas
            $tr->updated_at?->max($news->published_at)->toIso8601String(),
            'SPORTTV.PRO',
            $news->category?->name,
            $news->tags->pluck('name')->toArray(),
        );

        // Latest news for sidebar (exclude current)
        $latestNews = News::published()
            ->where('id', '!=', $news->id)
            ->with([
                'translations' => fn ($q) => $q->where('language_id', $langId),
                'sport:id,name,icon',
            ])
            ->latest('published_at')
            ->take(5)
            ->get();

        return view('pages.news.show', compact('news', 'tr', 'seo', 'hreflangs', 'languageUrls', 'readingTime', 'relatedNews', 'latestNews'));
    }
}
