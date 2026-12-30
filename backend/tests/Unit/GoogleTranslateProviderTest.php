<?php

namespace Tests\Unit;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\ProviderRequestException;
use App\Models\SystemSetting;
use App\Services\AI\CostEstimator;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\GoogleTranslateProvider;
use App\Services\LanguageRepository;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleTranslateProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function provider(string $key = 'google-test-key'): GoogleTranslateProvider
    {
        SystemSetting::setValue('providers.google.api_key', $key, 'providers', 'string', true);

        return new GoogleTranslateProvider(
            new SettingsService,
            app(LanguageRepository::class),
            new CostEstimator,
        );
    }

    public function test_unconfigured_provider_throws_provider_not_configured(): void
    {
        $provider = new GoogleTranslateProvider(new SettingsService, app(LanguageRepository::class), new CostEstimator);

        $this->assertFalse($provider->isConfigured());
        $this->expectException(ProviderNotConfiguredException::class);
        $provider->translate(new TranslationRequest('Hello', 'en', 'km'));
    }

    public function test_single_translation_sends_key_and_maps_response(): void
    {
        $provider = $this->provider();
        Http::fake([
            'translation.googleapis.com/*' => Http::response([
                'data' => ['translations' => [[
                    'translatedText' => 'សួស្តី &amp; ស្វាគមន៍',
                    'detectedSourceLanguage' => 'en',
                ]]],
            ], 200),
        ]);

        $result = $provider->translate(new TranslationRequest('Hello & welcome', 'auto', 'km'));

        $this->assertSame('សួស្តី & ស្វាគមន៍', $result->text);
        $this->assertSame('en', $result->detectedSourceLanguage);
        $this->assertSame('google', $result->provider);
        $this->assertSame('google-translate-v2', $result->model);
        $this->assertSame(15, $result->units);
        $this->assertEqualsWithDelta(0.0003, $result->costUsd, 0.000001);
        $this->assertFalse($provider->supportsAdvanced());
        $this->assertSame([], $result->alternatives);

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), 'key=google-test-key')
                && $request['q'] === 'Hello & welcome'
                && $request['target'] === 'km'
                && $request['format'] === 'text'
                && ! isset($request['source']);
        });
    }

    public function test_configured_source_language_is_normalized_for_google(): void
    {
        $provider = $this->provider();
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'Hello']]],
        ], 200)]);

        $provider->translate(new TranslationRequest('សួស្តី', 'km', 'en'));

        Http::assertSent(fn (Request $r) => $r['source'] === 'km' && $r['target'] === 'en');
    }

    public function test_batch_translation_returns_all_segments_and_handles_entities(): void
    {
        $provider = $this->provider();
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [
                ['translatedText' => 'សួស្តី'],
                ['translatedText' => 'ពិភពលោក &amp; អ្នក'],
                ['translatedText' => 'លាហើយ'],
            ]],
        ], 200)]);

        $result = $provider->translateBatch(
            ['Hello', 'World & you', 'Bye'],
            new TranslationRequest('placeholder', 'en', 'km'),
        );

        $this->assertSame(['សួស្តី', 'ពិភពលោក & អ្នក', 'លាហើយ'], $result['translations']);
        $this->assertSame('google', $result['provider']);
        $this->assertSame(19, $result['units']);

        Http::assertSent(fn (Request $r) => $r['q'] === ['Hello', 'World & you', 'Bye']);
    }

    public function test_batch_with_empty_or_single_segments_short_circuits(): void
    {
        $provider = $this->provider();
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'សួស្តី']]],
        ], 200)]);

        $empty = $provider->translateBatch([], new TranslationRequest('', 'en', 'km'));
        $this->assertSame([], $empty['translations']);
        Http::assertNothingSent();

        $single = $provider->translateBatch(['Hello'], new TranslationRequest('Hello', 'en', 'km'));
        $this->assertSame(['សួស្តី'], $single['translations']);
        Http::assertSentCount(1);
    }

    public function test_batch_mismatched_count_throws_invalid_output(): void
    {
        $provider = $this->provider();
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['translations' => [['translatedText' => 'only one']]],
        ], 200)]);

        $this->expectException(ProviderRequestException::class);
        $this->expectExceptionMessage('unexpected');
        $provider->translateBatch(['One', 'Two'], new TranslationRequest('', 'en', 'km'));
    }

    public function test_error_mapping_for_auth_rate_limit_server_and_bad_request(): void
    {
        $provider = $this->provider();

        $cases = [
            [401, 'authentication_failed', 503],
            [429, 'provider_rate_limited', 503],
            [503, 'provider_server_error', 503],
            [400, 'invalid_language', 502],
        ];

        $currentStatus = 401;
        Http::fake(function () use (&$currentStatus) {
            return Http::response([
                'error' => ['message' => 'bad', 'status' => 'INVALID_ARGUMENT', 'errors' => [['reason' => 'invalid_language']]],
            ], $currentStatus);
        });

        foreach ($cases as [$status, $expectedReason, $expectedStatus]) {
            $currentStatus = $status;

            try {
                $provider->translate(new TranslationRequest('Hello', 'en', 'km'));
                $this->fail("Expected exception for HTTP {$status}");
            } catch (ProviderRequestException $e) {
                $this->assertSame($expectedStatus, $e->status, "HTTP {$status}");
                $this->assertSame($expectedReason, $e->reason, "HTTP {$status}");
            }
        }
    }
}
