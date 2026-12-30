<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_admin' => $this->isAdmin(),
            'is_active' => $this->is_active,
            'daily_quota' => $this->daily_quota,
            'avatar_url' => $this->avatar_url,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'settings' => $this->whenLoaded('settings', fn () => [
                'preferred_source_language' => $this->settings?->preferred_source_language ?? 'auto',
                'preferred_target_language' => $this->settings?->preferred_target_language ?? 'en',
                'theme' => $this->settings?->theme ?? 'system',
                'formality_mode' => $this->settings?->formality_mode ?? 'standard',
                'auto_speak' => (bool) ($this->settings?->auto_speak ?? false),
                'save_history' => (bool) ($this->settings?->save_history ?? true),
                'default_voice' => $this->settings?->default_voice ?? 'alloy',
            ]),
        ];
    }
}
