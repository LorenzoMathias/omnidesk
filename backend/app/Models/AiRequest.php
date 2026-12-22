<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRequest extends Model
{
    public $timestamps = false;

    protected $table = 'ai_requests';

    protected $fillable = [
        'user_id',
        'ticket_id',
        'action',
        'requested_provider',
        'provider',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'cached_tokens',
        'cache_hit',
        'fallback_used',
        'latency_ms',
        'estimated_cost_usd',
        'sources_count',
        'status',
        'error_message',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'cached_tokens' => 'integer',
            'cache_hit' => 'boolean',
            'fallback_used' => 'boolean',
            'latency_ms' => 'integer',
            'estimated_cost_usd' => 'float',
            'sources_count' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
