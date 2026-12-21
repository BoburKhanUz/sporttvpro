<?php

namespace App\Services;

use App\Models\Language;
use Illuminate\Support\Facades\Cache;

class SeoService
{
    /**
     * Generate hreflang links for a news article.
     */
    public function hreflangsForNews(int $newsId, array $translationsMap): array
    {
        $hreflangs = [];
        $languages = Cache::remember('languages.enabled', 3600, fn () =>
            Language::enabled()->get()
        );

        foreach ($languages as $lang) {
            if (isset($translationsMap[$lang->code])) {
                $tr = $translationsMap[$lang->code];
                $hreflangs[$lang->code] = route('news.show', [
                    'locale' => $lang->code,
                    'news' => $newsId,
                    'slug' => $tr['slug'],
                ]);
            }
        }

        return $hreflangs;
    }

    /**
     * Generate hreflang links for a static page route.
     */
    public function hreflangsForRoute(string $routeName, array $params = []): array
    {
        $hreflangs = [];
        $languages = Cache::remember('languages.enabled', 3600, fn () =>
            Language::enabled()->get()
        );

        foreach ($languages as $lang) {
            $hreflangs[$lang->code] = route($routeName, array_merge(
                ['locale' => $lang->code],
                $params,
            ));
        }

        return $hreflangs;
    }

    /**
     * Build meta tags array with full OG + Twitter Card support.
     */
    public function meta(string $title, string $description, ?string $image = null, string $type = 'website'): array
    {
        return [
            'metaTitle' => $title . ' | SPORTTV.PRO',
            'metaDescription' => $description,
            'metaImage' => $image,
            'ogType' => $type,
            'ogUrl' => url()->current(),
            'ogLocale' => str_replace('-', '_', app()->getLocale()),
        ];
    }

    /**
     * Build article-specific meta (for news pages).
     */
    public function articleMeta(
        string $title,
        string $description,
        ?string $image = null,
        ?string $publishedAt = null,
        ?string $modifiedAt = null,
        ?string $author = null,
        ?string $section = null,
        array $tags = [],
    ): array {
        return array_merge($this->meta($title, $description, $image, 'article'), [
            'articlePublishedTime' => $publishedAt,
            'articleModifiedTime' => $modifiedAt,
            'articleAuthor' => $author ?? 'SPORTTV.PRO',
            'articleSection' => $section,
            'articleTags' => $tags,
        ]);
    }
}
