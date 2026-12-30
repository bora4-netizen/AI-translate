<?php

namespace App\Services\AI\Dto;

class TranscriptionResult
{
    public function __construct(
        public readonly string $text,
        public readonly ?string $language = null,
        public readonly ?float $durationSeconds = null,
        public readonly array $segments = [],
        public readonly string $provider = 'openai',
        public readonly string $model = '',
        public readonly int $unitsSeconds = 0,
        public readonly float $costUsd = 0.0,
        public readonly array $raw = [],
    ) {}
}
