<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\OcrProvider;
use App\Services\AI\Dto\OcrResult;

class FakeOcrProvider implements OcrProvider
{
    public array $calls = [];

    public ?\Throwable $throw = null;

    /**
     * @param  array<int, array{id: int, text: string, bbox: array{x: float, y: float, width: float, height: float}, confidence: ?float}>  $blocks
     */
    public function __construct(
        public bool $configured = true,
        public ?array $blocks = null,
        public ?string $language = 'km',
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

    public function extract(string $imagePath, string $mimeType, array $languageHints = []): OcrResult
    {
        $this->calls[] = ['path' => $imagePath, 'mime' => $mimeType, 'hints' => $languageHints, 'exists' => is_file($imagePath)];

        if ($this->throw) {
            throw $this->throw;
        }

        if ($this->responder) {
            return ($this->responder)($imagePath, $mimeType, $languageHints, $this);
        }

        $blocks = $this->blocks ?? [
            ['id' => 1, 'text' => 'សួស្តី', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'width' => 0.3, 'height' => 0.1], 'confidence' => 0.98],
            ['id' => 2, 'text' => 'ពិភពលោក', 'bbox' => ['x' => 0.1, 'y' => 0.3, 'width' => 0.3, 'height' => 0.1], 'confidence' => 0.95],
        ];

        return new OcrResult(
            text: implode("\n", array_column($blocks, 'text')),
            blocks: $blocks,
            language: $this->language,
            provider: 'openai',
            model: 'fake-vision',
            inputTokens: 500,
            outputTokens: 60,
            costUsd: 0.0007,
        );
    }
}
