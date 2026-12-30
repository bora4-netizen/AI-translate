<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Translation extends Model
{
    protected $fillable = [
        'user_id',
        'source_language',
        'target_language',
        'source_text',
        'translated_text',
        'corrected_text',
        'alternatives',
        'grammar_notes',
        'word_explanations',
        'mode',
        'provider',
        'model',
        'feature',
        'word_count',
        'character_count',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'alternatives' => 'array',
            'grammar_notes' => 'array',
            'word_explanations' => 'array',
            'word_count' => 'integer',
            'character_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TranslationHistory::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }
}
