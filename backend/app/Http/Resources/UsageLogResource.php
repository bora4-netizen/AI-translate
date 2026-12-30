<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsageLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_email' => $this->whenLoaded('user', fn () => $this->user?->email),
            'ip_address' => $this->ip_address,
            'feature' => $this->feature,
            'provider' => $this->provider,
            'model' => $this->model,
            'status' => $this->status,
            'billable' => $this->billable,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'units' => $this->units,
            'cost_usd' => round((float) $this->cost_usd, 6),
            'duration_ms' => $this->duration_ms,
            'error_code' => $this->error_code,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
