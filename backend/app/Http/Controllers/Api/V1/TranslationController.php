<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\TranslationResource;
use App\Models\Favorite;
use App\Models\Translation;
use App\Services\AuditService;
use App\Services\FileStorageService;
use App\Services\SettingsService;
use App\Services\TextToSpeechService;
use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class TranslationController extends ApiController
{
    public function __construct(
        protected TranslationService $translator,
        protected TextToSpeechService $tts,
        protected FileStorageService $files,
        protected SettingsService $settings,
        protected AuditService $audit,
    ) {}

    public function translate(Request $request): JsonResponse
    {
        $maxChars = (int) config('linguaai.limits.text_max_chars', 10000);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.$maxChars],
            'source_language' => ['required', 'string', 'max:20'],
            'target_language' => ['required', 'string', 'max:20'],
            'mode' => ['nullable', 'string', Rule::in(TranslationService::MODES)],
            'alternatives' => ['nullable', 'boolean'],
            'grammar_correction' => ['nullable', 'boolean'],
            'explain_words' => ['nullable', 'boolean'],
            'context' => ['nullable', 'string', 'max:300'],
        ]);

        $user = $this->authUser($request);

        $result = $this->translator->translateText(
            text: $data['text'],
            source: $data['source_language'],
            target: $data['target_language'],
            options: [
                'mode' => $data['mode'] ?? 'standard',
                'alternatives' => (bool) ($data['alternatives'] ?? false),
                'grammar_correction' => (bool) ($data['grammar_correction'] ?? false),
                'explain_words' => (bool) ($data['explain_words'] ?? false),
                'context' => $data['context'] ?? null,
            ],
            user: $user,
            ip: $this->clientIp($request),
            feature: 'text_translation',
            persist: true,
            billable: true,
        );

        $translation = $result->translation->load('favorites');

        $warnings = array_values(array_filter($result->warnings, fn ($w) => ! is_string($w) || ! str_contains($w, '_')));

        return $this->ok([
            'translation' => (new TranslationResource($translation))->resolve(),
            'warnings' => $warnings,
            'detected_source_language' => $translation->source_language,
            'quota' => $this->quotaSnapshot($user, $request, 'text_translation'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $query = Translation::query()
            ->where('user_id', $user->id)
            ->with('favorites')
            ->orderByDesc('id');

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('source_text', 'like', $like)
                    ->orWhere('translated_text', 'like', $like);
            });
        }

        if ($source = (string) $request->query('source_language', '')) {
            $query->where('source_language', $source);
        }

        if ($target = (string) $request->query('target_language', '')) {
            $query->where('target_language', $target);
        }

        if ($mode = (string) $request->query('mode', '')) {
            $query->where('mode', $mode);
        }

        if ($request->boolean('favorites_only')) {
            $query->whereHas('favorites', fn ($q) => $q->where('user_id', $user->id));
        }

        $paginator = $query->paginate($this->perPage($request, 20))->withQueryString();

        return $this->paginated($paginator, TranslationResource::class);
    }

    public function show(Request $request, Translation $translation): JsonResponse
    {
        $this->ensureOwner($translation, $this->authUser($request));
        $translation->load('favorites');

        return $this->ok((new TranslationResource($translation))->resolve());
    }

    public function destroy(Request $request, Translation $translation): JsonResponse
    {
        $this->ensureOwner($translation, $this->authUser($request));
        $translation->delete();

        return $this->message('Translation deleted.');
    }

    public function favorite(Request $request, Translation $translation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($translation, $user);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $favorite = Favorite::firstOrCreate(
            ['user_id' => $user->id, 'translation_id' => $translation->id],
            ['note' => $data['note'] ?? null],
        );

        if (($data['note'] ?? null) !== null) {
            $favorite->update(['note' => $data['note']]);
        }

        return $this->created([
            'id' => $favorite->id,
            'translation_id' => $favorite->translation_id,
            'note' => $favorite->note,
            'created_at' => $favorite->created_at?->toIso8601String(),
        ]);
    }

    public function unfavorite(Request $request, Translation $translation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($translation, $user);

        Favorite::where('user_id', $user->id)->where('translation_id', $translation->id)->delete();

        return $this->message('Removed from favorites.');
    }

    public function speak(Request $request): JsonResponse
    {
        $maxChars = (int) config('linguaai.tts.max_chars', 4000);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.$maxChars],
            'language' => ['required', 'string', 'max:20'],
            'voice' => ['nullable', 'string', Rule::in((array) config('linguaai.tts.voices', []))],
        ]);

        $user = $this->authUser($request);

        $speech = $this->tts->synthesize(
            text: $data['text'],
            language: $data['language'],
            voice: $data['voice'] ?? null,
            user: $user,
            ip: $this->clientIp($request),
            feature: 'text_to_speech',
            billable: true,
            meta: ['context' => 'tts_endpoint'],
        );

        $path = $this->files->storeContents($speech->audio, 'tts', $speech->format);

        return $this->ok([
            'audio_url' => $this->files->temporarySignedUrl('files.tts', ['path' => $path], 30),
            'expires_at' => $this->files->expiresAt(30),
            'format' => $speech->format,
            'mime_type' => $speech->mimeType,
            'characters' => $speech->characters,
            'provider' => $speech->provider,
            'model' => $speech->model,
            'quota' => $this->quotaSnapshot($user, $request, 'text_to_speech'),
        ]);
    }

    /**
     * @return array{used: int, limit: int, remaining: int}|null
     */
    protected function quotaSnapshot($user, Request $request, string $feature): ?array
    {
        $summary = app(\App\Services\UsageTrackingService::class)->quotaSummary($user, $request->ip());

        return $summary[$feature] ?? null;
    }
}
