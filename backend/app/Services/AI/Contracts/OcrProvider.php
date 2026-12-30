<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\OcrResult;

interface OcrProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @param  array<int, string>  $languageHints  Optional canonical language codes (empty = auto)
     */
    public function extract(string $imagePath, string $mimeType, array $languageHints = []): OcrResult;
}
