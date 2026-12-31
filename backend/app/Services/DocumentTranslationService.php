<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\UnsupportedLanguageException;
use App\Jobs\ProcessDocumentTranslation;
use App\Models\Document;
use App\Models\DocumentTranslation;
use App\Models\User;
use App\Services\Document\DocumentAdapterFactory;
use App\Services\Document\PdfDocumentAdapter;
use App\Services\Security\FileValidationService;
use App\Services\Security\MalwareScanService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentTranslationService
{
    protected const STORED_TEXT_LIMIT = 500000;

    public function __construct(
        protected DocumentAdapterFactory $adapters,
        protected FileValidationService $validator,
        protected MalwareScanService $scanner,
        protected FileStorageService $files,
        protected TranslationService $translator,
        protected LanguageDetectionService $detector,
        protected LanguageRepository $languages,
        protected UsageTrackingService $usage,
        protected SettingsService $settings,
    ) {}

    public function create(
        User $user,
        UploadedFile $file,
        string $targetLanguage,
        string $sourceLanguage = 'auto',
        ?string $ip = null,
    ): DocumentTranslation {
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

        // Fail fast when no translation provider is configured.
        $warnings = [];
        $this->translator->pickProvider(false, $warnings);

        $info = $this->validator->validateDocument($file);
        $this->scanner->scanOrFail($file->getRealPath(), 'document_upload');

        $stored = $this->files->storeUploadedFile($file, 'documents/original', $info['extension']);

        $document = Document::create([
            'user_id' => $user->id,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 240),
            'stored_path' => $stored['path'],
            'mime_type' => $info['mime'],
            'extension' => $info['extension'],
            'size' => $info['size'],
            'checksum' => $stored['checksum'],
            'malware_scanned_at' => now(),
        ]);

        $translation = DocumentTranslation::create([
            'document_id' => $document->id,
            'user_id' => $user->id,
            'source_language' => $source === 'auto' ? null : $source,
            'target_language' => $target,
            'status' => DocumentTranslation::STATUS_QUEUED,
            'progress' => 0,
        ]);

        ProcessDocumentTranslation::dispatch($translation->id);

        return $translation->fresh(['document']) ?? $translation;
    }

    /**
     * Execute a queued document translation. Failures are captured on the
     * record (status=failed, error_message) so the UI can display them.
     */
    public function process(int $translationId): void
    {
        $translation = DocumentTranslation::with('document')->find($translationId);

        if (! $translation || ! $translation->document || $translation->isTerminal()) {
            return;
        }

        $started = microtime(true);
        $tmpOutput = null;

        $translation->update([
            'status' => DocumentTranslation::STATUS_PROCESSING,
            'progress' => 3,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $document = $translation->document;

            if (! $this->files->exists($document->stored_path)) {
                throw new ApiException('file_missing', 'The original document is no longer available. Please upload it again.', 422);
            }

            $adapter = $this->adapters->forExtension($document->extension);

            if ($adapter instanceof PdfDocumentAdapter) {
                $adapter->setTargetLanguage($translation->target_language, $this->languages->direction($translation->target_language));
            }

            $content = $adapter->extract($this->files->path($document->stored_path));
            $segments = array_values($content->segments);

            if ($segments === []) {
                throw new ApiException('no_text_found', 'No readable text was found in this document.', 422);
            }

            $maxSegments = (int) config('linguaai.documents.max_segments', 5000);

            if (count($segments) > $maxSegments) {
                throw new ApiException('document_too_large', "This document contains more than {$maxSegments} text segments. Please split it into smaller files.", 422);
            }

            $target = $translation->target_language;
            $source = $translation->source_language ?: 'auto';
            $fullText = $content->fullText !== '' ? $content->fullText : implode("\n", $segments);

            if ($source === 'auto') {
                $source = $this->detector->detect($fullText, true)->language;
            }

            $translation->update([
                'source_language' => $source,
                'progress' => 10,
                'used_ocr' => $content->usedOcr,
                'page_count' => $content->pageCount,
                'word_count' => $this->translator->wordCount($fullText),
                'source_text' => mb_substr($fullText, 0, self::STORED_TEXT_LIMIT),
            ]);

            $user = User::find($translation->user_id);

            if ($source === $target) {
                $translatedSegments = $segments;
            } else {
                $chunkSize = max(5, min(25, (int) config('linguaai.documents.chunk_size', 30)));
                $total = count($segments);
                $done = 0;
                $translatedSegments = [];

                foreach (array_chunk($segments, $chunkSize, true) as $chunk) {
                    $result = $this->translator->translateBatch(
                        $chunk,
                        $source,
                        $target,
                        'document_translation',
                        $user,
                        null,
                        ['document_translation_id' => $translation->id, 'document_id' => $document->id],
                    );

                    foreach ($result as $index => $text) {
                        $translatedSegments[$index] = $text;
                    }

                    $done += count($chunk);
                    $translation->update([
                        'progress' => 10 + (int) floor(($done / $total) * 75),
                    ]);
                }

                ksort($translatedSegments);
                $translatedSegments = array_values($translatedSegments);
            }

            $tmpDir = storage_path('app/tmp');

            if (! is_dir($tmpDir)) {
                @mkdir($tmpDir, 0775, true);
            }

            $tmpOutput = $tmpDir.'/'.Str::uuid()->toString().'.'.$adapter->outputExtension();
            $adapter->write($translatedSegments, $tmpOutput);

            if (! is_file($tmpOutput) || filesize($tmpOutput) === 0) {
                throw new \RuntimeException('Document writer produced an empty file.');
            }

            $stored = $this->files->storeLocalFile($tmpOutput, 'documents/translated', $adapter->outputExtension());
            $warnings = [];
            $provider = $this->translator->pickProvider(false, $warnings);
            $providerName = $provider->name();
            $model = match ($providerName) {
                'openai' => (string) ($this->settings->provider('openai', 'translation_model', config('linguaai.openai.translation_model')) ?: 'gpt-4o-mini'),
                'local' => (string) ($this->settings->localHealth()['models']['translation'] ?? 'nllb-200-distilled-600M'),
                default => 'google-translate-v2',
            };

            $translation->update([
                'status' => DocumentTranslation::STATUS_COMPLETED,
                'progress' => 100,
                'output_path' => $stored['path'],
                'output_format' => $adapter->outputExtension(),
                'translated_text' => mb_substr(implode("\n", $translatedSegments), 0, self::STORED_TEXT_LIMIT),
                'provider' => $providerName,
                'model' => $model,
                'completed_at' => now(),
                'error_message' => null,
            ]);

            $this->usage->record([
                'user_id' => $translation->user_id,
                'feature' => 'document_translation',
                'provider' => $providerName,
                'model' => $model,
                'status' => 'success',
                'billable' => true,
                'units' => 1,
                'cost_usd' => 0,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'metadata' => [
                    'document_id' => $document->id,
                    'document_translation_id' => $translation->id,
                    'segments' => count($segments),
                    'pages' => $content->pageCount,
                    'used_ocr' => $content->usedOcr,
                    'source_language' => $source,
                    'target_language' => $target,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Document translation failed', [
                'document_translation_id' => $translationId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $message = $e instanceof ApiException
                ? $e->getMessage()
                : 'The document could not be translated. It may be corrupted, password-protected, or contain an unsupported structure.';

            $translation->update([
                'status' => DocumentTranslation::STATUS_FAILED,
                'error_message' => mb_substr($message, 0, 500),
                'completed_at' => now(),
            ]);

            $this->usage->record([
                'user_id' => $translation->user_id,
                'feature' => 'document_translation',
                'status' => 'failed',
                'billable' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_code' => $e instanceof ApiException ? $e->errorCode : 'processing_failed',
                'metadata' => ['document_translation_id' => $translation->id],
            ]);
        } finally {
            if ($tmpOutput && is_file($tmpOutput)) {
                @unlink($tmpOutput);
            }
        }
    }

    public function deleteDocument(Document $document): void
    {
        $paths = [$document->stored_path];

        foreach ($document->translations as $translation) {
            if ($translation->output_path) {
                $paths[] = $translation->output_path;
            }
        }

        $this->files->deleteMany($paths);
        $document->delete();
    }
}
