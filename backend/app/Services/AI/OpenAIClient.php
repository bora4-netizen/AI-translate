<?php

namespace App\Services\AI;

use App\Exceptions\ContentPolicyException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin, defensive HTTP client for the OpenAI API (chat, audio, models).
 * Supports any OpenAI-compatible base URL configured by the administrator.
 */
class OpenAIClient
{
    public function __construct(protected SettingsService $settings) {}

    public function isConfigured(): bool
    {
        return $this->settings->openaiConfigured();
    }

    public function apiKey(): string
    {
        $key = $this->settings->provider('openai', 'api_key');

        if (! is_string($key) || trim($key) === '') {
            throw new ProviderNotConfiguredException('openai', 'AI');
        }

        return trim($key);
    }

    public function baseUrl(): string
    {
        $url = (string) $this->settings->provider('openai', 'base_url', config('linguaai.openai.base_url'));

        return rtrim($url !== '' ? $url : 'https://api.openai.com/v1', '/');
    }

    public function chat(array $payload, int $retries = 1): array
    {
        $response = $this->send('post', '/chat/completions', $payload, $retries);
        $json = $response->json();

        if (! is_array($json) || ! isset($json['choices'][0]['message'])) {
            throw ProviderRequestException::invalidOutput('openai');
        }

        return $json;
    }

    /**
     * Multipart transcription request (Whisper / GPT-4o transcribe).
     */
    public function transcribe(string $audioPath, array $fields, int $retries = 1): array
    {
        $url = $this->baseUrl().'/audio/transcriptions';
        $key = $this->apiKey();
        $attempt = 0;

        beginning:
        $attempt++;

        try {
            $request = Http::withToken($key)
                ->acceptJson()
                ->timeout($this->timeout())
                ->connectTimeout((int) config('linguaai.openai.connect_timeout', 10));

            if ($organization = $this->settings->provider('openai', 'organization')) {
                $request = $request->withHeaders(['OpenAI-Organization' => $organization]);
            }

            $response = $request
                ->attach('file', fopen($audioPath, 'r'), basename($audioPath))
                ->post($url, $fields);
        } catch (ConnectionException $e) {
            if ($attempt <= $retries) {
                usleep(400_000 * $attempt);
                goto beginning;
            }

            Log::warning('OpenAI transcription connection failed', ['error' => $e->getMessage()]);
            throw ProviderRequestException::unavailable('openai', 'connection_failed', $e);
        }

        if ($this->shouldRetry($response) && $attempt <= $retries) {
            usleep(400_000 * $attempt);
            goto beginning;
        }

        $this->throwIfFailed($response);

        $json = $response->json();

        if (! is_array($json)) {
            throw ProviderRequestException::invalidOutput('openai');
        }

        return $json;
    }

    /**
     * Synthesize speech. Returns ['body' => binary, 'content_type' => string].
     *
     * @return array{body: string, content_type: string}
     */
    public function speech(array $payload, int $retries = 1): array
    {
        $url = $this->baseUrl().'/audio/speech';
        $key = $this->apiKey();
        $attempt = 0;

        beginning:
        $attempt++;

        try {
            $response = Http::withToken($key)
                ->timeout($this->timeout())
                ->connectTimeout((int) config('linguaai.openai.connect_timeout', 10))
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            if ($attempt <= $retries) {
                usleep(400_000 * $attempt);
                goto beginning;
            }

            Log::warning('OpenAI speech connection failed', ['error' => $e->getMessage()]);
            throw ProviderRequestException::unavailable('openai', 'connection_failed', $e);
        }

        if ($this->shouldRetry($response) && $attempt <= $retries) {
            usleep(400_000 * $attempt);
            goto beginning;
        }

        $this->throwIfFailed($response);

        $body = $response->body();

        if ($body === '') {
            throw ProviderRequestException::invalidOutput('openai');
        }

        return [
            'body' => $body,
            'content_type' => $response->header('Content-Type') ?: 'audio/mpeg',
        ];
    }

    /**
     * List available models; used by Admin → Providers → Test connection.
     *
     * @return list<string>
     */
    public function models(): array
    {
        $response = $this->send('get', '/models', [], 0, 15);
        $json = $response->json();

        return array_values(array_map(
            fn ($m) => is_array($m) && isset($m['id']) ? (string) $m['id'] : '',
            array_filter((array) ($json['data'] ?? []))
        ));
    }

    protected function send(string $method, string $path, array $payload = [], int $retries = 1, ?int $timeout = null): Response
    {
        $url = $this->baseUrl().$path;
        $key = $this->apiKey();
        $attempt = 0;

        beginning:
        $attempt++;

        try {
            $request = Http::withToken($key)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout ?? $this->timeout())
                ->connectTimeout((int) config('linguaai.openai.connect_timeout', 10));

            if ($organization = $this->settings->provider('openai', 'organization')) {
                $request = $request->withHeaders(['OpenAI-Organization' => $organization]);
            }

            $response = $method === 'get' ? $request->get($url, $payload) : $request->post($url, $payload);
        } catch (ConnectionException $e) {
            if ($attempt <= $retries) {
                usleep(400_000 * $attempt);
                goto beginning;
            }

            Log::warning('OpenAI connection failed', ['path' => $path, 'error' => $e->getMessage()]);
            throw ProviderRequestException::unavailable('openai', 'connection_failed', $e);
        }

        if ($this->shouldRetry($response) && $attempt <= $retries) {
            usleep(400_000 * $attempt);
            goto beginning;
        }

        $this->throwIfFailed($response);

        return $response;
    }

    protected function shouldRetry(Response $response): bool
    {
        return $response->status() === 429 || $response->serverError();
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $json = $response->json();
        $error = is_array($json) ? ($json['error'] ?? []) : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : null;
        $type = is_string($error['type'] ?? null) ? $error['type'] : null;
        $message = is_string($error['message'] ?? null) ? $error['message'] : null;

        Log::warning('OpenAI request failed', [
            'status' => $status,
            'code' => $code,
            'type' => $type,
            'message' => $message ? substr($message, 0, 500) : null,
        ]);

        if ($code === 'content_policy_violation' || $code === 'content_filter' || $type === 'content_policy_violation') {
            throw new ContentPolicyException;
        }

        if ($status === 429) {
            throw ProviderRequestException::rateLimited('openai');
        }

        if ($status === 401 || $status === 403) {
            throw new ProviderRequestException('openai', 'The AI provider rejected the configured credentials. Please contact the administrator.', 503, 'authentication_failed');
        }

        if ($status >= 500) {
            throw ProviderRequestException::unavailable('openai', 'provider_server_error');
        }

        if ($status === 400 && $code === 'model_not_found') {
            throw new ProviderRequestException('openai', 'The configured AI model is not available for this provider account.', 503, 'model_not_found');
        }

        throw new ProviderRequestException('openai', 'The AI provider rejected the request. Please check the input and try again.', 502, $code ?: 'request_rejected');
    }

    protected function timeout(): int
    {
        return max(10, (int) config('linguaai.openai.timeout', 90));
    }
}
