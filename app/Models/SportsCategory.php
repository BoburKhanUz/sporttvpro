<?php

namespace App\Models;

use Database\Factories\SportsCategoryFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SportsCategory extends Model
{
    /** @use HasFactory<SportsCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'icon',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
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
                // `name` accessor'i joriy tilga tarjima qiladi: xom qiymatsiz
                // manzil admin panel tiliga qarab har xil chiqardi
                $slug = Str::slug($model->getAttributes()['name']);
                $orig = $slug;
                $i = 1;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $orig.'-'.$i++;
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

    public function scopeHasNews($query)
    {
        return $query->whereHas('news', fn ($q) => $q->where('status', 'published'));
    }

    /* ── Relations ── */

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    public function news(): HasMany
    {
        return $this->hasMany(News::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(SportMatch::class);
    }
}
