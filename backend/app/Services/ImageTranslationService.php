<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\UnsupportedLanguageException;
use App\Models\ImageTranslation;
use App\Models\User;
use App\Services\Security\FileValidationService;
use App\Services\Security\MalwareScanService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ImageTranslationService
{
    public function __construct(
        protected ImageOCRService $ocr,
        protected TranslationService $translator,
        protected LanguageDetectionService $detector,
        protected LanguageRepository $languages,
        protected TranslatedImageRenderer $renderer,
        protected FileValidationService $validator,
        protected MalwareScanService $scanner,
        protected FileStorageService $files,
        protected UsageTrackingService $usage,
        protected ProviderRegistry $registry,
        protected SettingsService $settings,
    ) {}

    public function translate(
        UploadedFile $image,
        string $targetLanguage,
        string $sourceLanguage = 'auto',
        ?User $user = null,
        ?string $ip = null,
    ): ImageTranslation {
        $started = microtime(true);

        $target = $this->languages->normalize($targetLanguage);

        if (! $target) {
            throw new UnsupportedLanguageException($targetLanguage, 'target_language');
        }

        $rawSource = trim($sourceLanguage);
        $source = ($rawSource === '' || strtolower($rawSource) === 'auto') ? 'auto' : $this->languages->normalize($rawSource);

        if (! $source) {
            throw new UnsupportedLanguageException($sourceLanguage, 'source_language');
        }

        if ($source !== 'auto' && $source === $target) {
            throw ValidationException::withMessages(['target_language' => 'The source and target languages must be different.']);
        }

        // Fail fast (before storing anything) when required AI capabilities are missing.
        if (! $this->ocr->configured()) {
            throw new ProviderNotConfiguredException('openai', 'image_ocr');
        }

        $warnings = [];
        $this->translator->pickProvider(false, $warnings);

        $info = $this->validator->validateImage($image);
        $this->scanner->scanOrFail($image->getRealPath(), 'image_upload');

        $stored = $this->files->storeUploadedFile($image, 'images/original', $info['extension']);

        $record = ImageTranslation::create([
            'user_id' => $user?->id,
            'original_name' => mb_substr($image->getClientOriginalName(), 0, 200),
            'original_path' => $stored['path'],
            'mime_type' => $info['mime'],
            'size' => (int) $stored['size'],
            'width' => $info['width'],
            'height' => $info['height'],
            'source_language' => $source === 'auto' ? null : $source,
            'target_language' => $target,
            'status' => 'processing',
            'ip_address' => $ip,
        ]);

        try {
            $ocrResult = $this->ocr->extract(
                $this->files->path($stored['path']),
                $info['mime'],
                $source === 'auto' ? [] : [$source],
                $user,
                $ip,
                ['image_translation_id' => $record->id],
            );

            if ($ocrResult->blocks === []) {
                throw new ApiException('no_text_found', 'No readable text was found in this image. Try a sharper photo or a different image.', 422);
            }

            $sourceText = implode("\n", array_column($ocrResult->blocks, 'text'));

            $resolvedSource = $source !== 'auto'
                ? $source
                : ($ocrResult->language ?: $this->detector->detect($sourceText, false)->language);

            if (! $this->languages->exists($resolvedSource)) {
                $resolvedSource = $this->detector->detect($sourceText, false)->language;
            }

            if ($resolvedSource === $target) {
                $translatedTexts = array_column($ocrResult->blocks, 'text');
                $providerName = $ocrResult->provider;
                $model = $ocrResult->model;
            } else {
                $segmentTexts = [];
                foreach ($ocrResult->blocks as $i => $block) {
                    $segmentTexts[$i] = $block['text'];
                }

                $translatedTexts = $this->translator->translateBatch(
                    $segmentTexts,
                    $resolvedSource,
                    $target,
                    'image_translation',
                    $user,
                    $ip,
                    ['image_translation_id' => $record->id],
                );

                $providerInfo = $this->translator->pickProvider(false, $warnings);
                $providerName = $providerInfo->name();
                $model = $this->lastModel($resolvedSource, $target);
            }

            $blocks = [];
            $translatedLines = [];

            foreach ($ocrResult->blocks as $i => $block) {
                $translated = (string) ($translatedTexts[$i] ?? $block['text']);
                $blocks[] = [
                    'id' => $block['id'],
                    'text' => $block['text'],
                    'translated_text' => $translated,
                    'bbox' => $block['bbox'],
                    'confidence' => $block['confidence'],
                ];
                $translatedLines[] = $translated;
            }

            $imageContents = $this->files->get($stored['path']) ?? '';

            $svg = $this->renderer->render(
                $imageContents,
                $info['mime'],
                $info['width'],
                $info['height'],
                array_map(fn ($b) => ['translated_text' => $b['translated_text'], 'bbox' => $b['bbox']], $blocks),
            );

            $translatedPath = $this->files->storeContents($svg, 'images/translated', 'svg');

            $record->update([
                'translated_image_path' => $translatedPath,
                'source_language' => $resolvedSource,
                'target_language' => $target,
                'status' => 'completed',
                'blocks' => $blocks,
                'source_text' => $sourceText,
                'translated_text' => implode("\n", $translatedLines),
                'provider' => $providerName,
                'model' => $model,
                'error_message' => null,
            ]);

            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => 'image_translation',
                'provider' => $providerName,
                'model' => $model,
                'status' => 'success',
                'billable' => true,
                'units' => count($blocks),
                'cost_usd' => 0,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'metadata' => [
                    'image_translation_id' => $record->id,
                    'source_language' => $resolvedSource,
                    'target_language' => $target,
                    'blocks' => count($blocks),
                ],
            ]);
        } catch (\Throwable $e) {
            $message = $e instanceof ApiException ? $e->getMessage() : 'Image translation failed. Please try again.';

            $record->update([
                'status' => 'failed',
                'error_message' => mb_substr($message, 0, 500),
            ]);

            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => 'image_translation',
                'status' => 'failed',
                'billable' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_code' => $e instanceof ApiException ? $e->errorCode : 'provider_error',
                'metadata' => ['image_translation_id' => $record->id],
            ]);

            throw $e;
        }

        return $record->fresh() ?? $record;
    }

    /**
     * Best-effort model label for the batch translation provider.
     */
    protected function lastModel(string $source, string $target): ?string
    {
        $warnings = [];
        $provider = $this->translator->pickProvider(false, $warnings);

        return match ($provider->name()) {
            'openai' => (string) ($this->settings->provider('openai', 'translation_model', config('linguaai.openai.translation_model')) ?: 'gpt-4o-mini'),
            'local' => (string) ($this->settings->localHealth()['models']['translation'] ?? 'nllb-200-distilled-600M'),
            default => 'google-translate-v2',
        };
    }
}
