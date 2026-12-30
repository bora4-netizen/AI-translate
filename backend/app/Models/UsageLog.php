<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'ip_address',
        'feature',
        'provider',
        'model',
        'status',
        'billable',
        'input_tokens',
        'output_tokens',
        'units',
        'cost_usd',
        'duration_ms',
        'request_id',
        'error_code',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'billable' => 'boolean',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'units' => 'integer',
            'cost_usd' => 'float',
            'duration_ms' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
