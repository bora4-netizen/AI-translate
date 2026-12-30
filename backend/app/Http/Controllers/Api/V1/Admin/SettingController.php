<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\SettingsService;
use App\Services\UsageTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController extends ApiController
{
    public function __construct(
        protected SettingsService $settings,
        protected AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        return $this->ok([
            'features' => $this->settings->features(),
            'quotas' => $this->settings->quotas(),
            'retention' => $this->settings->retentionSettings(),
            'security' => [
                'malware_scanner' => $this->settings->security('malware_scanner', 'builtin'),
                'clamav_host' => $this->settings->security('clamav_host', '127.0.0.1'),
                'clamav_port' => (int) $this->settings->security('clamav_port', 3310),
                'require_strong_passwords' => (bool) $this->settings->security('require_strong_passwords', true),
            ],
            'feature_options' => SettingsService::FEATURES,
            'quota_features' => UsageTrackingService::QUOTA_FEATURES,
        ]);
    }

    public function updateFeatures(Request $request): JsonResponse
    {
        $rules = ['features' => ['required', 'array']];
        foreach (SettingsService::FEATURES as $feature) {
            $rules["features.{$feature}"] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules);
        $actor = $this->authUser($request);

        foreach (SettingsService::FEATURES as $feature) {
            if (array_key_exists($feature, $data['features'])) {
                SystemSetting::setValue("features.{$feature}", (bool) $data['features'][$feature], 'features', 'boolean', false, null, $actor?->id);
            }
        }

        $this->audit->log('admin.features_updated', $actor, null, ['features' => $data['features']], $request);

        return $this->ok(['features' => $this->settings->features()]);
    }

    public function updateQuotas(Request $request): JsonResponse
    {
        $rules = ['quotas' => ['required', 'array']];
        foreach (['guest', 'user'] as $plan) {
            $rules["quotas.{$plan}"] = ['sometimes', 'array'];
            foreach (UsageTrackingService::QUOTA_FEATURES as $feature) {
                $rules["quotas.{$plan}.{$feature}"] = ['sometimes', 'integer', 'min:0', 'max:100000'];
            }
        }
        $data = $request->validate($rules);
        $actor = $this->authUser($request);

        foreach (['guest', 'user'] as $plan) {
            foreach (UsageTrackingService::QUOTA_FEATURES as $feature) {
                if (isset($data['quotas'][$plan]) && array_key_exists($feature, $data['quotas'][$plan])) {
                    SystemSetting::setValue("quotas.{$plan}.{$feature}", (int) $data['quotas'][$plan][$feature], 'quotas', 'integer', false, null, $actor?->id);
                }
            }
        }

        $this->audit->log('admin.quotas_updated', $actor, null, ['quotas' => $data['quotas']], $request);

        return $this->ok(['quotas' => $this->settings->quotas()]);
    }

    public function updateRetention(Request $request): JsonResponse
    {
        $keys = array_keys((array) config('linguaai.defaults.retention', []));
        $rules = ['retention' => ['required', 'array']];
        foreach ($keys as $key) {
            $rules["retention.{$key}"] = ['sometimes', 'integer', 'min:0', 'max:3650'];
        }
        $data = $request->validate($rules);
        $actor = $this->authUser($request);

        foreach ($keys as $key) {
            if (array_key_exists($key, $data['retention'])) {
                SystemSetting::setValue("retention.{$key}", (int) $data['retention'][$key], 'retention', 'integer', false, null, $actor?->id);
            }
        }

        $this->audit->log('admin.retention_updated', $actor, null, ['retention' => $data['retention']], $request);

        return $this->ok(['retention' => $this->settings->retentionSettings()]);
    }

    public function updateSecurity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'malware_scanner' => ['sometimes', 'required', Rule::in(['builtin', 'clamav', 'none'])],
            'clamav_host' => ['sometimes', 'nullable', 'string', 'max:255'],
            'clamav_port' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'require_strong_passwords' => ['sometimes', 'boolean'],
        ]);
        $actor = $this->authUser($request);

        foreach ($data as $key => $value) {
            $type = is_bool($value) ? 'boolean' : (is_int($value) ? 'integer' : 'string');
            SystemSetting::setValue("security.{$key}", $value, 'security', $type, false, null, $actor?->id);
        }

        $this->audit->log('admin.security_updated', $actor, null, ['fields' => array_keys($data)], $request);

        return $this->ok([
            'security' => [
                'malware_scanner' => $this->settings->security('malware_scanner', 'builtin'),
                'clamav_host' => $this->settings->security('clamav_host', '127.0.0.1'),
                'clamav_port' => (int) $this->settings->security('clamav_port', 3310),
                'require_strong_passwords' => (bool) $this->settings->security('require_strong_passwords', true),
            ],
        ]);
    }
}
