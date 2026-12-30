<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoiceRecord extends Model
{
    protected $fillable = [
        'voice_session_id',
        'user_id',
        'direction',
        'speaker_label',
        'input_path',
        'input_mime',
        'output_path',
        'output_mime',
        'duration_seconds',
        'transcript',
        'translated_text',
        'source_language',
        'target_language',
        'provider',
        'model',
        'error_message',
    ];

    protected function casts(): array
    {
        return ['duration_seconds' => 'float'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(VoiceSession::class, 'voice_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
