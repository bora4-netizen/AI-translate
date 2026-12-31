<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\LanguageDetector;
use App\Services\AI\Dto\DetectionResult;
use App\Services\LanguageRepository;

/**
 * Local heuristic detection provided by the keyless engine, with an
 * in-process fallback so detection keeps working if the engine is stopped.
 */
class LocalLanguageDetector implements LanguageDetector
{
    public function __construct(
        protected LocalAIClient $client,
        protected LanguageRepository $languages,
        protected HeuristicLanguageDetector $heuristic = new HeuristicLanguageDetector,
    ) {}

    public function name(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function detect(string $text): DetectionResult
    {
        if (! $this->isConfigured()) {
            $result = $this->heuristic->detect($text);

            return new DetectionResult($result->language, $result->confidence, $result->method);
        }

        $data = $this->client->json('/detect-language', ['text' => $text], 20);
        $language = is_string($data['language'] ?? null) ? $this->languages->normalize($data['language']) : null;

        if (! $language) {
            $result = $this->heuristic->detect($text);

            return new DetectionResult($result->language, $result->confidence, $result->method);
        }

        return new DetectionResult(
            $language,
            round(max(0.0, min(1.0, (float) ($data['confidence'] ?? 0.5))), 2),
            'local_heuristic',
        );
    }
}
