<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stream extends Model
{
    protected $fillable = [
        'channel_id',
        'label',
        'url',
        'quality',
        'is_primary',
        'is_active',
        'is_direct',
        'priority',
        'health_status',
        'fail_count',
        'latency_ms',
        'response_code',
        'last_checked_at',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'is_direct' => 'boolean',
        'priority' => 'integer',
        'health_status' => 'integer',
        'fail_count' => 'integer',
        'latency_ms' => 'integer',
        'response_code' => 'integer',
        'last_checked_at' => 'datetime',
    ];

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeHealthy($query)
    {
        return $query->where('health_status', 1);
    }

    /* ── Helpers ── */

    /**
     * Pleyer uchun ma'lumot.
     *
     * To'g'ridan-to'g'ri oqimda video CDN dan tomoshabinga boradi: proksida har
     * bir segment PHP ishchisini band qiladi va bir necha tomoshabinda hammaniki
     * qotadi. Proksi `fallback` bo'lib qoladi. HTTP manbani https sahifa baribir
     * ocholmaydi, shuning uchun u doim proksidan o'tadi.
     *
     * @return array{id: int, label: string, url: string, fallback: ?string, quality: ?string}
     */
    public function toPlayer(?string $label = null): array
    {
        $proxy = route('stream.proxy.manifest', ['stream' => $this->id]);
        $direct = $this->is_direct && str_starts_with(strtolower($this->url), 'https://');

        return [
            'id' => $this->id,
            'label' => $label ?? $this->label,
            'url' => $direct ? $this->url : $proxy,
            'fallback' => $direct ? $proxy : null,
            'quality' => $this->quality,
        ];
    }

    /* ── Relations ── */

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
