<?php

namespace App\Services;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\UnsupportedLanguageException;
use App\Models\User;
use App\Services\AI\Dto\SpeechResult;

class TextToSpeechService
{
    public function __construct(
        protected ProviderRegistry $registry,
        protected LanguageRepository $languages,
        protected UsageTrackingService $usage,
    ) {}

    /** @return list<string> */
    public function voices(): array
    {
        return $this->registry->textToSpeech()->voices();
    }

    public function synthesize(
        string $text,
        string $language,
        ?string $voice = null,
        ?User $user = null,
        ?string $ip = null,
        string $feature = 'text_to_speech',
        bool $billable = true,
        array $meta = [],
        int $sourceCharacters = 0,
    ): SpeechResult {
        $normalized = $this->languages->normalize($language);

        if (! $normalized) {
            throw new UnsupportedLanguageException($language, 'language');
        }

        $text = trim($text);

        if ($text === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['text' => 'The text to synthesize is required.']);
        }

        $provider = $this->registry->textToSpeech();

        if (! $provider->isConfigured()) {
            throw new ProviderNotConfiguredException('openai', 'text_to_speech');
        }

        $started = microtime(true);

        try {
            $result = $provider->synthesize($text, $normalized, $voice);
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
                'metadata' => array_filter(array_merge(['context' => 'text_to_speech'], $meta), fn ($v) => $v !== null),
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
            'units' => $result->characters,
            'cost_usd' => $result->costUsd,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'metadata' => array_filter(array_merge([
                'context' => 'text_to_speech',
                'language' => $normalized,
                'voice' => $voice,
                'source_characters' => $sourceCharacters ?: null,
            ], $meta), fn ($v) => $v !== null),
        ]);

        return $result;
    }
}
