<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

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

    public const PROVIDERS = ['openai', 'google'];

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
            $order = (array) config('linguaai.translation_providers', ['openai', 'google']);
        }

        $order = array_values(array_intersect($order, self::PROVIDERS));

        if ($order === []) {
            $order = ['openai', 'google'];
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

        return [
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
        $openai = $this->openaiConfigured();
        $google = $this->googleConfigured();
        $anyTranslation = $openai || $google;

        return [
            'translation' => $anyTranslation,
            'advanced_translation' => $openai,
            'language_detection' => $anyTranslation,
            'assistant' => $openai,
            'image_ocr' => $openai,
            'speech_to_text' => $openai,
            'text_to_speech' => $openai,
            'document_translation' => $anyTranslation,
        ];
    }

    /**
     * Cached list of active languages for validation & UI.
     */
    public function activeLanguageCodes(bool $fresh = false): array
    {
        $loader = fn () => \App\Models\Language::query()->where('is_active', true)->pluck('code')->all();

        if ($fresh) {
            Cache::forget('languages.active_codes');

            return Cache::remember('languages.active_codes', 3600, $loader);
        }

        return Cache::remember('languages.active_codes', 3600, $loader);
    }
}
