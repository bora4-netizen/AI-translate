<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\LanguageResource;
use App\Models\DocumentTranslation;
use App\Models\ImageTranslation;
use App\Models\Language;
use App\Models\Translation;
use App\Models\VoiceRecord;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class LanguageController extends ApiController
{
    public function __construct(protected AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Language::query()->orderBy('sort_order')->orderBy('name');

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('native_name', 'like', $like);
            });
        }

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        $languages = $query->get();

        return $this->ok(LanguageResource::collection($languages)->resolve());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $language = Language::create($data);
        $this->flushCaches();
        $this->audit->log('admin.language_created', $this->authUser($request), $language, ['code' => $language->code], $request);

        return $this->created((new LanguageResource($language))->resolve());
    }

    public function update(Request $request, Language $language): JsonResponse
    {
        $data = $this->validated($request, $language);
        $language->update($data);
        $this->flushCaches();
        $this->audit->log('admin.language_updated', $this->authUser($request), $language, ['code' => $language->code, 'fields' => array_keys($data)], $request);

        return $this->ok((new LanguageResource($language->fresh()))->resolve());
    }

    public function destroy(Request $request, Language $language): JsonResponse
    {
        $inUse = Translation::where('source_language', $language->code)->orWhere('target_language', $language->code)->exists()
            || DocumentTranslation::where('source_language', $language->code)->orWhere('target_language', $language->code)->exists()
            || ImageTranslation::where('source_language', $language->code)->orWhere('target_language', $language->code)->exists()
            || VoiceRecord::where('source_language', $language->code)->orWhere('target_language', $language->code)->exists();

        if ($inUse) {
            throw new ApiException('language_in_use', 'This language is used by existing translations and cannot be deleted. Deactivate it instead.', 422);
        }

        $this->audit->log('admin.language_deleted', $this->authUser($request), $language, ['code' => $language->code], $request);
        $language->delete();
        $this->flushCaches();

        return $this->message('Language deleted.');
    }

    protected function validated(Request $request, ?Language $language = null): array
    {
        return $request->validate([
            'code' => [
                $language ? 'sometimes' : 'required', 'required', 'string', 'max:16', 'regex:/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/',
                Rule::unique('languages', 'code')->ignore($language?->id),
            ],
            'name' => [$language ? 'sometimes' : 'required', 'required', 'string', 'max:100'],
            'native_name' => [$language ? 'sometimes' : 'required', 'required', 'string', 'max:100'],
            'direction' => ['sometimes', Rule::in(['ltr', 'rtl'])],
            'script' => ['nullable', 'string', 'max:50'],
            'flag_emoji' => ['nullable', 'string', 'max:16'],
            'is_active' => ['sometimes', 'boolean'],
            'is_popular' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    protected function flushCaches(): void
    {
        Cache::forget('languages.active');
        Cache::forget('languages.active_codes');
    }
}
