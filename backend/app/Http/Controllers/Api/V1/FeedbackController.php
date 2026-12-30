<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\FeedbackResource;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeedbackController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'category' => ['nullable', Rule::in(['bug', 'feature', 'translation_quality', 'performance', 'other'])],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:5', 'max:5000'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'email' => ['nullable', 'email', 'max:255'],
            'page_url' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:255'], // honeypot
        ]);

        // Honeypot field filled → pretend success without storing spam.
        if (! empty($data['website'])) {
            return $this->message('Thank you for your feedback!');
        }

        $feedback = Feedback::create([
            'user_id' => $user?->id,
            'email' => $data['email'] ?? $user?->email,
            'category' => $data['category'] ?? 'other',
            'subject' => trim(strip_tags($data['subject'])),
            'message' => trim($data['message']),
            'rating' => $data['rating'] ?? null,
            'status' => 'new',
            'page_url' => $data['page_url'] ?? null,
            'ip_address' => $this->clientIp($request),
        ]);

        return $this->created((new FeedbackResource($feedback))->resolve());
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $paginator = Feedback::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 15))
            ->withQueryString();

        return $this->paginated($paginator, FeedbackResource::class);
    }
}
