<?php

namespace App\Services\AI\Dto;

class TranslationResult
{
    /**
     * @param  array<int, array{text: string, nuance?: string}>  $alternatives
     * @param  array<int, array{issue: string, explanation: string}>  $grammarNotes
     * @param  array<int, array{term: string, meaning: string, part_of_speech?: string, example?: string}>  $wordExplanations
     */
    public function __construct(
        public readonly string $text,
        public readonly array $alternatives = [],
        public readonly array $grammarNotes = [],
        public readonly array $wordExplanations = [],
        public readonly ?string $correctedText = null,
        public readonly ?string $detectedSourceLanguage = null,
        public readonly string $provider = 'unknown',
        public readonly string $model = '',
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly int $units = 0,
        public readonly float $costUsd = 0.0,
    ) {}

    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'alternatives' => $this->alternatives,
            'grammar_notes' => $this->grammarNotes,
            'word_explanations' => $this->wordExplanations,
            'corrected_text' => $this->correctedText,
            'detected_source_language' => $this->detectedSourceLanguage,
            'provider' => $this->provider,
            'model' => $this->model,
        ];
    }
}
