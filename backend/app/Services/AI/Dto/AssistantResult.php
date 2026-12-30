<?php

namespace App\Services\AI\Dto;

class AssistantResult
{
    public function __construct(
        public readonly string $content,
        public readonly string $provider = 'openai',
        public readonly string $model = '',
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly float $costUsd = 0.0,
        public readonly ?string $finishReason = null,
    ) {}
}
