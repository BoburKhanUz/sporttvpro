<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsImport extends Model
{
    protected $fillable = [
        'source_url',
        'source_name',
        'source_title',
        'source_content',
        'source_image_url',
        'source_published_at',
        'source_language',
        'news_category_id',
        'sports_category_id',
        'status',
        'error_message',
        'retry_count',
        'news_id',
        'metadata',
        'translation_payload',
        'translation_fingerprint',
    ];

    protected $casts = [
        'source_published_at' => 'datetime',
        'metadata' => 'array',
        // Tarjima natijasi bazaga yozilishidan OLDIN shu yerda turadi —
        // DB xatosida qayta urinish uni o'qiydi va Claude'ga qayta
        // to'lamaydi. Batafsil: TranslationWriter::rememberTranslation().
        'translation_payload' => 'array',
        'retry_count' => 'integer',
    ];

    public function news(): BelongsTo
    {
        return $this->belongsTo(News::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function markProcessing(): void
    {
        $this->update(['status' => 'processing']);
    }

    public function markFailed(string $reason): void
    {
        $this->update([
            'status' => 'failed',
            'error_message' => $reason,
            'retry_count' => $this->retry_count + 1,
        ]);
    }
}
