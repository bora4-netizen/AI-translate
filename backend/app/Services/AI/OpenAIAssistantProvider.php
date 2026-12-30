<?php

namespace App\Services\AI;

use App\Exceptions\ContentPolicyException;
use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Dto\AssistantResult;
use App\Services\SettingsService;

class OpenAIAssistantProvider implements AssistantProvider
{
    public function __construct(
        protected OpenAIClient $client,
        protected SettingsService $settings,
        protected CostEstimator $cost,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function respond(array $messages, string $systemPrompt, string $model = ''): AssistantResult
    {
        $model = $model !== '' ? $model : (string) ($this->settings->provider('openai', 'assistant_model', config('linguaai.openai.assistant_model')) ?: 'gpt-4o-mini');

        $payload = [
            'model' => $model,
            'messages' => array_merge(
                [['role' => 'system', 'content' => $systemPrompt]],
                array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['content']], $messages),
            ),
            'temperature' => 0.6,
            'max_tokens' => 1600,
        ];

        $json = $this->client->chat($payload);
        $message = $json['choices'][0]['message'] ?? [];

        if (! empty($message['refusal'])) {
            throw new ContentPolicyException;
        }

        $content = $message['content'] ?? '';

        if (is_array($content)) {
            $content = implode('', array_map(fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : (string) $part, $content));
        }

        $content = is_string($content) ? trim($content) : '';

        if ($content === '') {
            throw ProviderRequestException::invalidOutput('openai');
        }

        $inputTokens = (int) data_get($json, 'usage.prompt_tokens', 0);
        $outputTokens = (int) data_get($json, 'usage.completion_tokens', 0);

        return new AssistantResult(
            content: $content,
            provider: 'openai',
            model: $model,
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            costUsd: $this->cost->chat('openai', $model, $inputTokens, $outputTokens),
            finishReason: data_get($json, 'choices.0.finish_reason'),
        );
    }
}
