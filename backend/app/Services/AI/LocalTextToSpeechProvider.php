<?php

namespace App\Services\AI;

use App\Exceptions\ApiException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\Dto\SpeechResult;

/**
 * Keyless speech synthesis: local Piper neural voice, free Edge neural voices,
 * and an offline espeak-ng fallback managed by the local engine.
 */
class LocalTextToSpeechProvider implements TextToSpeechProvider
{
    public function __construct(protected LocalAIClient $client) {}

    public function name(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured() && (bool) ($this->client->health()['capabilities']['text_to_speech'] ?? false);
    }

    /** @return list<string> */
    public function voices(): array
    {
        return array_values(array_unique(array_merge(['auto'], (array) config('linguaai.tts.voices', ['alloy']))));
    }

    public function synthesize(string $text, string $language, ?string $voice = null, string $format = 'mp3'): SpeechResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'text_to_speech');
        }

        $text = trim($text);

        if ($text === '') {
            throw new ApiException('empty_text', 'There is no text to synthesize.', 422);
        }

        $maxChars = (int) config('linguaai.tts.max_chars', 4000);
        if (mb_strlen($text) > $maxChars) {
            throw new ApiException('text_too_long', "Text-to-speech supports up to {$maxChars} characters per request.", 422);
        }

        // Cloud voice names from config are ignored so the local engine chooses
        // the best available voice for the target language.
        $localVoice = $voice && ! in_array($voice, $this->voices(), true) ? $voice : null;
        $response = $this->client->binary('/synthesize', array_filter([
            'text' => $text,
            'language' => $language,
            'voice' => $localVoice,
            'format' => $format,
        ]), 90);

        $mime = $response['content_type'];
        $responseFormat = $response['format'];

        return new SpeechResult(
            audio: $response['body'],
            mimeType: $mime,
            format: $responseFormat,
            provider: 'local',
            model: $response['model'],
            characters: mb_strlen($text),
            costUsd: 0.0,
        );
    }
}
