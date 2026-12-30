<?php

namespace App\Services\AI\Dto;

class TranslationRequest
{
    public function __construct(
        public readonly string $text,
        public readonly string $sourceLanguage, // canonical code or 'auto'
        public readonly string $targetLanguage,
        public readonly string $mode = 'standard',
        public readonly bool $alternatives = false,
        public readonly bool $grammarCorrection = false,
        public readonly bool $explainWords = false,
        public readonly ?string $context = null, // optional domain/context hint
        public readonly ?string $sourceLanguageName = null,
        public readonly ?string $targetLanguageName = null,
    ) {}

    public function wantsAdvancedOutput(): bool
    {
        return $this->alternatives || $this->grammarCorrection || $this->explainWords || $this->mode !== 'standard';
    }

    /** @return array<int, string> */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'source_language' => $this->sourceLanguage,
            'target_language' => $this->targetLanguage,
            'mode' => $this->mode,
            'alternatives' => $this->alternatives,
            'grammar_correction' => $this->grammarCorrection,
            'explain_words' => $this->explainWords,
            'context' => $this->context,
        ];
    }
}
