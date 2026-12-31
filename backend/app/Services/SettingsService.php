<?php

namespace App\Services;

use App\Models\Language;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Central access point for admin-configurable platform settings.
 *
 * Every value falls back to config/linguaai.php defaults, so the platform
 * works out of the box and settings become overridable at runtime.
 */
class SettingsService
{
    public const FEATURES = [
        'text_translation',
        'voice_translation',
        'image_translation',
        'document_translation',
        'ai_assistant',
        'guest_access',
        'text_to_speech',
        'registration',
    ];

    public const PROVIDERS = ['local', 'openai', 'google'];

    public const LOCAL_FIELDS = [
        'url' => ['secret' => false, 'default' => 'http://127.0.0.1:8010'],
    ];

    public const OPENAI_FIELDS = [
        'api_key' => ['secret' => true, 'default' => ''],
        'base_url' => ['secret' => false, 'default' => 'https://api.openai.com/v1'],
        'organization' => ['secret' => false, 'default' => ''],
        'translation_model' => ['secret' => false, 'default' => 'gpt-4o-mini'],
        'assistant_model' => ['secret' => false, 'default' => 'gpt-4o-mini'],
        'vision_model' => ['secret' => false, 'default' => 'gpt-4o-mini'],
        'stt_model' => ['secret' => false, 'default' => 'whisper-1'],
        'tts_model' => ['secret' => false, 'default' => 'gpt-4o-mini-tts'],
    ];

    public const GOOGLE_FIELDS = [
        'api_key' => ['secret' => true, 'default' => ''],
        'endpoint' => ['secret' => false, 'default' => 'https://translation.googleapis.com/language/translate/v2'],
    ];

    public function defaults(): array
    {
        return config('linguaai.defaults', []);
    }

    // ------------------------------------------------------------------
    // Features
    // ------------------------------------------------------------------

    public function featureEnabled(string $feature): bool
    {
        if (! in_array($feature, self::FEATURES, true)) {
            return false;
        }

        $default = (bool) config("linguaai.defaults.features.{$feature}", true);

        return (bool) SystemSetting::getValue("features.{$feature}", $default);
    }

