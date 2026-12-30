<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;

class FakeTranslationProvider implements TranslationProvider
{
    /** @var array<int, TranslationRequest> */
    public array $requests = [];

    /** @var array<int, array<int, string>> */
    public array $batchCalls = [];

    public int $translateCalls = 0;

    public ?\Throwable $throwOnTranslate = null;

    public ?\Throwable $throwOnBatch = null;

    public function __construct(
        public string $name = 'openai',
        public bool $advanced = true,
        public bool $configured = true,
        public string $model = 'fake-model',
        public ?\Closure $responder = null,
        public ?\Closure $batchResponder = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function supportsAdvanced(): bool
    {
        return $this->advanced;
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $this->translateCalls++;
        $this->requests[] = $request;

        if ($this->throwOnTranslate) {
            throw $this->throwOnTranslate;
        }

        if ($this->responder) {
            return ($this->responder)($request, $this);
        }

        $advanced = $this->advanced;

        return new TranslationResult(
            text: '«'.$request->targetLanguage.'» '.$request->text,
            alternatives: $advanced && $request->alternatives ? [
                ['text' => 'Alternative A: '.$request->text, 'nuance' => 'More literal'],
                ['text' => 'Alternative B: '.$request->text, 'nuance' => 'More natural'],
            ] : [],
            grammarNotes: $advanced && $request->grammarCorrection ? [
                ['issue' => 'Punctuation', 'explanation' => 'End the sentence with a period.'],
            ] : [],
            wordExplanations: $advanced && $request->explainWords ? [
                ['term' => 'hello', 'meaning' => 'A greeting', 'part_of_speech' => 'interjection', 'example' => 'Hello, world!'],
            ] : [],
            correctedText: $advanced && $request->grammarCorrection ? 'Corrected: '.$request->text : null,
            detectedSourceLanguage: $request->sourceLanguage === 'auto' ? 'en' : $request->sourceLanguage,
            provider: $this->name,
            model: $this->model,
            inputTokens: 42,
            outputTokens: 17,
            units: 1,
            costUsd: 0.00012,
        );
    }

    public function translateBatch(array $segments, TranslationRequest $baseRequest): array
    {
        $this->batchCalls[] = $segments;

        if ($this->throwOnBatch) {
            throw $this->throwOnBatch;
        }

        $translations = [];

        foreach (array_values($segments) as $segment) {
            $translations[] = $this->batchResponder
                ? (string) ($this->batchResponder)($segment, $baseRequest, $this)
                : '«'.$baseRequest->targetLanguage.'» '.$segment;
        }

        return [
            'translations' => $translations,
            'provider' => $this->name,
            'model' => $this->model,
            'input_tokens' => 100,
            'output_tokens' => 120,
            'units' => count($segments),
            'cost_usd' => 0.0005,
        ];
    }
}
