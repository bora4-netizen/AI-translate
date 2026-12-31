<?php

namespace App\Services;

use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Contracts\LanguageDetector;
use App\Services\AI\Contracts\OcrProvider;
use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\GoogleTranslateProvider;
use App\Services\AI\LocalTranslationProvider;
use App\Services\AI\OpenAITranslationProvider;

/**
 * Resolves AI provider adapters from the service container.
 *
 * Business logic only depends on the provider contracts; swapping an
 * implementation (or binding a fake in tests) is done by rebinding the
 * concrete provider key, e.g. OpenAITranslationProvider::class.
 */
class ProviderRegistry
{
    public function translationProvider(string $name): ?TranslationProvider
    {
        $class = match ($name) {
            'local' => LocalTranslationProvider::class,
            'openai' => OpenAITranslationProvider::class,
            'google' => GoogleTranslateProvider::class,
            default => null,
        };

        return $class ? app($class) : null;
    }

    public function speechToText(): SpeechToTextProvider
    {
        return app(SpeechToTextProvider::class);
    }

    public function textToSpeech(): TextToSpeechProvider
    {
        return app(TextToSpeechProvider::class);
    }

    public function ocr(): OcrProvider
    {
        return app(OcrProvider::class);
    }

    public function assistant(): AssistantProvider
    {
        return app(AssistantProvider::class);
    }

    public function languageDetector(): LanguageDetector
    {
        return app(LanguageDetector::class);
    }
}
