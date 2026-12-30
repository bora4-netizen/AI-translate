<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\Dto\SpeechResult;

class FakeTextToSpeechProvider implements TextToSpeechProvider
{
    public array $calls = [];

    public ?\Throwable $throw = null;

    public function __construct(
        public bool $configured = true,
        public string $audioBytes = 'ID3-FAKE-MP3-AUDIO-BYTES',
        public ?\Closure $responder = null,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function voices(): array
    {
        return ['alloy', 'ash', 'coral', 'echo', 'fable', 'onyx', 'nova', 'sage', 'shimmer'];
    }

    public function synthesize(string $text, string $language, ?string $voice = null, string $format = 'mp3'): SpeechResult
    {
        $this->calls[] = ['text' => $text, 'language' => $language, 'voice' => $voice, 'format' => $format];

        if ($this->throw) {
            throw $this->throw;
        }

        if ($this->responder) {
            return ($this->responder)($text, $language, $voice, $format, $this);
        }

        return new SpeechResult(
            audio: $this->audioBytes,
            mimeType: 'audio/mpeg',
            format: $format,
            provider: 'openai',
            model: 'gpt-4o-mini-tts',
            characters: mb_strlen($text),
            costUsd: 0.0001,
        );
    }
}
