<?php

namespace App\Services\AI;

use App\Exceptions\ApiException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Dto\TranscriptionResult;
use App\Services\LanguageRepository;
use App\Services\SettingsService;

class OpenAISpeechToTextProvider implements SpeechToTextProvider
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

    public function transcribe(string $audioPath, ?string $languageHint = null, ?string $mimeType = null): TranscriptionResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('openai', 'speech_to_text');
        }

        $model = (string) ($this->settings->provider('openai', 'stt_model', config('linguaai.openai.stt_model')) ?: 'whisper-1');

        $fields = [
            'model' => $model,
            'response_format' => 'verbose_json',
            'temperature' => '0',
        ];

        if ($speechCode = $this->languages->speechCode($languageHint)) {
            $fields['language'] = $speechCode;
        }

        $json = $this->client->transcribe($audioPath, $fields);

        $text = trim((string) ($json['text'] ?? ''));

        if ($text === '') {
            throw new ApiException('no_speech', 'No speech could be recognized in the audio. Please try again or upload a clearer recording.', 422);
        }

        $rawLanguage = $json['language'] ?? null;
        $language = $this->languages->normalize(is_string($rawLanguage) ? $rawLanguage : null) ?? $languageHint;

        $segments = [];
        foreach ((array) ($json['segments'] ?? []) as $segment) {
            if (is_array($segment)) {
                $segments[] = [
                    'start' => (float) ($segment['start'] ?? 0),
                    'end' => (float) ($segment['end'] ?? 0),
                    'text' => trim((string) ($segment['text'] ?? '')),
                ];
            }
        }

        $duration = isset($json['duration']) && is_numeric($json['duration']) ? (float) $json['duration'] : null;

        if ($duration === null && $segments !== []) {
            $duration = (float) max(array_column($segments, 'end'));
        }

        $duration ??= 0.0;

        return new TranscriptionResult(
            text: $text,
            language: $language,
            durationSeconds: $duration,
            segments: $segments,
            provider: 'openai',
            model: $model,
            unitsSeconds: (int) ceil($duration),
            costUsd: $this->cost->speechToText('openai', $model, $duration),
            raw: [],
        );
    }
}
