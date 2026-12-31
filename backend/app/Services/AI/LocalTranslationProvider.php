<?php

namespace App\Services\AI;

use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;
use App\Services\LanguageRepository;

/**
 * Keyless neural translation powered by the local NLLB-200 engine, with
 * optional local Qwen assistant enrichment for advanced output.
 */
class LocalTranslationProvider implements TranslationProvider
{
    public function __construct(
        protected LocalAIClient $client,
        protected LanguageRepository $languages,
    ) {}

    public function name(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        // Keyless local AI — no API key required. Considered configured when enabled.
        // If the engine is not running, requests will return a clear connection error.
        return $this->client->isConfigured();
    }

    public function supportsAdvanced(): bool
    {
        return (bool) ($this->client->health()['capabilities']['advanced_translation'] ?? false);
    }

    public function model(): string
    {
        return (string) ($this->client->health()['models']['translation'] ?? 'nllb-200-distilled-600M');
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $source = $request->sourceLanguage === 'auto' ? 'auto' : $this->localCode($request->sourceLanguage);
        $payload = [
            'text' => $request->text,
            'source_language' => $source,
            'target_language' => $this->localCode($request->targetLanguage),
            'mode' => $request->mode,
            'alternatives' => $request->alternatives,
            'grammar_correction' => $request->grammarCorrection,
            'explain_words' => $request->explainWords,
            'context' => $request->context,
        ];

        $data = $this->client->json('/translate', $payload);
        $text = is_string($data['translation'] ?? null) ? trim($data['translation']) : '';

        if ($text === '') {
            throw ProviderRequestException::invalidOutput('local');
        }

        $alternatives = $this->collect($data['alternatives'] ?? [], 'text', 'nuance');
        $grammarNotes = $this->collect($data['grammar_notes'] ?? [], 'issue', 'explanation');
        $wordExplanations = [];

        foreach ((array) ($data['word_explanations'] ?? []) as $item) {
            if (! is_array($item) || ! is_string($item['term'] ?? null) || trim($item['term']) === '') {
                continue;
            }
            $wordExplanations[] = array_filter([
                'term' => trim($item['term']),
                'meaning' => trim((string) ($item['meaning'] ?? '')),
                'part_of_speech' => is_string($item['part_of_speech'] ?? null) ? trim($item['part_of_speech']) : null,
                'example' => is_string($item['example'] ?? null) ? trim($item['example']) : null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        $detected = is_string($data['detected_source_language'] ?? null)
            ? $this->languages->normalize($data['detected_source_language'])
            : null;

        return new TranslationResult(
            text: $text,
            alternatives: array_slice($alternatives, 0, 4),
            grammarNotes: array_slice($grammarNotes, 0, 10),
            wordExplanations: array_slice($wordExplanations, 0, 12),
            correctedText: is_string($data['corrected_source_text'] ?? null) && trim($data['corrected_source_text']) !== ''
                ? trim($data['corrected_source_text']) : null,
            detectedSourceLanguage: $detected,
            provider: 'local',
            model: is_string($data['model'] ?? null) && $data['model'] !== '' ? $data['model'] : $this->model(),
            inputTokens: (int) ($data['input_tokens'] ?? 0),
            outputTokens: (int) ($data['output_tokens'] ?? 0),
            units: mb_strlen($request->text),
            costUsd: 0.0,
        );
    }

    /**
     * @param  array<int, string>  $segments
     * @return array{translations: array<int, string>, provider: string, model: string, input_tokens: int, output_tokens: int, units: int, cost_usd: float}
     */
    public function translateBatch(array $segments, TranslationRequest $baseRequest): array
    {
        $segments = array_values($segments);

        if ($segments === []) {
            return $this->batchEnvelope([], 0, 0, 0);
        }

        $data = $this->client->json('/translate-batch', [
            'segments' => $segments,
            'source_language' => $baseRequest->sourceLanguage === 'auto' ? 'auto' : $this->localCode($baseRequest->sourceLanguage),
            'target_language' => $this->localCode($baseRequest->targetLanguage),
            'mode' => $baseRequest->mode,
        ], max(60, (int) config('linguaai.local.timeout', 180)));

        $translations = $data['translations'] ?? null;
        if (! is_array($translations) || count($translations) !== count($segments)) {
            throw ProviderRequestException::invalidOutput('local');
        }

        return $this->batchEnvelope(
            array_values(array_map(fn ($value) => is_string($value) ? $value : '', $translations)),
            (int) ($data['input_tokens'] ?? 0),
            (int) ($data['output_tokens'] ?? 0),
            (int) ($data['units'] ?? array_sum(array_map('mb_strlen', $segments))),
            is_string($data['model'] ?? null) ? $data['model'] : $this->model(),
        );
    }

    /** @return array<int, array<string, string>> */
    protected function collect(mixed $items, string $firstKey, string $secondKey): array
    {
        $out = [];
        foreach ((array) $items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $first = trim((string) ($item[$firstKey] ?? ''));
            $second = trim((string) ($item[$secondKey] ?? ''));
            if ($first !== '' || $second !== '') {
                $out[] = [$firstKey => $first, $secondKey => $second];
            }
        }

        return $out;
    }

    protected function localCode(string $code): string
    {
        return $this->languages->normalize($code) ?? $code;
    }

    /** @return array{translations: array<int, string>, provider: string, model: string, input_tokens: int, output_tokens: int, units: int, cost_usd: float} */
    protected function batchEnvelope(array $translations, int $inputTokens, int $outputTokens, int $units, ?string $model = null): array
    {
        return [
            'translations' => $translations,
            'provider' => 'local',
            'model' => $model ?? $this->model(),
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'units' => $units,
            'cost_usd' => 0.0,
        ];
    }
}
