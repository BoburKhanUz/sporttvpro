<?php

namespace App\Services;

use App\Models\Language;
use App\Models\League;
use App\Models\Team;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SeoService
{
    /** Qidiruv natijasida sarlavha taxminan shu uzunlikda kesiladi. */
    protected const TITLE_LIMIT = 65;

    protected const DESCRIPTION_LIMIT = 165;

    /** Open Graph `til_HUDUD` shaklini kutadi: yalang'och `uz` tashlab yuboriladi. */
    protected const OG_LOCALES = [
        'en' => 'en_US', 'uz' => 'uz_UZ', 'ru' => 'ru_RU', 'es' => 'es_ES', 'ar' => 'ar_AR',
    ];

    /**
     * Sayt egasi — bosh sahifa va yangilik JSON-LD'si bitta yozuvga qarasin.
     *
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        return array_filter([
            '@type' => 'Organization',
            '@id' => url('/').'/#organization',
            'name' => 'SPORTTV.PRO',
            'url' => url('/'),
            'logo' => [
                '@type' => 'ImageObject',
                'url' => asset('images/logo-512.png'),
                'width' => 512,
                'height' => 512,
            ],
            'sameAs' => array_values(array_filter(config('site.social', []))),
        ]);
    }

    /**
     * Jamoa. `@id` tilga bog'liq emas: besh tildagi sahifa ham, o'yin va jadval ham
     * bitta jamoani nazarda tutayotgani shundan bilinadi.
     *
     * @return array<string, mixed>
     */
    public static function team(Team $team): array
    {
        return array_filter([
            '@type' => 'SportsTeam',
            '@id' => url('/').'/#team-'.$team->slug,
            'name' => $team->name,
            'url' => route('team.show', ['locale' => app()->getLocale(), 'team' => $team->slug]),
            'logo' => $team->logo_url,
        ]);
    }

    /** @return array<string, mixed> */
    public static function league(League $league): array
    {
        return array_filter([
            '@type' => 'SportsOrganization',
            '@id' => url('/').'/#league-'.$league->slug,
            'name' => $league->name,
            // Jadvalsiz ligada bu manzil 404 beradi
            'url' => $league->is_active && $league->has_standings
                ? route('standings.show', ['locale' => app()->getLocale(), 'league' => $league->slug])
                : null,
            'logo' => $league->logo_url,
        ]);
    }

    public static function ogLocale(string $locale): string
    {
        return self::OG_LOCALES[$locale] ?? str_replace('-', '_', $locale);
    }

    /**
     * Generate hreflang links for a news article.
     */
    public function hreflangsForNews(int $newsId, array $translationsMap): array
    {
        $hreflangs = [];
        $languages = Cache::remember('languages.enabled', 3600, fn () => Language::enabled()->get()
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
        $languages = Cache::remember('languages.enabled', 3600, fn () => Language::enabled()->get()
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
     *
     * @param  array<string, int|string>  $query  Sahifani boshqasidan ajratadigan
     *                                            parametrlar (`page`, `date`). Qolganlari canonical'ga tushmaydi: har bir
     *                                            tasodifiy `?utm=` alohida sahifa bo'lib ketardi.
     * @param  bool  $noindex  Bo'sh sahifa: ochiladi, lekin indeksga taklif qilinmaydi.
     */
    public function meta(
        string $title,
        string $description,
        ?string $image = null,
        string $type = 'website',
        array $query = [],
        bool $noindex = false,
    ): array {
        $branded = $title.' | SPORTTV.PRO';
        $canonical = url()->current().($query ? '?'.http_build_query($query) : '');

        return [
            // Uzun sarlavhada o'yin nomi emas, sayt nomi qurbon bo'lsin
            'metaTitle' => mb_strlen($branded) > self::TITLE_LIMIT ? $title : $branded,
            'metaDescription' => Str::limit($description, self::DESCRIPTION_LIMIT, '…', preserveWords: true),
            'metaImage' => $image,
            'ogType' => $type,
            'canonical' => $canonical,
            'ogUrl' => $canonical,
            'ogLocale' => self::ogLocale(app()->getLocale()),
            'noindex' => $noindex,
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
