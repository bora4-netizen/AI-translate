<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\TranslationResource;
use App\Models\Favorite;
use App\Models\Translation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $paginator = Favorite::query()
            ->where('user_id', $user->id)
            ->with(['translation.favorites'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 20))
            ->withQueryString();

        $items = collect($paginator->items())->map(fn (Favorite $favorite) => $this->payload($favorite))->all();

        return $this->ok($items, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'translation_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $translation = Translation::find($data['translation_id']);
        $this->ensureOwner($translation, $user);

        $favorite = Favorite::firstOrCreate(
            ['user_id' => $user->id, 'translation_id' => $translation->id],
            ['note' => $data['note'] ?? null],
        );

        if (array_key_exists('note', $data)) {
            $favorite->update(['note' => $data['note']]);
        }

        $favorite->setRelation('translation', $translation->load('favorites'));

        return $this->created($this->payload($favorite));
    }

    public function update(Request $request, Favorite $favorite): JsonResponse
    {
        $user = $this->authUser($request);
        $this->ensureOwner($favorite, $user);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $favorite->update(['note' => $data['note'] ?? null]);
        $favorite->load('translation.favorites');

        return $this->ok($this->payload($favorite));
    }

    public function destroy(Request $request, Favorite $favorite): JsonResponse
    {
        $this->ensureOwner($favorite, $this->authUser($request));
        $favorite->delete();

        return $this->message('Removed from favorites.');
    }

    protected function payload(Favorite $favorite): array
    {
        return [
            'id' => $favorite->id,
            'note' => $favorite->note,
            'created_at' => $favorite->created_at?->toIso8601String(),
            'translation' => $favorite->translation
                ? (new TranslationResource($favorite->translation))->resolve()
                : null,
        ];
    }
}
