<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Exceptions\ProviderRequestException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\SystemSetting;
use App\Services\AI\Contracts\TranslationProvider;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\GoogleTranslateProvider;
use App\Services\AI\OpenAIClient;
use App\Services\AuditService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProviderController extends ApiController
{
    public function __construct(
        protected SettingsService $settings,
        protected AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        return $this->ok($this->settings->providerStatus());
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        if (! in_array($provider, SettingsService::PROVIDERS, true)) {
            throw new ApiException('provider_not_found', 'Unknown provider.', 404);
        }

        $actor = $this->authUser($request);
        $changed = [];

        if ($request->has('enabled')) {
            $enabled = $request->validate(['enabled' => ['boolean']])['enabled'];
            SystemSetting::setValue("providers.{$provider}.enabled", (bool) $enabled, 'providers', 'boolean', false, null, $actor?->id);
            $changed[] = 'enabled';
        }

        if ($request->boolean('clear_api_key')) {
            SystemSetting::setValue("providers.{$provider}.api_key", null, 'providers', 'string', true, null, $actor?->id);
            $changed[] = 'api_key';
        }

        if ($request->filled('api_key')) {
            $key = $request->validate(['api_key' => ['string', 'min:8', 'max:500']])['api_key'];
            SystemSetting::setValue("providers.{$provider}.api_key", trim($key), 'providers', 'string', true, null, $actor?->id);
            $changed[] = 'api_key';
        }

        if ($provider === 'local') {
            $data = $request->validate([
                'url' => ['sometimes', 'nullable', 'url', 'max:255'],
            ]);

            if (array_key_exists('url', $data)) {
                SystemSetting::setValue('providers.local.url', filled($data['url']) ? rtrim((string) $data['url'], '/') : null, 'providers', 'string', false, null, $actor?->id);
                $changed[] = 'url';
                $this->settings->localHealth(true);
            }
        }

        if ($provider === 'openai') {
            $data = $request->validate([
                'base_url' => ['sometimes', 'nullable', 'url', 'max:255'],
                'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
                'translation_model' => ['sometimes', 'nullable', 'string', 'max:100'],
                'assistant_model' => ['sometimes', 'nullable', 'string', 'max:100'],
                'vision_model' => ['sometimes', 'nullable', 'string', 'max:100'],
                'stt_model' => ['sometimes', 'nullable', 'string', 'max:100'],
                'tts_model' => ['sometimes', 'nullable', 'string', 'max:100'],
            ]);

            foreach (array_keys($data) as $field) {
                $value = $data[$field];

                if ($field === 'base_url' && filled($value)) {
                    $value = rtrim((string) $value, '/');
                }

                SystemSetting::setValue("providers.openai.{$field}", filled($value) ? $value : null, 'providers', 'string', false, null, $actor?->id);
                $changed[] = $field;
            }
        }

        if ($provider === 'google') {
            $data = $request->validate([
                'endpoint' => ['sometimes', 'nullable', 'url', 'max:255'],
            ]);

            if (array_key_exists('endpoint', $data)) {
                SystemSetting::setValue('providers.google.endpoint', filled($data['endpoint']) ? $data['endpoint'] : null, 'providers', 'string', false, null, $actor?->id);
                $changed[] = 'endpoint';
            }
        }

        $this->audit->log('admin.provider_updated', $actor, null, ['provider' => $provider, 'fields' => $changed], $request);

        return $this->ok($this->settings->providerStatus());
    }

    public function updateOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:3'],
            'order.*' => ['required', 'string', 'distinct', Rule::in(SettingsService::PROVIDERS)],
        ]);

        $order = array_values($data['order']);

        foreach (SettingsService::PROVIDERS as $provider) {
            if (! in_array($provider, $order, true)) {
                $order[] = $provider;
            }
        }

        SystemSetting::setValue('providers.order', $order, 'providers', 'json', false, null, $this->authUser($request)?->id);
        $this->audit->log('admin.provider_order_updated', $this->authUser($request), null, ['order' => $order], $request);

        return $this->ok($this->settings->providerStatus());
    }

    /**
     * Live connection check against the configured provider. A failed check is
     * reported as data (connected=false) rather than an HTTP error so the admin
     * UI can display the provider's message.
     */
    public function test(Request $request, string $provider): JsonResponse
    {
        if (! in_array($provider, SettingsService::PROVIDERS, true)) {
            throw new ApiException('provider_not_found', 'Unknown provider.', 404);
        }

        $started = microtime(true);
        $connected = false;
        $message = '';
        $details = [];

        try {
            if ($provider === 'local') {
                $health = $this->settings->localHealth(true);
                $connected = (bool) ($health['healthy'] ?? false);
                $message = $connected
                    ? 'Connected to LinguaAI Local Engine successfully (no API key required).'
                    : 'Local AI engine is not reachable at '.$this->settings->provider('local', 'url', config('linguaai.local.url')).'. Start it with ./dev.sh or point LOCAL_AI_URL to your running engine.';
                $details = [
                    'models' => $health['models'] ?? [],
                    'capabilities' => $health['capabilities'] ?? [],
                ];
            } elseif ($provider === 'openai') {
                if (! $this->settings->openaiConfigured()) {
                    throw new ProviderRequestException('openai', 'OpenAI is not configured. Add an API key first.', 422, 'not_configured');
                }

                $models = app(OpenAIClient::class)->models();
                $ids = array_values(array_filter(array_map(fn ($m) => $m['id'] ?? null, $models)));
                $connected = true;
                $message = 'Connected to OpenAI successfully.';
                $details = [
                    'models_available' => count($ids),
                    'configured_model_present' => in_array(
                        (string) $this->settings->provider('openai', 'translation_model', config('linguaai.openai.translation_model')),
                        $ids,
                        true,
                    ),
                ];
            } else {
                if (! $this->settings->googleConfigured()) {
                    throw new ProviderRequestException('google', 'Google Cloud Translation is not configured. Add an API key first.', 422, 'not_configured');
                }

                /** @var TranslationProvider $adapter */
                $adapter = app(GoogleTranslateProvider::class);
                $result = $adapter->translate(new TranslationRequest(
                    text: 'Hello',
                    sourceLanguage: 'en',
                    targetLanguage: 'es',
                    sourceLanguageName: 'English',
                    targetLanguageName: 'Spanish',
                ));
                $connected = true;
                $message = 'Connected to Google Cloud Translation successfully.';
                $details = ['sample_length' => mb_strlen($result->text)];
            }
        } catch (ProviderRequestException $e) {
            $connected = false;
            $message = $e->getMessage();
            $details = ['reason' => $e->reason, 'status' => $e->status];
        } catch (\Throwable $e) {
            $connected = false;
            $message = $e instanceof ApiException ? $e->getMessage() : 'Connection test failed: '.$e->getMessage();
        }

        $this->audit->log('admin.provider_tested', $this->authUser($request), null, [
            'provider' => $provider,
            'connected' => $connected,
        ], $request);

        return $this->ok([
            'provider' => $provider,
            'connected' => $connected,
            'message' => $message,
            'details' => $details,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
