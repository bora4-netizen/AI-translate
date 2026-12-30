<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\LanguageDetector;
use App\Services\AI\Dto\DetectionResult;

class FakeLanguageDetector implements LanguageDetector
{
    public int $calls = 0;

    public function __construct(
        public bool $configured = true,
        public string $language = 'km',
        public float $confidence = 0.95,
    ) {}

    public function name(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function detect(string $text): DetectionResult
    {
        $this->calls++;

        return new DetectionResult($this->language, $this->confidence, 'ai');
    }
}
