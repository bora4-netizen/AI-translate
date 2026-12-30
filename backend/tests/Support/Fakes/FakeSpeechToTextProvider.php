<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Dto\TranscriptionResult;

class FakeSpeechToTextProvider implements SpeechToTextProvider
{
    public array $calls = [];

    public ?\Throwable $throw = null;

    public function __construct(
        public bool $configured = true,
        public string $text = 'សួស្តី តើអ្នកសុខសប្បាយទេ?',
        public ?string $language = 'km',
        public float $duration = 2.5,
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

    public function transcribe(string $audioPath, ?string $languageHint = null, ?string $mimeType = null): TranscriptionResult
    {
        $this->calls[] = ['path' => $audioPath, 'hint' => $languageHint, 'mime' => $mimeType, 'exists' => is_file($audioPath)];

        if ($this->throw) {
            throw $this->throw;
        }

        if ($this->responder) {
            return ($this->responder)($audioPath, $languageHint, $mimeType, $this);
        }

        return new TranscriptionResult(
            text: $this->text,
            language: $this->language,
            durationSeconds: $this->duration,
            segments: [],
            provider: 'openai',
            model: 'whisper-1',
            unitsSeconds: (int) ceil($this->duration),
            costUsd: 0.0003,
        );
    }
}
