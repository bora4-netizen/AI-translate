<?php

namespace Tests\Unit;

use App\Services\AI\CostEstimator;
use Tests\TestCase;

class CostEstimatorTest extends TestCase
{
    public function test_chat_cost_matches_configured_price_table(): void
    {
        $cost = new CostEstimator;

        // gpt-4o-mini: $0.15/1M input, $0.60/1M output
        $this->assertSame(0.15, $cost->chat('openai', 'gpt-4o-mini', 1_000_000, 0));
        $this->assertSame(0.6, $cost->chat('openai', 'gpt-4o-mini', 0, 1_000_000));
        $this->assertSame(0.75, $cost->chat('openai', 'gpt-4o-mini', 1_000_000, 1_000_000));
        $this->assertEqualsWithDelta(0.00042, $cost->chat('openai', 'gpt-4o-mini', 2000, 200), 0.0000001);
    }

    public function test_unknown_openai_model_falls_back_to_default_rates(): void
    {
        $cost = new CostEstimator;

        // default_chat: $0.50 in / $1.50 out
        $this->assertSame(2.0, $cost->chat('openai', 'some-future-model', 1_000_000, 1_000_000));
        // default_vision
        $this->assertSame(2.0, $cost->chat('openai', 'some-future-model', 1_000_000, 1_000_000, true));
    }

    public function test_speech_to_text_and_tts_pricing(): void
    {
        $cost = new CostEstimator;

        $this->assertSame(0.006, $cost->speechToText('openai', 'whisper-1', 60));
        $this->assertSame(0.003, $cost->speechToText('openai', 'whisper-1', 30));
        $this->assertSame(12.0, $cost->tts('openai', 'gpt-4o-mini-tts', 1_000_000));
        $this->assertSame(0.012, $cost->tts('openai', 'gpt-4o-mini-tts', 1000));
    }

    public function test_google_character_pricing(): void
    {
        $cost = new CostEstimator;

        $this->assertSame(20.0, $cost->translationChars('google', 1_000_000));
        $this->assertSame(0.2, $cost->translationChars('google', 10_000));
    }
}
