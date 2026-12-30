<?php

namespace App\Services;

use App\Exceptions\ProviderNotConfiguredException;
use App\Models\User;
use App\Services\AI\Dto\OcrResult;

class ImageOCRService
{
    public function __construct(
        protected ProviderRegistry $registry,
        protected UsageTrackingService $usage,
    ) {}

    public function configured(): bool
    {
        return $this->registry->ocr()->isConfigured();
    }

    /**
     * Extract positioned text blocks from an image using the OCR adapter.
     *
     * @param  array<int, string>  $languageHints
     */
    public function extract(
        string $absolutePath,
        string $mimeType,
        array $languageHints = [],
        ?User $user = null,
        ?string $ip = null,
        array $meta = [],
    ): OcrResult {
        $provider = $this->registry->ocr();

        if (! $provider->isConfigured()) {
            throw new ProviderNotConfiguredException('openai', 'ocr');
        }

        $started = microtime(true);

        try {
            $result = $provider->extract($absolutePath, $mimeType, $languageHints);
        } catch (\Throwable $e) {
            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => 'image_ocr',
                'provider' => $provider->name(),
                'status' => 'failed',
                'billable' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_code' => $e instanceof \App\Exceptions\ApiException ? $e->errorCode : 'provider_error',
                'metadata' => array_filter(array_merge(['context' => 'image_ocr'], $meta), fn ($v) => $v !== null),
            ]);

            throw $e;
        }

        $this->usage->record([
            'user_id' => $user?->id,
            'ip_address' => $ip,
            'feature' => 'image_ocr',
            'provider' => $result->provider,
            'model' => $result->model,
            'status' => 'success',
            'billable' => false,
            'input_tokens' => $result->inputTokens ?: null,
            'output_tokens' => $result->outputTokens ?: null,
            'units' => count($result->blocks),
            'cost_usd' => $result->costUsd,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'metadata' => array_filter(array_merge([
                'context' => 'image_ocr',
                'blocks' => count($result->blocks),
                'detected_language' => $result->language,
            ], $meta), fn ($v) => $v !== null),
        ]);

        return $result;
    }
}
