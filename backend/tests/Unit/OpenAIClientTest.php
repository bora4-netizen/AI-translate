<?php

namespace Tests\Unit;

use App\Exceptions\ContentPolicyException;
use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Models\SystemSetting;
use App\Services\AI\OpenAIClient;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAIClientTest extends TestCase
{
    use RefreshDatabase;

    protected function configureOpenAi(string $key = 'sk-unit-test-key'): OpenAIClient
    {
        SystemSetting::setValue('providers.openai.api_key', $key, 'providers', 'string', true);
        SystemSetting::setValue('providers.openai.base_url', 'https://api.openai.com/v1', 'providers', 'string');
        SystemSetting::setValue('providers.openai.organization', 'org-test-123', 'providers', 'string');

        return new OpenAIClient(new SettingsService);
    }

    public function test_unconfigured_client_throws_before_making_requests(): void
    {
        Http::fake();
        $client = new OpenAIClient(new SettingsService);

        $this->assertFalse($client->isConfigured());

        try {
            $client->chat([['role' => 'user', 'content' => 'hi']]);
            $this->fail('Expected ProviderNotConfiguredException');
        } catch (ProviderNotConfiguredException $e) {
            $this->assertSame('provider_not_configured', $e->errorCode);
            $this->assertSame(503, $e->status);
        }

        Http::assertNothingSent();
    }

    public function test_chat_sends_expected_headers_and_payload_and_returns_json(): void
    {
        $client = $this->configureOpenAi();

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-1',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Hello!']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 3],
            ], 200),
        ]);

        $payload = ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'Hi']]];
        $json = $client->chat($payload);

        $this->assertSame('Hello!', $json['choices'][0]['message']['content']);
        $this->assertSame(15, $json['usage']['prompt_tokens'] + $json['usage']['completion_tokens']);

        Http::assertSent(function (Request $request) use ($payload) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk-unit-test-key')
                && $request->hasHeader('OpenAI-Organization', 'org-test-123')
                && $request['model'] === 'gpt-4o-mini'
                && $request['messages'][0]['content'] === 'Hi';
        });
    }

    public function test_malformed_success_response_throws_invalid_output(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/*' => Http::response(['unexpected' => true], 200)]);

        try {
            $client->chat(['model' => 'gpt-4o-mini', 'messages' => []]);
            $this->fail('Expected invalid output exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame('provider_error', $e->errorCode);
            $this->assertSame('invalid_provider_output', $e->reason);
        }
    }

    public function test_retries_retryable_server_errors_once_then_succeeds(): void
    {
        $client = $this->configureOpenAi();
        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push(['error' => ['message' => 'boom']], 500)
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Recovered']]]], 200),
        ]);

        $json = $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 1);

        $this->assertSame('Recovered', $json['choices'][0]['message']['content']);
        Http::assertSentCount(2);
    }

    public function test_rate_limit_exhaustion_maps_to_provider_rate_limited(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'rate limit']], 429)]);

        try {
            $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 0);
            $this->fail('Expected exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame('provider_rate_limited', $e->reason);
        }
    }

    public function test_invalid_credentials_map_to_authentication_failure_without_leaking_key(): void
    {
        $client = $this->configureOpenAi('sk-super-secret-key');
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided: sk-super-secret-key', 'code' => 'invalid_api_key']], 401)]);

        try {
            $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 0);
            $this->fail('Expected exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame('authentication_failed', $e->reason);
            $this->assertStringNotContainsString('sk-super-secret-key', $e->getMessage());
        }
    }

    public function test_content_policy_error_maps_to_content_policy_exception(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/*' => Http::response([
            'error' => ['message' => 'blocked', 'code' => 'content_policy_violation', 'type' => 'invalid_request_error'],
        ], 400)]);

        $this->expectException(ContentPolicyException::class);
        $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 0);
    }

    public function test_model_not_found_and_generic_400_are_mapped(): void
    {
        $client = $this->configureOpenAi();

        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'model missing', 'code' => 'model_not_found']], 400)
            ->push(['error' => ['message' => 'bad request', 'code' => 'invalid_value']], 400),
        ]);

        try {
            $client->chat(['model' => 'nope', 'messages' => []], retries: 0);
            $this->fail('Expected exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame('model_not_found', $e->reason);
        }

        try {
            $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 0);
            $this->fail('Expected exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame(502, $e->status);
            $this->assertSame('invalid_value', $e->reason);
        }
    }

    public function test_connection_exception_is_retried_and_then_reported_unavailable(): void
    {
        $client = $this->configureOpenAi();
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('connection refused');
        });

        try {
            $client->chat(['model' => 'gpt-4o-mini', 'messages' => []], retries: 1);
            $this->fail('Expected exception');
        } catch (ProviderRequestException $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame('connection_failed', $e->reason);
        }

        $this->assertSame(2, $attempts);
    }

    public function test_models_endpoint_returns_list_of_ids(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [
            ['id' => 'gpt-4o-mini'], ['id' => 'whisper-1'], ['id' => 'gpt-4o-mini-tts'],
        ]], 200)]);

        $models = $client->models();

        $this->assertSame(['gpt-4o-mini', 'whisper-1', 'gpt-4o-mini-tts'], $models);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.openai.com/v1/models');
    }

    public function test_speech_returns_binary_body_and_content_type(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/v1/audio/speech' => Http::response('MP3-BYTES', 200, ['Content-Type' => 'audio/mpeg'])]);

        $result = $client->speech(['model' => 'gpt-4o-mini-tts', 'input' => 'Hello', 'voice' => 'alloy']);

        $this->assertSame('MP3-BYTES', $result['body']);
        $this->assertSame('audio/mpeg', $result['content_type']);
    }

    public function test_transcribe_posts_multipart_and_returns_json(): void
    {
        $client = $this->configureOpenAi();
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => 'Hello world', 'language' => 'en'], 200)]);

        $tmp = tempnam(sys_get_temp_dir(), 'audio');
        file_put_contents($tmp, 'RIFFfake');
        try {
            $json = $client->transcribe($tmp, ['model' => 'whisper-1'], retries: 0);
        } finally {
            @unlink($tmp);
        }

        $this->assertSame('Hello world', $json['text']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.openai.com/v1/audio/transcriptions' && $r->isMultipart());
    }
}
