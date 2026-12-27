<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class NewsTranslation extends Model
{
    protected $fillable = [
        'news_id',
        'language_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'meta_title',
        'meta_description',
    ];

    /* ── Sanitatsiya ── */

    /**
     * Maqola matnini HTMLPurifier bilan tozalaydi.
     *
     * ──────────────────── NEGA AYNAN MODELDA ────────────────────
     * `content` shablonda XOM chiqadi (`{!! $tr->content !!}` —
     * news/show.blade.php), ya'ni unda nima bo'lsa brauzer shuni bajaradi.
     * Unga UCH yo'ldan ma'lumot kiradi:
     *   1. Admin paneli      (Admin\NewsController)
     *   2. Claude tarjimasi  (TranslationWriter)
     *   3. Tashqi n8n API    (Api\NewsImportController)
     *
     * Ilgari faqat BIRINCHI yo'l tozalanardi va u ham `strip_tags($html,
     * $allowed)` bilan — bu funksiya TEGLARNI filtrlaydi, ATRIBUTLARNI esa
     * YO'Q. `<a>` ruxsat etilgani uchun `<a onclick="...">`,
     * `<a href="javascript:...">` va `<img onerror="...">` bemalol o'tardi.
     * Qolgan ikki yo'l umuman tozalanmasdi — Claude'ga esa matn tashqi RSS
     * manbalaridan keladi, ya'ni prompt injection yo'li ochiq edi.
     *
     * Tozalash controller'da emas, MODELDA turibdi: shunda uchala yo'l ham,
     * kelajakda qo'shiladigani ham avtomatik qoplanadi va "bu yerda
     * tozalashni unutibmiz" holati umuman bo'lmaydi.
     *
     * Profil: config/purifier.php → settings.news.
     *
     * IDEMPOTENT: tozalangan matnni qayta tozalash xavfsiz, shuning uchun
     * `updateOrCreate` yoki qayta saqlash matnni buzmaydi.
     */
    public function setContentAttribute(?string $value): void
    {
        $this->attributes['content'] = ($value === null || $value === '')
            ? $value
            : clean($value, 'news');
    }

    /* ── Slug ── */

    /**
     * unique(language_id, slug) ni buzmaydigan slug.
     *
     * Modelda, chunki tarjima (TranslationWriter) va API bitta qoidaga
     * tayanishi kerak: aks holda biri tuzatilib, ikkinchisi 500 beraverardi.
     *
     * Yumshoq o'chirilgan yangiliklarning tarjimasi jadvalda QOLADI va slugni
     * band qilib turadi — so'rov to'g'ridan-to'g'ri shu jadvalga, `news` ga
     * bog'lanmasdan qilinadi, shuning uchun ular ham hisobga olinadi.
     */
    public static function uniqueSlug(?string $slug, string $title, int $languageId): string
    {
        // Sarlavha faqat belgi/emoji bo'lsa Str::slug bo'sh qaytadi; bo'sh
        // slug esa `/news/{id}-{slug}.html` marshrutini buzadi.
        $base = Str::slug((string) $slug) ?: Str::slug($title) ?: 'news';
        $base = Str::limit($base, 180, '');

        $candidate = $base;

        for ($suffix = 2; self::slugTaken($candidate, $languageId); $suffix++) {
            $candidate = $suffix <= 50
                ? $base.'-'.$suffix
                : $base.'-'.Str::lower(Str::random(8));
        }

        return $candidate;
    }

    public static function slugTaken(string $slug, int $languageId): bool
    {
        return self::query()
            ->where('language_id', $languageId)
            ->where('slug', $slug)
            ->exists();
    }

    /* ── O'qish vaqti ── */

    /**
     * Taxminiy o'qish vaqti (daqiqa).
     *
     * `str_word_count()` faqat lotin harflarini biladi: rus va arab matnida
     * har doim 1 daqiqa chiqardi. Teg oldiga probel qo'yiladi, aks holda
     * `<p>bir</p><p>ikki</p>` bitta "birikki" so'ziga aylanadi.
     */
    public function readingMinutes(int $wordsPerMinute = 200): int
    {
        $text = strip_tags(str_replace('<', ' <', (string) $this->content));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $words = preg_match_all("/[\p{L}\p{N}\p{M}]+(?:['’‘`-][\p{L}\p{N}\p{M}]+)*/u", $text);

        return max(1, (int) ceil((int) $words / $wordsPerMinute));
    }

    /* ── Relations ── */

    public function news(): BelongsTo
    {
        return $this->belongsTo(News::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }
}
