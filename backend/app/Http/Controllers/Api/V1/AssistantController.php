<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Http\Resources\TranslationResource;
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

        $query = AiConversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id');

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhereHas('messages', fn ($m) => $m->where('content', 'like', $like));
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
        );

        $conversation->load(['contextTranslation', 'messages']);

        return $this->created((new AiConversationResource($conversation))->resolve());
    }

    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($conversation, $user);
        $conversation->load(['messages' => fn ($q) => $q->orderBy('id'), 'contextTranslation']);

        return $this->ok((new AiConversationResource($conversation))->resolve());
    }

    public function update(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($conversation, $user);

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
        $this->ensureOwner($conversation, $user);
        $conversation->delete();

        return $this->message('Conversation deleted.');
    }

    public function sendMessage(Request $request, AiConversation $conversation): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($conversation, $user);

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
}
