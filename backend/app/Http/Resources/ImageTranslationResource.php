<?php

namespace App\Http\Resources;

use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImageTranslationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $files = app(FileStorageService::class);

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'source_language' => $this->source_language,
            'target_language' => $this->target_language,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'blocks' => $this->blocks ?? [],
            'source_text' => $this->source_text,
            'translated_text' => $this->translated_text,
            'provider' => $this->provider,
            'model' => $this->model,
            'original_url' => $this->original_path
                ? $files->temporarySignedUrl('files.image-original', ['imageTranslation' => $this->id], 60)
                : null,
            'translated_image_url' => $this->translated_image_path
                ? $files->temporarySignedUrl('files.image-translated', ['imageTranslation' => $this->id], 60)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
