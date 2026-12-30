<?php

namespace App\Http\Resources;

use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentTranslationResource extends JsonResource
{
    public function __construct($resource, protected bool $detail = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $files = app(FileStorageService::class);
        $document = $this->whenLoaded('document');

        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'original_name' => $this->relationLoaded('document') ? $this->document?->original_name : null,
            'extension' => $this->relationLoaded('document') ? $this->document?->extension : null,
            'size' => $this->relationLoaded('document') ? $this->document?->size : null,
            'source_language' => $this->source_language,
            'target_language' => $this->target_language,
            'status' => $this->status,
            'progress' => $this->progress,
            'error_message' => $this->error_message,
            'provider' => $this->provider,
            'model' => $this->model,
            'word_count' => $this->word_count,
            'page_count' => $this->page_count,
            'used_ocr' => $this->used_ocr,
            'output_format' => $this->output_format,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'download_url' => $this->status === 'completed' && $this->output_path
                ? $files->temporarySignedUrl('files.document-download', ['documentTranslation' => $this->id], 60)
                : null,
            'source_text' => $this->when($this->detail, fn () => $this->source_text),
            'translated_text' => $this->when($this->detail, fn () => $this->translated_text),
        ];
    }
}
