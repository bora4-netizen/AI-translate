<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedbackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_email' => $this->whenLoaded('user', fn () => $this->user?->email),
            'email' => $this->email,
            'category' => $this->category,
            'subject' => $this->subject,
            'message' => $this->message,
            'rating' => $this->rating,
            'status' => $this->status,
            'admin_note' => $this->admin_note,
            'page_url' => $this->page_url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
