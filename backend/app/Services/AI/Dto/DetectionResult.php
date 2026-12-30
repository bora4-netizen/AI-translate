<?php

namespace App\Services\AI\Dto;

class DetectionResult
{
    public function __construct(
        public readonly string $language,
        public readonly float $confidence,
        public readonly string $method = 'heuristic', // script|lexical|ai|provider
    ) {}

    public function toArray(): array
    {
        return [
            'language' => $this->language,
            'confidence' => round($this->confidence, 2),
            'method' => $this->method,
        ];
    }
}
