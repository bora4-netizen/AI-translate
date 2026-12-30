<?php

namespace App\Services\AI;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;
use App\Services\LanguageRepository;
use App\Services\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Cloud Translation (Basic / v2) adapter. Provides broad language
 * coverage and fast plain-text translation. Does not support advanced output
 * such as alternatives, grammar notes or formality modes.
 */
class GoogleTranslateProvider implements TranslationProvider
{
    public function __construct(
        protected SettingsService $settings,
        protected LanguageRepository $languages,
        protected CostEstimator $cost,
    ) {}

    public function name(): string
    {
        return 'google';
    }

    public function isConfigured(): bool
    {
        return $this->settings->googleConfigured();
    }

    public function supportsAdvanced(): bool
    {
        return false;
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $payload = $this->basePayload($request);
        $payload['q'] = $request->text;

        $data = $this->send($payload);
        $item = $data['data']['translations'][0] ?? null;

        if (! is_array($item) || ! isset($item['translatedText'])) {
            throw ProviderRequestException::invalidOutput('google');
        }

        return $this->makeResult($item, $request);
    }

    public function translateBatch(array $segments, TranslationRequest $baseRequest): array
    {
        $segments = array_values($segments);

        if ($segments === []) {
            return ['translations' => [], 'provider' => 'google', 'model' => 'google-translate-v2', 'input_tokens' => 0, 'output_tokens' => 0, 'units' => 0, 'cost_usd' => 0.0];
        }

        if (count($segments) === 1) {
            $single = $this->translate(new TranslationRequest(
                text: $segments[0],
                sourceLanguage: $baseRequest->sourceLanguage,
                targetLanguage: $baseRequest->targetLanguage,
            ));

            return [
                'translations' => [$single->text],
                'provider' => 'google',
                'model' => 'google-translate-v2',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'units' => $single->units,
                'cost_usd' => $single->costUsd,
            ];
        }

        $payload = $this->basePayload($baseRequest);
        $payload['q'] = $segments;

        $data = $this->send($payload);
        $items = $data['data']['translations'] ?? null;

        if (! is_array($items) || count($items) !== count($segments)) {
            throw ProviderRequestException::invalidOutput('google');
        }

        $out = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['translatedText'])) {
                throw ProviderRequestException::invalidOutput('google');
            }

            $out[] = html_entity_decode((string) $item['translatedText'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $chars = array_sum(array_map('mb_strlen', $segments));

        return [
            'translations' => $out,
            'provider' => 'google',
            'model' => 'google-translate-v2',
            'input_tokens' => 0,
            'output_tokens' => 0,
            'units' => $chars,
            'cost_usd' => $this->cost->translationChars('google', $chars),
        ];
    }

    protected function basePayload(TranslationRequest $request): array
    {
        $payload = [
            'target' => $this->languages->googleCode($request->targetLanguage),
            'format' => 'text',
        ];

        if ($request->sourceLanguage !== 'auto') {
            $payload['source'] = $this->languages->googleCode($request->sourceLanguage);
        }

        return $payload;
    }

    protected function makeResult(array $item, TranslationRequest $request): TranslationResult
    {
        $text = html_entity_decode((string) $item['translatedText'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $detected = $this->languages->normalize(is_string($item['detectedSourceLanguage'] ?? null) ? $item['detectedSourceLanguage'] : null);
        $chars = mb_strlen($request->text);

        return new TranslationResult(
            text: $text,
            alternatives: [],
            grammarNotes: [],
            wordExplanations: [],
            correctedText: null,
            detectedSourceLanguage: $detected,
            provider: 'google',
            model: 'google-translate-v2',
            inputTokens: 0,
            outputTokens: 0,
            units: $chars,
            costUsd: $this->cost->translationChars('google', $chars),
        );
    }

    protected function send(array $payload): array
    {
        $key = $this->settings->provider('google', 'api_key');

        if (! is_string($key) || trim($key) === '') {
            throw new ProviderNotConfiguredException('google', 'translation');
        }

        $endpoint = (string) ($this->settings->provider('google', 'endpoint', config('linguaai.google.endpoint')) ?: 'https://translation.googleapis.com/language/translate/v2');
        $url = $endpoint.(str_contains($endpoint, '?') ? '&' : '?').'key='.urlencode(trim($key));
        $timeout = max(5, (int) config('linguaai.google.timeout', 30));
        $attempt = 0;

        beginning:
        $attempt++;

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->connectTimeout(10)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            if ($attempt <= 1) {
                usleep(400_000);
                goto beginning;
            }

            Log::warning('Google Translate connection failed', ['error' => $e->getMessage()]);
            throw ProviderRequestException::unavailable('google', 'connection_failed', $e);
        }

        if (($response->status() === 429 || $response->serverError()) && $attempt <= 1) {
            usleep(400_000);
            goto beginning;
        }

        $this->throwIfFailed($response);

        $json = $response->json();

        if (! is_array($json) || ! isset($json['data']['translations'])) {
            throw ProviderRequestException::invalidOutput('google');
        }

        return $json;
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $json = $response->json();
        $message = is_array($json) ? (string) data_get($json, 'error.message', '') : '';
        $reason = is_array($json) ? (string) data_get($json, 'error.errors.0.reason', data_get($json, 'error.status', '')) : '';

        Log::warning('Google Translate request failed', [
            'status' => $status,
            'reason' => $reason,
            'message' => $message !== '' ? substr(preg_replace('/key=[^&\s]+/i', 'key=[redacted]', $message), 0, 300) : null,
        ]);

        if ($status === 429) {
            throw ProviderRequestException::rateLimited('google');
        }

        if (in_array($status, [401, 403], true)) {
            throw new ProviderRequestException('google', 'The Google Translate credentials were rejected. Please contact the administrator.', 503, 'authentication_failed');
        }

        if ($status >= 500) {
            throw ProviderRequestException::unavailable('google', 'provider_server_error');
        }

        throw new ProviderRequestException('google', 'The translation provider rejected the request. Please check the languages and input and try again.', 502, $reason ?: 'request_rejected');
    }
}
