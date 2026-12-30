<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\SpeechResult;

interface TextToSpeechProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /** @return list<string> */
    public function voices(): array;

    public function synthesize(string $text, string $language, ?string $voice = null, string $format = 'mp3'): SpeechResult;
}
