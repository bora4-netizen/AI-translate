<?php

namespace App\Services\AI;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Dto\AssistantResult;
use App\Services\SettingsService;

/**
 * Keyless multilingual assistant backed by the local Qwen2.5 instruct model.
 */
class LocalAssistantProvider implements AssistantProvider
{
    public function __construct(
        protected LocalAIClient $client,
        protected SettingsService $settings,
    ) {}

    public function name(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured() && (bool) ($this->client->health()['capabilities']['assistant'] ?? false);
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function respond(array $messages, string $systemPrompt, string $model = ''): AssistantResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'ai_assistant');
        }

        $data = $this->client->json('/assistant', [
            'messages' => array_values(array_map(fn ($m) => [
                'role' => (string) ($m['role'] ?? 'user'),
                'content' => (string) ($m['content'] ?? ''),
            ], $messages)),
            'system_prompt' => $systemPrompt,
            'model' => $model,
        ]);

        $content = is_string($data['content'] ?? null) ? trim($data['content']) : '';

        if ($content === '') {
            throw ProviderRequestException::invalidOutput('local');
        }

        return new AssistantResult(
            content: $content,
            provider: 'local',
            model: is_string($data['model'] ?? null) && $data['model'] !== ''
                ? $data['model'] : (string) ($this->client->health()['models']['assistant'] ?? 'Qwen/Qwen2.5-0.5B-Instruct'),
            inputTokens: (int) ($data['input_tokens'] ?? 0),
            outputTokens: (int) ($data['output_tokens'] ?? 0),
            costUsd: 0.0,
            finishReason: is_string($data['finish_reason'] ?? null) ? $data['finish_reason'] : 'stop',
        );
    }
}
