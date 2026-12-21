<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'event_type',
        'channel_id',
        'stream_id',
        'match_id',
        'session_id',
        'ip_address',
        'user_agent',
        'country_code',
        'referrer',
        'error_type',
        'watch_duration',
        'stream_index',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    /* ── Relations ── */

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }
}
