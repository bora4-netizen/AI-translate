<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Services\AIAssistantService;
use App\Services\UsageTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssistantController extends ApiController
{
    public function __construct(
        protected AIAssistantService $assistant,
        protected UsageTrackingService $usage,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $query = AiConversation::query()->orderByDesc('id');
        if ($user) {
            $query->where('user_id', $user->id);
        } else {
            $query->whereNull('user_id')->where('guest_ip', $this->clientIp($request));
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $this->whereLike($q, 'title', $search);
                $q->orWhereHas('messages', fn ($m) => $this->whereLike($m, 'content', $search));
            });
        }

        $paginator = $query->paginate($this->perPage($request, 20))->withQueryString();

        return $this->paginated($paginator, AiConversationResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'context_translation_id' => ['nullable', 'integer'],
        ]);

        $conversation = $this->assistant->createConversation(
            $user,
            $data['title'] ?? null,
            isset($data['context_translation_id']) ? (int) $data['context_translation_id'] : null,
            $this->clientIp($request),
        );

        $conversation->load(['contextTranslation', 'messages']);

        return $this->created((new AiConversationResource($conversation))->resolve());
    }

    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureConversationOwner($request, $conversation, $user);
        $conversation->load(['messages' => fn ($q) => $q->orderBy('id'), 'contextTranslation']);

        return $this->ok((new AiConversationResource($conversation))->resolve());
    }

    public function update(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureConversationOwner($request, $conversation, $user);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim(strip_tags($data['title']));
        $conversation->update(['title' => $title !== '' ? $title : 'New conversation']);

        return $this->ok((new AiConversationResource($conversation->fresh()))->resolve());
    }

    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureConversationOwner($request, $conversation, $user);
        $conversation->delete();

        return $this->message('Conversation deleted.');
    }

    public function sendMessage(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureConversationOwner($request, $conversation, $user);

        $maxChars = (int) config('linguaai.limits.assistant_message_max_chars', 6000);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.$maxChars],
        ]);

        $result = $this->assistant->sendMessage($user, $conversation, $data['message'], $this->clientIp($request));

        $conversation = $result['conversation']->load('contextTranslation');

        return $this->created([
            'conversation' => (new AiConversationResource($conversation))->resolve(),
            'user_message' => (new AiMessageResource($result['user_message']))->resolve(),
            'assistant_message' => (new AiMessageResource($result['assistant_message']))->resolve(),
            'quota' => $this->usage->quotaSummary($user, $request->ip())['assistant'] ?? null,
        ]);
    }

    private function ensureConversationOwner(Request $request, AiConversation $conversation, ?\App\Models\User $user): void
    {
        if ($user) {
            $this->ensureOwner($conversation, $user);
            return;
        }

        if ($conversation->user_id !== null || $conversation->guest_ip !== $this->clientIp($request)) {
            throw new \App\Exceptions\ApiException('not_found', 'The requested resource was not found.', 404);
        }
    }
}
