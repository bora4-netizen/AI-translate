<?php

namespace App\Services\AI;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HTTP client for the keyless LinguaAI local Python engine.
 *
 * The engine exposes /health, /translate, /translate-batch, /detect-language,
 * /assistant, /ocr, /transcribe and /synthesize on LOCAL_AI_URL.
 */
class LocalAIClient
{
    public function __construct(protected SettingsService $settings) {}

    public function baseUrl(): string
    {
        $url = (string) $this->settings->provider('local', 'url', config('linguaai.local.url', 'http://127.0.0.1:8010'));

        return rtrim($url !== '' ? $url : 'http://127.0.0.1:8010', '/');
    }

    public function isConfigured(): bool
    {
        return $this->settings->localConfigured();
    }

    public function health(bool $fresh = false): array
    {
        return $this->settings->localHealth($fresh);
    }

    public function json(string $path, array $payload, ?int $timeout = null): array
    {
        return $this->request('post', $path, $payload, $timeout)->json();
    }

    /**
     * @return array{body: string, content_type: string, format: string, model: string}
     */
    public function binary(string $path, array $payload, ?int $timeout = null): array
    {
        $response = $this->request('post', $path, $payload, $timeout);
        $body = $response->body();

        if ($body === '') {
            throw ProviderRequestException::invalidOutput('local');
        }

        return [
            'body' => $body,
            'content_type' => $response->header('Content-Type') ?: 'audio/wav',
            'format' => $response->header('X-Audio-Format') ?: 'wav',
            'model' => $response->header('X-Local-TTS-Model') ?: 'local-tts',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function multipart(string $path, string $filePath, string $fieldName, array $fields = [], ?int $timeout = null): array
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'AI');
        }

        $handle = @fopen($filePath, 'r');

        if ($handle === false) {
            throw new ProviderRequestException('local', 'The uploaded file could not be read.', 422, 'file_unreadable');
        }

        try {
            $request = Http::acceptJson()
                ->timeout($timeout ?? $this->timeout())
                ->connectTimeout((int) config('linguaai.local.connect_timeout', 5))
                ->attach($fieldName, $handle, basename($filePath));

            $response = $request->post($this->baseUrl().$path, $fields);
        } catch (ConnectionException $e) {
            Log::warning('Local AI connection failed', ['path' => $path, 'error' => $e->getMessage()]);
            $this->settings->localHealth(true);

            throw new ProviderRequestException(
                'local',
                'The local AI engine is not running. Start it with: cd python-ai-service && python3 main.py (no API key needed).',
                503,
                'connection_failed',
                $e,
            );
        } finally {
            fclose($handle);
        }

        $this->throwIfFailed($response);

        return is_array($response->json()) ? $response->json() : [];
    }

    protected function request(string $method, string $path, array $payload, ?int $timeout = null): Response
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException('local', 'AI');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout($timeout ?? $this->timeout())
                ->connectTimeout((int) config('linguaai.local.connect_timeout', 5))
                ->{$method}($this->baseUrl().$path, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Local AI connection failed', ['path' => $path, 'error' => $e->getMessage()]);
            $this->settings->localHealth(true);

            throw new ProviderRequestException(
                'local',
                'The local AI engine is not running. Start it with: cd python-ai-service && python3 main.py (no API key needed).',
                503,
                'connection_failed',
                $e,
            );
        }

        $this->throwIfFailed($response);

        return $response;
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $detail = $response->json('detail');
        $message = is_string($detail) ? $detail : 'The local AI engine could not complete the request.';

        Log::warning('Local AI request failed', ['status' => $status, 'message' => substr($message, 0, 500)]);

        if ($status === 503) {
            throw new ProviderRequestException('local', $message, 503, 'local_model_unavailable');
        }

        if ($status === 422 || $status === 400) {
            throw new ProviderRequestException('local', $message, $status, 'invalid_input');
        }

        throw ProviderRequestException::unavailable('local', 'engine_error');
    }

    protected function timeout(): int
    {
        return max(15, (int) config('linguaai.local.timeout', 180));
    }
}
