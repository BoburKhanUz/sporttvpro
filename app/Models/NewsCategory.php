<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Casts\Attribute;

class NewsCategory extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /* ── Accessors ── */

    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => __($value),
        );
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->slug)) {
                $slug = Str::slug($model->name);
                $orig = $slug;
                $i = 1;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $orig . '-' . $i++;
                }
                $model->slug = $slug;
            }
        });
    }

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /* ── Relations ── */

    public function news(): HasMany
    {
        return $this->hasMany(News::class);
    }
}
