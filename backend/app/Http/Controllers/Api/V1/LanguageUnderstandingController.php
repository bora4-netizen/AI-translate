<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\AI\LocalAIClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LanguageUnderstandingController extends ApiController
{
    public function __construct(protected LocalAIClient $localAi) {}

    public function explain(Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:5000'],
            'source_language' => ['nullable', 'string', 'max:16'],
            'target_language' => ['nullable', 'string', 'max:16'],
            'context' => ['nullable', 'string', 'max:300'],
            'mode' => ['nullable', 'string', 'max:40'],
        ]);

        $result = $this->localAi->json('/explain-word', [
            'text' => trim((string) $data['text']),
            'source_language' => $data['source_language'] ?? 'auto',
            'target_language' => $data['target_language'] ?? 'km',
            'context' => trim((string) ($data['context'] ?? '')),
            'mode' => $data['mode'] ?? 'natural_conversation',
        ]);

        return $this->ok($result);
    }
}
