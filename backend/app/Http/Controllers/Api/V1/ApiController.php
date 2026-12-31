<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['success' => true, 'data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    protected function created(mixed $data = null, array $meta = []): JsonResponse
    {
        return $this->ok($data, $meta, 201);
    }

    protected function message(string $message, mixed $data = null): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }

    protected function paginated($paginator, $resourceClass, array $resourceArgs = []): JsonResponse
    {
        $items = collect($paginator->items())->map(fn ($item) => (new $resourceClass($item, ...$resourceArgs))->resolve());

        return $this->ok($items->all(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ]);
    }

    protected function authUser(Request $request): ?User
    {
        /** @var User|null $user */
        $user = $request->user('sanctum');

        return $user;
    }

    protected function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        return max(1, min($max, (int) $request->query('per_page', $default)));
    }

    protected function likePattern(string $search): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);

        return '%'.$escaped.'%';
    }

    protected function whereLike($query, string $column, string $search, string $boolean = 'and'): void
    {
        $query->whereRaw($column." LIKE ? ESCAPE '!'", [$this->likePattern($search)], $boolean);
    }

    protected function clientIp(Request $request): string
    {
        return (string) $request->ip();
    }

    /**
     * Ensure the given model belongs to the user, hiding other users' records
     * behind a 404 so resource existence is not leaked.
     */
    protected function ensureOwner(?object $model, ?User $user, string $column = 'user_id'): void
    {
        if (! $model || ! $user || (int) ($model->{$column} ?? 0) !== (int) $user->id) {
            throw new ApiException('not_found', 'The requested resource was not found.', 404);
        }
    }
}
