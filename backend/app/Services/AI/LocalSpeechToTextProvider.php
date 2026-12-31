<?php

namespace App\Services\AI;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Dto\TranscriptionResult;
use App\Services\LanguageRepository;

/**
 * Keyless offline speech recognition powered by faster-whisper.
 */
class LocalSpeechToTextProvider implements SpeechToTextProvider
{
    public function __construct(
        protected LocalAIClient $client,
        protected LanguageRepository $languages,
    ) {}

    public function name(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured() && (bool) ($this->client->health()['capabilities']['speech_to_text'] ?? false);
    }

    public function transcribe(string $audioPath, ?string $languageHint = null, ?string $mimeType = null): TranscriptionResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'speech_to_text');
        }

        $data = $this->client->multipart('/transcribe', $audioPath, 'file', array_filter([
            'language' => $languageHint ? $this->languages->speechCode($languageHint) : null,
        ]), 180);

        $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';

        if ($text === '') {
            throw new ProviderRequestException('local', 'No speech could be recognized in the audio.', 422, 'no_speech');
        }

        $duration = isset($data['duration_seconds']) && is_numeric($data['duration_seconds']) ? (float) $data['duration_seconds'] : null;

        return new TranscriptionResult(
            text: $text,
            language: is_string($data['language'] ?? null) ? $this->languages->normalize($data['language']) : null,
            durationSeconds: $duration,
            segments: is_array($data['segments'] ?? null) ? $data['segments'] : [],
            provider: 'local',
            model: is_string($data['model'] ?? null) ? $data['model'] : 'faster-whisper-base',
            unitsSeconds: (int) round($duration ?? 0),
            costUsd: 0.0,
            raw: $data,
        );
    }
}
