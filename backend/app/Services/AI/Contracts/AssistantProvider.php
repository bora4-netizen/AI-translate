<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Dto\AssistantResult;

interface AssistantProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @param  array<int, array{role: string, content: string}>  $messages  Conversation turns (user/assistant)
     */
    public function respond(array $messages, string $systemPrompt, string $model = ''): AssistantResult;
}
