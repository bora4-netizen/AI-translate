<?php

namespace App\Services;

use App\Exceptions\ProviderNotConfiguredException;
use App\Models\User;
use App\Services\AI\Dto\TranscriptionResult;

class SpeechToTextService
{
    public function __construct(
        protected ProviderRegistry $registry,
        protected UsageTrackingService $usage,
    ) {}

    public function configured(): bool
    {
        return $this->registry->speechToText()->isConfigured();
    }

    public function transcribe(
        string $absolutePath,
        ?string $languageHint = null,
        ?string $mimeType = null,
        ?User $user = null,
        ?string $ip = null,
        string $feature = 'speech_to_text',
        bool $billable = false,
        array $meta = [],
    ): TranscriptionResult {
        $provider = $this->registry->speechToText();

        if (! $provider->isConfigured()) {
            throw new ProviderNotConfiguredException('openai', 'speech_to_text');
        }

        $started = microtime(true);

        try {
            $result = $provider->transcribe($absolutePath, $languageHint, $mimeType);
        } catch (\Throwable $e) {
            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => $feature,
                'provider' => $provider->name(),
                'status' => 'failed',
                'billable' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_code' => $e instanceof \App\Exceptions\ApiException ? $e->errorCode : 'provider_error',
                'metadata' => array_filter(array_merge(['context' => 'speech_to_text'], $meta), fn ($v) => $v !== null),
            ]);

            throw $e;
        }

        $this->usage->record([
            'user_id' => $user?->id,
            'ip_address' => $ip,
            'feature' => $feature,
            'provider' => $result->provider,
            'model' => $result->model,
            'status' => 'success',
            'billable' => $billable,
            'units' => $result->unitsSeconds,
            'cost_usd' => $result->costUsd,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'metadata' => array_filter(array_merge([
                'context' => 'speech_to_text',
                'detected_language' => $result->language,
                'duration_seconds' => $result->durationSeconds,
            ], $meta), fn ($v) => $v !== null),
        ]);

        return $result;
    }
}
