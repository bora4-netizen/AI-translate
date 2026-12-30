<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;

interface TranslationProvider
{
    /** Provider key, e.g. "openai" or "google". */
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Whether this provider can satisfy advanced options (alternatives,
     * grammar notes, word explanations, formality modes).
     */
    public function supportsAdvanced(): bool;

    public function translate(TranslationRequest $request): TranslationResult;

    /**
     * Translate an ordered list of segments in one call where possible.
     *
     * @param  array<int, string>  $segments
     * @return array{translations: array<int, string>, provider: string, model: string, input_tokens: int, output_tokens: int, units: int, cost_usd: float}
     */
    public function translateBatch(array $segments, TranslationRequest $baseRequest): array;
}
