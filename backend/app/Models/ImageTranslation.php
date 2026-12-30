<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImageTranslation extends Model
{
    protected $fillable = [
        'user_id',
        'original_name',
        'original_path',
        'mime_type',
        'size',
        'width',
        'height',
        'translated_image_path',
        'source_language',
        'target_language',
        'status',
        'blocks',
        'source_text',
        'translated_text',
        'provider',
        'model',
        'ip_address',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
