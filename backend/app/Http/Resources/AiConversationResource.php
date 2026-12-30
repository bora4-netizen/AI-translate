<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'context_translation_id' => $this->context_translation_id,
            'model' => $this->model,
            'messages_count' => $this->messages_count,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'messages' => AiMessageResource::collection($this->whenLoaded('messages')),
            'context_translation' => new TranslationResource($this->whenLoaded('contextTranslation')),
        ];
    }
}
