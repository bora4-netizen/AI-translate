<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    protected $fillable = [
        'user_id',
        'preferred_source_language',
        'preferred_target_language',
        'theme',
        'formality_mode',
        'auto_speak',
        'save_history',
        'default_voice',
        'extra',
    ];

    protected function casts(): array
    {
        return [
            'auto_speak' => 'boolean',
            'save_history' => 'boolean',
            'extra' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
