<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
