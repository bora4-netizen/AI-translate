<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\FeedbackResource;
use App\Models\Feedback;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeedbackController extends ApiController
{
    public function __construct(protected AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Feedback::query()->with('user')->orderByDesc('id');

        if ($status = (string) $request->query('status', '')) {
            $query->where('status', $status);
        }

        if ($category = (string) $request->query('category', '')) {
            $query->where('category', $category);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('subject', 'like', $like)
                    ->orWhere('message', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $paginator = $query->paginate($this->perPage($request, 20))->withQueryString();

        return $this->paginated($paginator, FeedbackResource::class);
    }

    public function update(Request $request, Feedback $feedback): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(['new', 'reviewing', 'resolved', 'archived'])],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $feedback->update($data);
        $this->audit->log('admin.feedback_updated', $this->authUser($request), $feedback, ['fields' => array_keys($data)], $request);
        $feedback->load('user');

        return $this->ok((new FeedbackResource($feedback))->resolve());
    }

    public function destroy(Request $request, Feedback $feedback): JsonResponse
    {
        $this->audit->log('admin.feedback_deleted', $this->authUser($request), $feedback, ['subject' => $feedback->subject], $request);
        $feedback->delete();

        return $this->message('Feedback deleted.');
    }
}
