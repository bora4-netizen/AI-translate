<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\VoiceRecordResource;
use App\Models\VoiceRecord;
use App\Models\VoiceSession;
use App\Services\FileStorageService;
use App\Services\VoiceTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VoiceController extends ApiController
{
    public function __construct(
        protected VoiceTranslationService $voice,
        protected FileStorageService $files,
    ) {}

    public function translate(Request $request): JsonResponse
    {
        $maxKb = (int) config('linguaai.stt.max_upload_kb', 25600);

        $data = $request->validate([
            'audio' => ['required', 'file', 'max:'.$maxKb],
            'target_language' => ['required', 'string', 'max:20'],
            'source_language' => ['nullable', 'string', 'max:20'],
            'mode' => ['nullable', 'string', Rule::in(['single', 'conversation'])],
            'session_uuid' => ['nullable', 'uuid'],
            'speaker_label' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $this->authUser($request);

        $record = $this->voice->translateVoice(
            audio: $request->file('audio'),
            targetLanguage: $data['target_language'],
            sourceLanguage: $data['source_language'] ?? 'auto',
            mode: $data['mode'] ?? 'single',
            sessionUuid: $data['session_uuid'] ?? null,
            speakerLabel: $data['speaker_label'] ?? null,
            user: $user,
            ip: $this->clientIp($request),
        );

        $record->load('session');

        return $this->created([
            'record' => (new VoiceRecordResource($record))->resolve(),
            'quota' => app(\App\Services\UsageTrackingService::class)->quotaSummary($user, $request->ip())['voice_translation'] ?? null,
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $paginator = VoiceSession::query()
            ->where('user_id', $user->id)
            ->withCount('records')
            ->with(['records' => fn ($q) => $q->orderBy('id')->limit(50)])
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 15))
            ->withQueryString();

        $items = collect($paginator->items())->map(fn (VoiceSession $session) => $this->sessionPayload($session));

        return $this->ok($items->all(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, VoiceSession $session): JsonResponse
    {
        $this->ensureOwner($session, $this->authUser($request));
        $session->load(['records' => fn ($q) => $q->orderBy('id')]);
        $session->loadCount('records');

        return $this->ok($this->sessionPayload($session));
    }

    public function destroy(Request $request, VoiceSession $session): JsonResponse
    {
        $this->ensureOwner($session, $this->authUser($request));

        $paths = [];

        foreach ($session->records()->get() as $record) {
            $paths[] = $record->input_path;
            $paths[] = $record->output_path;
        }

        $this->files->deleteMany(array_filter($paths));
        $session->delete();

        return $this->message('Voice session deleted.');
    }

    protected function sessionPayload(VoiceSession $session): array
    {
        return [
            'id' => $session->id,
            'session_uuid' => $session->session_uuid,
            'mode' => $session->mode,
            'source_language' => $session->source_language,
            'target_language' => $session->target_language,
            'status' => $session->status,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'created_at' => $session->created_at?->toIso8601String(),
            'records_count' => $session->records_count ?? $session->records->count(),
            'records' => $session->records->map(fn (VoiceRecord $record) => (new VoiceRecordResource($record->setRelation('session', $session)))->resolve())->all(),
        ];
    }
}
