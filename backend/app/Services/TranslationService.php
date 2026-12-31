<?php

namespace App\Services;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\UnsupportedLanguageException;
use App\Models\Translation;
use App\Models\TranslationHistory;
use App\Models\User;
use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\Dto\TranslatedText;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TranslationService
{
    public const MODES = [
        'standard',
        'natural_conversation',
        'slang_internet',
        'professional',
        'academic',
        'social_media',
    ];

    public function __construct(
        protected ProviderRegistry $registry,
        protected SettingsService $settings,
        protected LanguageRepository $languages,
        protected LanguageDetectionService $detector,
        protected UsageTrackingService $usage,
    ) {}

    /**
     * Top-level text translation: auto-detects, translates with the best
     * available provider, stores the translation and writes usage logs.
     */
    public function translateText(
        string $text,
        string $source,
        string $target,
        array $options = [],
        ?User $user = null,
        ?string $ip = null,
        string $feature = 'text_translation',
        bool $persist = true,
        bool $billable = true,
        array $meta = [],
    ): TranslatedText {
        $started = microtime(true);

        [$source, $target] = $this->validateLanguages($source, $target);
        $text = $this->normalizeText($text);

        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'The text to translate is required.']);
        }

        $maxChars = (int) config('linguaai.limits.text_max_chars', 10000);
        if (mb_strlen($text) > $maxChars) {
            throw ValidationException::withMessages(['text' => "The text may not be longer than {$maxChars} characters."]);
        }

        $mode = in_array($options['mode'] ?? 'standard', self::MODES, true) ? $options['mode'] : 'standard';
        $alternatives = (bool) ($options['alternatives'] ?? false);
        $grammar = (bool) ($options['grammar_correction'] ?? false);
        $explainWords = (bool) ($options['explain_words'] ?? false);
        $context = isset($options['context']) && is_string($options['context']) ? mb_substr(trim($options['context']), 0, 300) : null;

        $warnings = [];

        // Explicit source == target: nothing to translate.
        if ($source !== 'auto' && $source === $target) {
            throw ValidationException::withMessages(['target_language' => 'The source and target languages must be different.']);
        }

        $advanced = $alternatives || $grammar || $explainWords || $mode !== 'standard';
        $provider = $this->pickProvider($advanced, $warnings);

        $request = new TranslationRequest(
            text: $text,
            sourceLanguage: $source,
            targetLanguage: $target,
            mode: $mode,
            alternatives: $alternatives,
            grammarCorrection: $grammar,
            explainWords: $explainWords,
            context: $context,
            sourceLanguageName: $source === 'auto' ? null : $this->languages->nameForPrompt($source),
            targetLanguageName: $this->languages->nameForPrompt($target),
        );

        $result = $provider->translate($request);

        // Resolve the detected source language.
        $detected = $result->detectedSourceLanguage;
        if ($source !== 'auto') {
            $detected = $source;
        } elseif (! $detected) {
            $detected = $this->detector->detect($text, false)->language;
        }
        $detected = $this->languages->normalize($detected) ?? $detected;
        if (in_array($detected, ['zh-CN', 'zh-TW'], true)) {
            $detected = $this->detector->detect($text, false)->language;
        }

        $durationMs = (int) round((microtime(true) - $started) * 1000);

        $translation = null;
        if ($persist) {
            $translation = Translation::create([
                'user_id' => $user?->id,
                'source_language' => $detected,
                'target_language' => $target,
                'source_text' => $text,
                'translated_text' => $result->text,
                'corrected_text' => $result->correctedText,
                'alternatives' => $result->alternatives ?: null,
                'grammar_notes' => $result->grammarNotes ?: null,
                'word_explanations' => $result->wordExplanations ?: null,
                'mode' => $mode,
                'provider' => $result->provider,
                'model' => $result->model,
                'feature' => $feature,
                'word_count' => $this->wordCount($text),
                'character_count' => mb_strlen($text),
                'ip_address' => $ip,
            ]);

            if ($user && $feature === 'text_translation') {
                $settings = $user->resolvedSettings();
                if ($settings->save_history) {
                    TranslationHistory::create([
                        'user_id' => $user->id,
                        'translation_id' => $translation->id,
                        'action' => 'translate',
                        'created_at' => now(),
                    ]);
                }
            }
        }

        $this->usage->record([
            'user_id' => $user?->id,
            'ip_address' => $ip,
            'feature' => $feature,
            'provider' => $result->provider,
            'model' => $result->model,
            'status' => 'success',
            'billable' => $billable,
            'input_tokens' => $result->inputTokens ?: null,
            'output_tokens' => $result->outputTokens ?: null,
            'units' => $result->units,
            'cost_usd' => $result->costUsd,
            'duration_ms' => $durationMs,
            'metadata' => array_filter(array_merge([
                'source_language' => $detected,
                'target_language' => $target,
                'mode' => $mode,
                'translation_id' => $translation?->id,
            ], $meta), fn ($v) => $v !== null),
        ]);

        if (! $translation) {
            // Build an unsaved model so callers get a consistent shape.
            $translation = new Translation([
                'user_id' => $user?->id,
                'source_language' => $detected,
                'target_language' => $target,
                'source_text' => $text,
                'translated_text' => $result->text,
                'corrected_text' => $result->correctedText,
                'alternatives' => $result->alternatives ?: null,
                'grammar_notes' => $result->grammarNotes ?: null,
                'word_explanations' => $result->wordExplanations ?: null,
                'mode' => $mode,
                'provider' => $result->provider,
                'model' => $result->model,
                'feature' => $feature,
                'word_count' => $this->wordCount($text),
                'character_count' => mb_strlen($text),
                'ip_address' => $ip,
            ]);
        }

        return new TranslatedText($translation, $warnings);
    }

    /**
     * Translate many segments (OCR blocks, document paragraphs, voice turns)
     * efficiently in provider batches. Empty segments are preserved as-is.
     * Logs a single non-billable usage row for the whole batch.
     *
     * @param  array<int, string>  $segments
     * @return array<int, string> keyed identically to $segments
     */
    public function translateBatch(
        array $segments,
        string $source,
        string $target,
        string $logContext = 'batch',
        ?User $user = null,
        ?string $ip = null,
        array $meta = [],
        array $options = [],
    ): array {
        if ($segments === []) {
            return [];
        }

        [$source, $target] = $this->validateLanguages($source, $target);
        $target = $target; // canonical

        $keys = array_keys($segments);
        $texts = array_values($segments);

        if ($source === 'auto') {
            $sample = $this->normalizeText(implode("\n", array_map(fn ($t) => (string) $t, $texts)));
            $source = $sample === '' ? 'en' : $this->detector->detect($sample, true)->language;
            if (! $this->languages->exists($source)) {
                $source = 'en';
            }
        }

        if ($source === $target) {
            return $segments;
        }

        // Only send non-empty segments to the provider.
        $nonEmptyPositions = [];
        foreach ($texts as $i => $text) {
            if (is_string($text) && trim($text) !== '') {
                $nonEmptyPositions[] = $i;
            }
        }

        if ($nonEmptyPositions === []) {
            return $segments;
        }

        $warnings = [];
        $advanced = ($options['alternatives'] ?? false) || ($options['grammar_correction'] ?? false) || ($options['explain_words'] ?? false) || (($options['mode'] ?? 'standard') !== 'standard');
        $provider = $this->pickProvider($advanced, $warnings);

        $request = new TranslationRequest(
            text: '',
            sourceLanguage: $source,
            targetLanguage: $target,
            mode: $options['mode'] ?? 'standard',
            sourceLanguageName: $this->languages->nameForPrompt($source),
            targetLanguageName: $this->languages->nameForPrompt($target),
        );

        $chunks = $this->chunkSegments($nonEmptyPositions, $texts);
        $translated = [];
        $totals = ['input_tokens' => 0, 'output_tokens' => 0, 'units' => 0, 'cost_usd' => 0.0];
        $started = microtime(true);

        foreach ($chunks as $positions) {
            $chunkTexts = array_map(fn ($pos) => $texts[$pos], $positions);
            $batchResult = $provider->translateBatch($chunkTexts, $request);
            $chunkTranslations = $batchResult['translations'] ?? [];

            if (count($chunkTranslations) !== count($positions)) {
                Log::warning('Batch translation count mismatch; falling back to single translation', ['context' => $logContext]);
                $chunkTranslations = $provider->translateBatch(array_slice($chunkTexts, 0, 1), $request)['translations'] ?? [];
                // Fallback: translate remaining segments individually.
                foreach ($chunkTexts as $i => $chunkText) {
                    if ($i === 0 && isset($chunkTranslations[0])) {
                        continue;
                    }
                    $single = $provider->translateBatch([$chunkText], $request);
                    $chunkTranslations[$i] = $single['translations'][0] ?? $chunkText;
                    $totals['input_tokens'] += (int) ($single['input_tokens'] ?? 0);
                    $totals['output_tokens'] += (int) ($single['output_tokens'] ?? 0);
                    $totals['units'] += (int) ($single['units'] ?? 0);
                    $totals['cost_usd'] += (float) ($single['cost_usd'] ?? 0);
                }
            }

            foreach ($positions as $i => $pos) {
                $translated[$pos] = (string) ($chunkTranslations[$i] ?? $texts[$pos]);
            }

            $totals['input_tokens'] += (int) ($batchResult['input_tokens'] ?? 0);
            $totals['output_tokens'] += (int) ($batchResult['output_tokens'] ?? 0);
            $totals['units'] += (int) ($batchResult['units'] ?? 0);
            $totals['cost_usd'] += (float) ($batchResult['cost_usd'] ?? 0);
        }

        $out = [];
        foreach ($keys as $i => $originalKey) {
            $out[$originalKey] = $translated[$i] ?? $segments[$originalKey];
        }

        $this->usage->record([
            'user_id' => $user?->id,
            'ip_address' => $ip,
            'feature' => 'text_translation',
            'provider' => $provider->name(),
            'model' => $batchResult['model'] ?? null,
            'status' => 'success',
            'billable' => false,
            'input_tokens' => $totals['input_tokens'] ?: null,
            'output_tokens' => $totals['output_tokens'] ?: null,
            'units' => $totals['units'],
            'cost_usd' => round($totals['cost_usd'], 6),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'metadata' => array_filter(array_merge([
                'context' => $logContext,
                'source_language' => $source,
                'target_language' => $target,
                'segments' => count($nonEmptyPositions),
                'chunks' => count($chunks),
            ], $meta), fn ($v) => $v !== null),
        ]);

        return $out;
    }

    /**
     * Pick a configured translation provider. Advanced output requires an
     * advanced-capable provider when one is available.
     */
    public function pickProvider(bool $advanced, array &$warnings = []): TranslationProvider
    {
        $order = $this->settings->translationProviderOrder();
        $fallback = null;

        foreach ($order as $name) {
            $provider = $this->registry->translationProvider($name);

            if (! $provider || ! $provider->isConfigured()) {
                continue;
            }

            if (! $advanced || $provider->supportsAdvanced()) {
                return $provider;
            }

            $fallback ??= $provider;
        }

        if ($fallback) {
            $warnings[] = 'Advanced options (formality modes, alternatives, grammar notes, word explanations) require an advanced translation provider (e.g. LinguaAI Local Engine with its assistant model, or OpenAI). Only the standard translation was returned.';
            $warnings[] = 'advanced_options_unavailable';

            return $fallback;
        }

        throw new ProviderNotConfiguredException(null, 'translation');
    }

    /**
     * @return array{0: string, 1: string} [source, target]
     */
    public function validateLanguages(string $source, string $target): array
    {
        $normalizedTarget = $this->languages->normalize($target, false);

        if (! $normalizedTarget) {
            throw new UnsupportedLanguageException($target, 'target_language');
        }

        $normalizedSource = $this->languages->normalize($source, true);

        if (! $normalizedSource) {
            throw new UnsupportedLanguageException($source, 'source_language');
        }

        return [$normalizedSource, $normalizedTarget];
    }

    public function normalizeText(string $text): string
    {
        // Normalize line endings and strip control chars except tab/newline/CR.
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        // Remove invalid UTF-8 sequences if any.
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');

        return trim($text);
    }

    public function wordCount(string $text): int
    {
        $count = preg_match_all('/[\p{L}\p{N}]+/u', $text);

        return max($count ?: 0, 1);
    }

    /**
     * Chunk positions respecting both segment count and character budget.
     *
     * @param  array<int, int>  $positions
     * @param  array<int, string>  $texts
     * @return array<int, array<int, int>>
     */
    protected function chunkSegments(array $positions, array $texts): array
    {
        $maxSegments = max(1, (int) config('linguaai.documents.chunk_size', 30));
        $maxChars = 6000;
        $chunks = [];
        $current = [];
        $currentChars = 0;

        foreach ($positions as $pos) {
            $len = mb_strlen($texts[$pos]);

            if ($current !== [] && (count($current) >= $maxSegments || $currentChars + $len > $maxChars)) {
                $chunks[] = $current;
                $current = [];
                $currentChars = 0;
            }

            $current[] = $pos;
            $currentChars += $len;

            if ($len > $maxChars) {
                // Very long single segment is sent alone; provider handles it.
                $chunks[] = $current;
                $current = [];
                $currentChars = 0;
            }
        }

        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