    /** @return array<string, bool> */
    public function features(): array
    {
        $out = [];
        foreach (self::FEATURES as $feature) {
            $out[$feature] = $this->featureEnabled($feature);
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Quotas
    // ------------------------------------------------------------------

    public function quota(string $plan, string $feature): int
    {
        $default = (int) config("linguaai.defaults.quotas.{$plan}.{$feature}", 0);

        return max(0, (int) SystemSetting::getValue("quotas.{$plan}.{$feature}", $default));
    }

    /** @return array<string, array<string, int>> */
    public function quotas(): array
    {
        $out = [];
        foreach (['guest', 'user'] as $plan) {
            foreach ((array) config("linguaai.defaults.quotas.{$plan}", []) as $feature => $default) {
                $out[$plan][$feature] = $this->quota($plan, $feature);
            }
        }

        return $out;
    }

    /**
     * Effective daily limit for a user/feature. A per-user override may raise
     * (or lower) the text translation limit; otherwise the plan quota applies.
     */
    public function dailyLimit(?User $user, string $feature): int
    {
        $plan = $user ? 'user' : 'guest';
        $limit = $this->quota($plan, $feature);

        if ($user && $feature === 'text_translation' && $user->daily_quota !== null) {
            return max(0, (int) $user->daily_quota);
        }

        return $limit;
    }

    // ------------------------------------------------------------------
    // Retention & security
    // ------------------------------------------------------------------

    public function retention(string $key): int
    {
        $default = (int) config("linguaai.defaults.retention.{$key}", 0);

        return max(0, (int) SystemSetting::getValue("retention.{$key}", $default));
    }

    /** @return array<string, int> */
    public function retentionSettings(): array
    {
        $out = [];
        foreach (array_keys((array) config('linguaai.defaults.retention', [])) as $key) {
            $out[$key] = $this->retention($key);
        }

        return $out;
    }

    public function security(string $key, mixed $default = null): mixed
    {
        $default ??= config("linguaai.defaults.security.{$key}");

        return SystemSetting::getValue("security.{$key}", $default);
    }

    // ------------------------------------------------------------------
    // Providers
    // ------------------------------------------------------------------

    public function provider(string $provider, string $key, mixed $default = null): mixed
    {
        $value = SystemSetting::getValue("providers.{$provider}.{$key}");

        if ($value !== null && $value !== '') {
            return $value;
        }

        $fallback = config("linguaai.{$provider}.{$key}");

        if ($fallback !== null && $fallback !== '') {
            return $fallback;
        }

        return $default ?? config("linguaai.{$provider}.{$key}");
    }

    public function providerEnabled(string $provider): bool
    {
        return (bool) SystemSetting::getValue("providers.{$provider}.enabled", true);
    }

    public function localEnabled(): bool
    {
        return $this->providerEnabled('local');
    }

    /**
     * Probe the local keyless AI engine. Result is cached briefly so a slow or
     * stopped engine never delays normal API requests.
     */
    public function localHealth(bool $fresh = false): array
    {
        $cacheKey = 'linguaai.local.health';

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember(
            $cacheKey,
            max(1, (int) config('linguaai.local.health_cache_seconds', 30)),
            function (): array {
                $url = rtrim((string) $this->provider('local', 'url', config('linguaai.local.url')), '/');

                try {
                    $response = Http::acceptJson()->connectTimeout(2)->timeout(5)->get($url.'/health');
                    $json = $response->json();

                    return $response->successful() && is_array($json)
                        ? ['healthy' => true, 'capabilities' => (array) ($json['capabilities'] ?? []), 'models' => (array) ($json['models'] ?? [])]
                        : ['healthy' => false, 'capabilities' => [], 'models' => []];
                } catch (\Throwable) {
                    return ['healthy' => false, 'capabilities' => [], 'models' => []];
                }
            }
        );
    }

    public function localConfigured(): bool
    {
        // Local engine is keyless — no API key needed. It is considered configured
        // when enabled; requests will surface a clear error if the engine is not running.
        return $this->localEnabled();
    }

    public function openaiConfigured(): bool
    {
        return $this->providerEnabled('openai') && filled($this->provider('openai', 'api_key'));
    }

    public function googleConfigured(): bool
    {
        return $this->providerEnabled('google') && filled($this->provider('google', 'api_key'));
    }

    /** @return list<string> */
    public function translationProviderOrder(): array
    {
        $order = SystemSetting::getValue('providers.order');

        if (! is_array($order) || $order === []) {
            $order = (array) config('linguaai.translation_providers', ['local', 'openai', 'google']);
        }

        $order = array_values(array_intersect($order, self::PROVIDERS));

        if ($order === []) {
            $order = ['local', 'openai', 'google'];
        }

        return $order;
    }

    /**
     * Safe provider status for admin UI (never exposes raw secrets).
     */
    public function providerStatus(): array
    {
        $mask = function (?string $secret): ?string {
            if (! filled($secret)) {
                return null;
            }

            $len = strlen($secret);

            return $len <= 8 ? str_repeat('•', $len) : substr($secret, 0, 3).str_repeat('•', 6).substr($secret, -4);
        };

        $openaiKey = $this->provider('openai', 'api_key');
        $googleKey = $this->provider('google', 'api_key');
        $localHealth = $this->localHealth();

        return [
            'local' => [
                'name' => 'LinguaAI Local Engine',
                'enabled' => $this->localEnabled(),
                'configured' => $this->localConfigured(),
                'capabilities' => ['translation', 'assistant', 'vision_ocr', 'speech_to_text', 'text_to_speech', 'language_detection', 'alternatives', 'grammar_correction'],
                'api_key_masked' => null,
                'source' => SystemSetting::getValue('providers.local.url') ? 'database' : (filled(config('linguaai.local.url')) ? 'environment' : 'default'),
                'models' => $localHealth['models'] ?? [],
                'fields' => [
                    'url' => $this->provider('local', 'url', config('linguaai.local.url')),
                ],
            ],
            'openai' => [
                'name' => 'OpenAI',
                'enabled' => $this->providerEnabled('openai'),
                'configured' => $this->openaiConfigured(),
                'capabilities' => ['translation', 'assistant', 'vision_ocr', 'speech_to_text', 'text_to_speech', 'language_detection', 'alternatives', 'grammar_correction'],
                'api_key_masked' => $mask($openaiKey),
                'source' => SystemSetting::getValue('providers.openai.api_key') ? 'database' : (filled(config('linguaai.openai.api_key')) ? 'environment' : 'none'),
                'fields' => [
                    'base_url' => $this->provider('openai', 'base_url'),
                    'organization' => $this->provider('openai', 'organization'),
                    'translation_model' => $this->provider('openai', 'translation_model', config('linguaai.openai.translation_model')),
                    'assistant_model' => $this->provider('openai', 'assistant_model', config('linguaai.openai.assistant_model')),
                    'vision_model' => $this->provider('openai', 'vision_model', config('linguaai.openai.vision_model')),
                    'stt_model' => $this->provider('openai', 'stt_model', config('linguaai.openai.stt_model')),
                    'tts_model' => $this->provider('openai', 'tts_model', config('linguaai.openai.tts_model')),
                ],
            ],
            'google' => [
                'name' => 'Google Cloud Translation',
                'enabled' => $this->providerEnabled('google'),
                'configured' => $this->googleConfigured(),
                'capabilities' => ['translation', 'language_detection'],
                'api_key_masked' => $mask($googleKey),
                'source' => SystemSetting::getValue('providers.google.api_key') ? 'database' : (filled(config('linguaai.google.api_key')) ? 'environment' : 'none'),
                'fields' => [
                    'endpoint' => $this->provider('google', 'endpoint'),
                ],
            ],
            'order' => $this->translationProviderOrder(),
        ];
    }

    /**
     * Capability availability map (safe for public config endpoint).
     *
     * @return array<string, bool>
     */
    public function capabilities(): array
    {
        $local = $this->localHealth();
        $localReady = $this->localEnabled() && ($local['healthy'] ?? false);
        $localCaps = $localReady ? ($local['capabilities'] ?? []) : [];
        $openai = $this->openaiConfigured();
        $google = $this->googleConfigured();
        $localEnabled = $this->localEnabled();
        // Local engine is keyless and provides all capabilities when enabled.
        // If the engine is not running, the UI can still show features; requests
        // will return a clear "start the local AI engine" error.
        $anyTranslation = $localEnabled || $localReady || $openai || $google;

        return [
            'translation' => $anyTranslation,
            'advanced_translation' => $localEnabled || $openai || (bool) ($localCaps['advanced_translation'] ?? false),
            'language_detection' => $anyTranslation,
            'assistant' => $localEnabled || $openai || (bool) ($localCaps['assistant'] ?? false),
            'image_ocr' => $localEnabled || $openai || (bool) ($localCaps['image_ocr'] ?? false),
            'speech_to_text' => $localEnabled || $openai || (bool) ($localCaps['speech_to_text'] ?? false),
            'text_to_speech' => $localEnabled || $openai || (bool) ($localCaps['text_to_speech'] ?? false),
            'document_translation' => $anyTranslation,
        ];
    }

    /**
     * Cached list of active languages for validation & UI.
     */
    public function activeLanguageCodes(bool $fresh = false): array
    {
        $loader = fn () => Language::query()->where('is_active', true)->pluck('code')->all();

        if ($fresh) {
            Cache::forget('languages.active_codes');

            return Cache::remember('languages.active_codes', 3600, $loader);
        }

        return Cache::remember('languages.active_codes', 3600, $loader);
    }
}
