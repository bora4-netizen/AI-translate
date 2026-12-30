<?php

namespace App\Services\AI;

use App\Exceptions\ApiException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\Dto\SpeechResult;
use App\Services\LanguageRepository;
use App\Services\SettingsService;

class OpenAITextToSpeechProvider implements TextToSpeechProvider
{
    public function __construct(
        protected OpenAIClient $client,
        protected SettingsService $settings,
        protected LanguageRepository $languages,
        protected CostEstimator $cost,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /** @return list<string> */
    public function voices(): array
    {
        return array_values((array) config('linguaai.tts.voices', ['alloy']));
    }

    public function synthesize(string $text, string $language, ?string $voice = null, string $format = 'mp3'): SpeechResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('openai', 'text_to_speech');
        }

        $text = trim($text);

        if ($text === '') {
            throw new ApiException('empty_text', 'There is no text to synthesize.', 422);
        }

        $maxChars = (int) config('linguaai.tts.max_chars', 4000);

        if (mb_strlen($text) > $maxChars) {
            throw new ApiException('text_too_long', "Text-to-speech supports up to {$maxChars} characters per request.", 422);
        }

        $model = (string) ($this->settings->provider('openai', 'tts_model', config('linguaai.openai.tts_model')) ?: 'gpt-4o-mini-tts');
        $format = in_array($format, ['mp3', 'opus', 'aac', 'flac', 'wav', 'pcm'], true) ? $format : 'mp3';

        $voices = $this->voices();
        if (! $voice || ! in_array($voice, $voices, true)) {
            $voice = (string) config('linguaai.tts.default_voice', 'alloy');
        }

        $payload = [
            'model' => $model,
            'input' => $text,
            'voice' => $voice,
            'response_format' => $format,
        ];

        // Newer steering-capable models accept free-form instructions; tts-1 does not.
        if (str_starts_with($model, 'gpt-4o')) {
            $languageName = $this->languages->find($language)?->name ?? $language;
            $payload['instructions'] = "Speak naturally and clearly in {$languageName} with a neutral, friendly tone and accurate pronunciation.";
        }

        $response = $this->client->speech($payload);

        $mime = match ($format) {
            'wav' => 'audio/wav',
            'opus' => 'audio/ogg',
            'aac' => 'audio/aac',
            'flac' => 'audio/flac',
            'pcm' => 'audio/pcm',
            default => 'audio/mpeg',
        };

        return new SpeechResult(
            audio: $response['body'],
            mimeType: $mime,
            format: $format,
            provider: 'openai',
            model: $model,
            characters: mb_strlen($text),
            costUsd: $this->cost->tts('openai', $model, mb_strlen($text)),
        );
    }
}
