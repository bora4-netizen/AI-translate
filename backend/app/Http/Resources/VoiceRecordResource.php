<?php

namespace App\Http\Resources;

use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoiceRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $files = app(FileStorageService::class);

        return [
            'id' => $this->id,
            'session_uuid' => $this->relationLoaded('session') ? $this->session?->session_uuid : null,
            'mode' => $this->relationLoaded('session') ? $this->session?->mode : null,
            'speaker_label' => $this->speaker_label,
            'transcript' => $this->transcript,
            'translated_text' => $this->translated_text,
            'source_language' => $this->source_language,
            'target_language' => $this->target_language,
            'duration_seconds' => $this->duration_seconds,
            'provider' => $this->provider,
            'model' => $this->model,
            'error_message' => $this->error_message,
            'input_url' => $this->input_path
                ? $files->temporarySignedUrl('files.voice-input', ['voiceRecord' => $this->id], 60)
                : null,
            'output_url' => $this->output_path
                ? $files->temporarySignedUrl('files.voice-output', ['voiceRecord' => $this->id], 60)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
