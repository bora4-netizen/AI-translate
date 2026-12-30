<?php

namespace App\Services\AI\Dto;

class OcrResult
{
    /**
     * @param  array<int, array{id: int, text: string, bbox: array{x: float, y: float, width: float, height: float}, confidence: ?float}>  $blocks
     */
    public function __construct(
        public readonly string $text,
        public readonly array $blocks = [],
        public readonly ?string $language = null,
        public readonly string $provider = 'openai',
        public readonly string $model = '',
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly float $costUsd = 0.0,
    ) {}
}
