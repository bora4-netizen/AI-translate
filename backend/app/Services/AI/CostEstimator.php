<?php

namespace App\Services\AI;

/**
 * Estimates provider spend from token/character/second usage and configurable
 * price tables (config/linguaai.php → pricing).
 */
class CostEstimator
{
    public function chat(string $provider, string $model, int $inputTokens, int $outputTokens, bool $vision = false): float
    {
        $prices = config("linguaai.pricing.{$provider}.{$model}")
            ?? config('linguaai.pricing.'.($provider === 'openai' ? 'openai.'.($vision ? 'default_vision' : 'default_chat') : $provider.'.default_chat'), ['input' => 0, 'output' => 0]);

        return round(($inputTokens / 1_000_000) * ($prices['input'] ?? 0) + ($outputTokens / 1_000_000) * ($prices['output'] ?? 0), 6);
    }

    public function speechToText(string $provider, string $model, float $seconds): float
    {
        $price = config("linguaai.pricing.{$provider}.{$model}.per_minute", 0.006);

        return round(($seconds / 60) * $price, 6);
    }

    public function tts(string $provider, string $model, int $characters): float
    {
        $price = config("linguaai.pricing.{$provider}.{$model}.per_1m_chars", 0);

        return round(($characters / 1_000_000) * $price, 6);
    }

    public function translationChars(string $provider, int $characters): float
    {
        $price = config("linguaai.pricing.{$provider}.per_1m_chars", 0);

        return round(($characters / 1_000_000) * $price, 6);
    }
}
