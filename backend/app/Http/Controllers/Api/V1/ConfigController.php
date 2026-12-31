<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\LanguageDetectionService;
use App\Services\LanguageRepository;
use App\Services\SettingsService;
use App\Services\UsageTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ConfigController extends ApiController
{
    public function __construct(
        protected SettingsService $settings,
        protected LanguageRepository $languages,
        protected UsageTrackingService $usage,
    ) {}

    /**
     * Public bootstrap configuration consumed by the frontend on load.
     */
    public function config(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $languages = $this->languages->allActive()->map(fn ($language) => $this->languages->toPublic($language))->values();

        $uploads = [
            'image' => [
                'max_kb' => (int) config('linguaai.ocr.max_upload_kb'),
                'extensions' => config('linguaai.ocr.allowed_extensions'),
                'max_dimension' => (int) config('linguaai.ocr.max_dimension'),
            ],
            'audio' => [
                'max_kb' => (int) config('linguaai.stt.max_upload_kb'),
                'extensions' => config('linguaai.stt.allowed_extensions'),
                'max_duration_seconds' => (int) config('linguaai.stt.max_duration_seconds'),
            ],
            'document' => [
                'max_kb' => (int) config('linguaai.documents.max_upload_kb'),
                'extensions' => config('linguaai.documents.allowed_extensions'),
            ],
        ];

        return $this->ok([
            'app' => [
                'name' => config('app.name', 'LinguaAI'),
                'version' => config('linguaai.version', '1.0.0'),
                'api_version' => 'v1',
            ],
            'languages' => $languages,
            'modes' => [
                'standard',
                'natural_conversation',
                'slang_internet',
                'professional',
                'academic',
                'social_media',
            ],
            'features' => $this->settings->features(),
            'capabilities' => $this->settings->capabilities(),
            'quotas' => [
                'guest' => $this->settings->quotas()['guest'] ?? [],
                'user' => $this->settings->quotas()['user'] ?? [],
            ],
            'usage' => $user
                ? $this->usage->quotaSummary($user, $request->ip())
                : $this->usage->quotaSummary(null, $request->ip()),
            'quota_plan' => $user ? 'user' : 'guest',
            'quota_resets_at' => $this->usage->resetAt()->toIso8601String(),
            'voices' => config('linguaai.tts.voices', []),
            'default_voice' => $user?->resolvedSettings()->default_voice ?? config('linguaai.tts.default_voice', 'alloy'),
            'limits' => [
                'text_max_chars' => (int) config('linguaai.limits.text_max_chars'),
                'tts_max_chars' => (int) config('linguaai.tts.max_chars'),
                'assistant_message_max_chars' => (int) config('linguaai.limits.assistant_message_max_chars'),
            ],
            'uploads' => $uploads,
        ]);
    }

    public function languages(): JsonResponse
    {
        $languages = $this->languages->allActive()->map(fn ($language) => $this->languages->toPublic($language))->values();

        return $this->ok($languages);
    }

    public function detect(Request $request, LanguageDetectionService $detector): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        $result = $detector->detect($data['text']);
        $language = $this->languages->find($result->language);

        return $this->ok([
            'language' => $result->language,
            'name' => $language?->name,
            'native_name' => $language?->native_name,
            'confidence' => round($result->confidence, 2),
            'method' => $result->method,
        ]);
    }

    /**
     * Lightweight public health probe (no secrets or internal topology).
     */
    public function health(): JsonResponse
    {
        $db = true;

        try {
            DB::select('select 1');
        } catch (\Throwable) {
            $db = false;
        }

        $cache = true;

        try {
            Cache::put('health:probe', 'ok', 10);
            $cache = Cache::get('health:probe') === 'ok';
        } catch (\Throwable) {
            $cache = false;
        }

        $storage = true;

        try {
            Storage::disk(config('linguaai.storage.disk', 'private'))->exists('.');
        } catch (\Throwable) {
            $storage = false;
        }

        $healthy = $db && $cache && $storage;

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => ['database' => $db, 'cache' => $cache, 'storage' => $storage],
                'version' => config('linguaai.version', '1.0.0'),
                'time' => now()->toIso8601String(),
            ],
        ], $healthy ? 200 : 503);
    }
}
