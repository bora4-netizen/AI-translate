<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DocumentTranslationResource;
use App\Models\DocumentTranslation;
use App\Jobs\ProcessDocumentTranslation;
use App\Services\AuditService;
use App\Services\DocumentTranslationService;
use App\Services\FileStorageService;
use App\Services\SettingsService;
use App\Services\UsageTrackingService;
use App\Exceptions\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentController extends ApiController
{
    public function __construct(
        protected DocumentTranslationService $documents,
        protected FileStorageService $files,
        protected UsageTrackingService $usage,
        protected SettingsService $settings,
        protected AuditService $audit,
    ) {}

    public function translate(Request $request): JsonResponse
    {
        $maxKb = (int) config('linguaai.documents.max_upload_kb', 51200);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb],
            'target_language' => ['required', 'string', 'max:20'],
            'source_language' => ['nullable', 'string', 'max:20'],
        ]);

        $user = $this->authUser($request);

        $translation = $this->documents->create(
            user: $user,
            file: $request->file('file'),
            targetLanguage: $data['target_language'],
            sourceLanguage: $data['source_language'] ?? 'auto',
            ip: $this->clientIp($request),
        );

        $this->audit->log('document.translation_requested', $user, $translation, [
            'document_id' => $translation->document_id,
            'target_language' => $translation->target_language,
        ], $request);

        $translation->load('document');

        return $this->ok([
            'translation' => (new DocumentTranslationResource($translation, true))->resolve(),
            'quota' => $this->usage->quotaSummary($user, $request->ip())['document_translation'] ?? null,
        ], [], 202);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $query = DocumentTranslation::query()
            ->where('user_id', $user->id)
            ->with('document')
            ->orderByDesc('id');

        if ($status = (string) $request->query('status', '')) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate($this->perPage($request, 15))->withQueryString();

        return $this->paginated($paginator, DocumentTranslationResource::class);
    }

    public function show(Request $request, DocumentTranslation $documentTranslation): JsonResponse
    {
        $this->ensureOwner($documentTranslation, $this->authUser($request));
        $documentTranslation->load('document');

        return $this->ok((new DocumentTranslationResource($documentTranslation, true))->resolve());
    }

    public function destroy(Request $request, DocumentTranslation $documentTranslation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($documentTranslation, $user);

        if (! $documentTranslation->isTerminal()) {
            throw new ApiException('translation_in_progress', 'This translation is still in progress and cannot be deleted yet.', 409);
        }

        $document = $documentTranslation->document;
        $this->files->delete($documentTranslation->output_path);
        $documentTranslation->delete();

        if ($document && $document->translations()->count() === 0) {
            $this->files->delete($document->stored_path);
            $document->delete();
        }

        return $this->message('Document translation deleted.');
    }

    public function retry(Request $request, DocumentTranslation $documentTranslation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($documentTranslation, $user);

        if ($documentTranslation->status !== DocumentTranslation::STATUS_FAILED) {
            throw new ApiException('translation_not_failed', 'Only failed translations can be retried.', 409);
        }

        $this->usage->ensureQuota('document_translation', $user, $request->ip());

        $documentTranslation->update([
            'status' => DocumentTranslation::STATUS_QUEUED,
            'progress' => 0,
            'error_message' => null,
            'started_at' => null,
            'completed_at' => null,
        ]);

        ProcessDocumentTranslation::dispatch($documentTranslation->id);

        // Refresh so environments running the sync queue immediately show the result.
        $documentTranslation->refresh()->load('document');

        return $this->ok([
            'translation' => (new DocumentTranslationResource($documentTranslation, true))->resolve(),
        ], [], 202);
    }
}
