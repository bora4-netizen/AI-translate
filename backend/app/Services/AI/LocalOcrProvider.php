<?php

namespace App\Services\AI;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\OcrProvider;
use App\Services\AI\Dto\OcrResult;
use App\Services\LanguageRepository;

/**
 * Keyless offline OCR powered by Tesseract (including Khmer traineddata).
 */
class LocalOcrProvider implements OcrProvider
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
        return $this->client->isConfigured() && (bool) ($this->client->health()['capabilities']['image_ocr'] ?? false);
    }

    /**
     * @param  array<int, string>  $languageHints
     */
    public function extract(string $imagePath, string $mimeType, array $languageHints = []): OcrResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'ocr');
        }

        $data = $this->client->multipart('/ocr', $imagePath, 'file', [
            'language_hints' => implode(',', array_values(array_filter($languageHints))),
        ], 90);

        $blocks = [];
        foreach ((array) ($data['blocks'] ?? []) as $item) {
            if (! is_array($item) || ! is_string($item['text'] ?? null) || trim($item['text']) === '') {
                continue;
            }
            $bbox = is_array($item['bbox'] ?? null) ? $item['bbox'] : [];
            $blocks[] = [
                'id' => count($blocks) + 1,
                'text' => trim($item['text']),
                'bbox' => [
                    'x' => $this->coord($bbox['x'] ?? null),
                    'y' => $this->coord($bbox['y'] ?? null),
                    'width' => $this->coord($bbox['width'] ?? null),
                    'height' => $this->coord($bbox['height'] ?? null),
                ],
                'confidence' => isset($item['confidence']) && is_numeric($item['confidence'])
                    ? round(max(0.0, min(1.0, (float) $item['confidence'])), 2) : null,
            ];
        }

        $text = is_string($data['text'] ?? null) ? trim($data['text']) : implode("\n", array_column($blocks, 'text'));

        if ($text === '') {
            throw new ProviderRequestException('local', 'No readable text was found in the image.', 422, 'no_text_found');
        }

        return new OcrResult(
            text: $text,
            blocks: $blocks,
            language: is_string($data['detected_language'] ?? null) ? $this->languages->normalize($data['detected_language']) : null,
            provider: 'local',
            model: is_string($data['model'] ?? null) ? $data['model'] : 'tesseract-5',
        );
    }

    protected function coord(mixed $value): float
    {
        return is_numeric($value) ? round(max(0.0, min(1.0, ((float) $value) / 1000)), 4) : 0.0;
    }
}
