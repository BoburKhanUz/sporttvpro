<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Language extends Model
{
    protected $fillable = [
        'code',
        'name',
        'native_name',
        'direction',
        'status',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    /* ── Scopes ── */

    public function scopeEnabled($query)
    {
        return $query->where('status', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /* ── Relations ── */

    public function newsTranslations(): HasMany
    {
        return $this->hasMany(NewsTranslation::class);
    }
}
