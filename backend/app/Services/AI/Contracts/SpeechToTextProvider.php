<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\TranscriptionResult;

interface SpeechToTextProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @param  string  $audioPath  Absolute path to an audio file on local disk
     * @param  string|null  $languageHint  Canonical language code or null for auto detection
     */
    public function transcribe(string $audioPath, ?string $languageHint = null, ?string $mimeType = null): TranscriptionResult;
}
