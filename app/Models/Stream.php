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

    /* ── Relations ── */

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
