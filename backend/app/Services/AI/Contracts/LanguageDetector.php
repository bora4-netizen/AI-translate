<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\DetectionResult;

interface LanguageDetector
{
    public function name(): string;

    public function isConfigured(): bool;

    public function detect(string $text): DetectionResult;
}
