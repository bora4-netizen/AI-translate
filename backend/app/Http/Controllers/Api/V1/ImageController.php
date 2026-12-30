<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ImageTranslationResource;
use App\Models\ImageTranslation;
use App\Services\FileStorageService;
use App\Services\ImageTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImageController extends ApiController
{
    public function __construct(
        protected ImageTranslationService $images,
        protected FileStorageService $files,
    ) {}

    public function translate(Request $request): JsonResponse
    {
        $maxKb = (int) config('linguaai.ocr.max_upload_kb', 10240);

        $data = $request->validate([
            'image' => ['required', 'file', 'max:'.$maxKb],
            'target_language' => ['required', 'string', 'max:20'],
            'source_language' => ['nullable', 'string', 'max:20'],
        ]);

        $user = $this->authUser($request);

        $record = $this->images->translate(
            image: $request->file('image'),
            targetLanguage: $data['target_language'],
            sourceLanguage: $data['source_language'] ?? 'auto',
            user: $user,
            ip: $this->clientIp($request),
        );

        return $this->created([
            'image' => (new ImageTranslationResource($record))->resolve(),
            'quota' => app(\App\Services\UsageTrackingService::class)->quotaSummary($user, $request->ip())['image_translation'] ?? null,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $paginator = ImageTranslation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 15))
            ->withQueryString();

        return $this->paginated($paginator, ImageTranslationResource::class);
    }

    public function show(Request $request, ImageTranslation $imageTranslation): JsonResponse
    {
        $this->ensureOwner($imageTranslation, $this->authUser($request));

        return $this->ok((new ImageTranslationResource($imageTranslation))->resolve());
    }

    public function destroy(Request $request, ImageTranslation $imageTranslation): JsonResponse
    {
        $this->ensureOwner($imageTranslation, $this->authUser($request));

        $this->files->deleteMany([$imageTranslation->original_path, $imageTranslation->translated_image_path]);
        $imageTranslation->delete();

        return $this->message('Image translation deleted.');
    }
}
