<?php

namespace App\Services\AI\Dto;

class SpeechResult
{
    public function __construct(
        public readonly string $audio,
        public readonly string $mimeType = 'audio/mpeg',
        public readonly string $format = 'mp3',
        public readonly string $provider = 'openai',
        public readonly string $model = '',
        public readonly int $characters = 0,
        public readonly float $costUsd = 0.0,
    ) {}
}
