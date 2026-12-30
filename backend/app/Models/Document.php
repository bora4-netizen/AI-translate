<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    protected $fillable = [
        'user_id',
        'original_name',
        'stored_path',
        'mime_type',
        'extension',
        'size',
        'checksum',
        'malware_scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'malware_scanned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(DocumentTranslation::class);
    }
}
