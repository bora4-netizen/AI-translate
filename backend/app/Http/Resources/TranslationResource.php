<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TranslationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'source_language' => $this->source_language,
            'target_language' => $this->target_language,
            'source_text' => $this->source_text,
            'translated_text' => $this->translated_text,
            'corrected_text' => $this->corrected_text,
            'alternatives' => $this->alternatives ?? [],
            'grammar_notes' => $this->grammar_notes ?? [],
            'word_explanations' => $this->word_explanations ?? [],
            'mode' => $this->mode,
            'provider' => $this->provider,
            'model' => $this->model,
            'feature' => $this->feature,
            'word_count' => $this->word_count,
            'character_count' => $this->character_count,
            'is_favorite' => $this->whenLoaded('favorites', fn () => $this->favorites->isNotEmpty(), false),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
