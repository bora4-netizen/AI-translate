<?php

namespace Tests\Support\Fakes;

use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Dto\AssistantResult;

class FakeAssistantProvider implements AssistantProvider
{
    /** @var array<int, array{messages: array, system: string}> */
    public array $calls = [];

    public ?\Throwable $throw = null;

    public function __construct(
        public bool $configured = true,
        public ?\Closure $responder = null,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function respond(array $messages, string $systemPrompt, string $model = ''): AssistantResult
    {
        $this->calls[] = ['messages' => $messages, 'system' => $systemPrompt];

        if ($this->throw) {
            throw $this->throw;
        }

        if ($this->responder) {
            return ($this->responder)($messages, $systemPrompt);
        }

        $last = end($messages)['content'] ?? '';

        return new AssistantResult(
            content: 'Assistant reply to: '.$last,
            provider: 'openai',
            model: 'fake-assistant-model',
            inputTokens: 321,
            outputTokens: 123,
            costUsd: 0.00042,
            finishReason: 'stop',
        );
    }
}
