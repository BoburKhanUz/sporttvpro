<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class News extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'news_category_id',
        'sports_category_id',
        'image_path',
        'source_name',
        'source_url',
        'status',
        'is_featured',
        'published_at',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Sanasiz "published" maqola saytda hech qayerda chiqmaydi, panelda esa
        // chop etilgan ko'rinadi. Sana o'chirilsa eskisi qoladi — maqola
        // ro'yxat boshiga qaytib chiqmasin.
        static::saving(function (News $news) {
            if ($news->status === 'published' && $news->published_at === null) {
                $news->published_at = $news->getOriginal('published_at') ?? now();
            }
        });
    }

    /* ── Scopes ── */

    public function scopePublished($query)
    {
        return $query
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /** scopePublished() ning bitta yozuv uchun ko'rinishi — shartlar bir xil bo'lsin. */
    public function isPublished(): bool
    {
        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->lessThanOrEqualTo(now());
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /* ── Relations ── */

    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(NewsTranslation::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(NewsTag::class, 'news_tag_pivot');
    }

    /* ── Helpers ── */

    public function translationFor(int $languageId): ?NewsTranslation
    {
        return $this->translations->firstWhere('language_id', $languageId);
    }

    /**
     * Rasm URL'i.
     *
     * `image_path` ikki xil bo'lishi mumkin:
     *   • lokal fayl yo'li  — "news/2026/arsenal.jpg"   -> storage ga qo'shiladi
     *   • tashqi to'liq URL — "https://cdn.bbc.co.uk/..." -> O'ZGARTIRILMAYDI
     *
     * Ilgari bu yerda shart yo'q edi va tashqi URL ham `asset('storage/'.$path)`
     * ichiga qo'shilardi — natijada `/storage/https://cdn.../photo.jpg` degan
     * SINGAN havola chiqardi. Import qilingan maqolalar (n8n yo'li ham, yangi
     * tarjima pipeline'i ham) `source_image_url` ni to'g'ridan-to'g'ri shu
     * ustunga yozadi, shuning uchun xato BARCHA import qilingan yangiliklarga
     * tegardi va `og:image` ham buzilardi.
     *
     * SportMatch::getHomeTeamLogoUrlAttribute() da bu shart allaqachon to'g'ri
     * yozilgan — shu naqshga moslashtirildi.
     */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return str_starts_with($this->image_path, 'http')
            ? $this->image_path
            : asset('storage/'.$this->image_path);
    }
}
