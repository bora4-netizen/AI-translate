<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends ApiController
{
    public function __construct(
        protected AccountService $accounts,
        protected AuditService $audit,
        protected SettingsService $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with('settings')->withCount(['translations', 'usageLogs'])->orderByDesc('id');

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->orWhere('email', 'like', $like);
            });
        }

        if ($role = (string) $request->query('role', '')) {
            $query->where('role', $role);
        }

        if ($request->query('status') === 'active') {
            $query->where('is_active', true);
        } elseif ($request->query('status') === 'inactive') {
            $query->where('is_active', false);
        }

        $paginator = $query->paginate($this->perPage($request, 20))->withQueryString();

        $items = collect($paginator->items())->map(fn (User $user) => array_merge(
            (new UserResource($user))->resolve(),
            [
                'translations_count' => $user->translations_count,
                'usage_logs_count' => $user->usage_logs_count,
            ],
        ))->all();

        return $this->ok($items, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(User $user): JsonResponse
    {
        $user->load('settings')->loadCount(['translations', 'documents', 'usageLogs', 'favorites']);

        $payload = (new UserResource($user))->resolve();
        $payload['counts'] = [
            'translations' => $user->translations_count,
            'documents' => $user->documents_count,
            'favorites' => $user->favorites_count,
            'usage_logs' => $user->usage_logs_count,
        ];
        $payload['recent_usage'] = $user->usageLogs()->latest('id')->limit(10)->get()->map(fn ($log) => [
            'id' => $log->id,
            'feature' => $log->feature,
            'status' => $log->status,
            'provider' => $log->provider,
            'cost_usd' => round((float) $log->cost_usd, 6),
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all();

        return $this->ok($payload);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', Password::min(8)->letters()->numbers()],
            'role' => ['nullable', Rule::in(['user', 'admin'])],
            'is_active' => ['nullable', 'boolean'],
            'daily_quota' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create([
                'name' => trim(strip_tags($data['name'])),
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'role' => $data['role'] ?? 'user',
                'is_active' => $data['is_active'] ?? true,
                'daily_quota' => $data['daily_quota'] ?? null,
            ]);

            UserSetting::create(['user_id' => $user->id]);

            return $user;
        });

        $this->audit->log('admin.user_created', $this->authUser($request), $user, [
            'email' => $user->email,
            'role' => $user->role,
        ], $request);

        return $this->created((new UserResource($user->load('settings')))->resolve());
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $actor = $this->authUser($request);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', 'required', Rule::in(['user', 'admin'])],
            'is_active' => ['sometimes', 'boolean'],
            'daily_quota' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'password' => ['sometimes', 'nullable', 'string', Password::min(8)->letters()->numbers()],
        ]);

        if ($actor->id === $user->id) {
            if (array_key_exists('role', $data) && $data['role'] !== 'admin') {
                throw new ApiException('cannot_demote_self', 'You cannot remove your own administrator role.', 422);
            }

            if (array_key_exists('is_active', $data) && ! $data['is_active']) {
                throw new ApiException('cannot_disable_self', 'You cannot disable your own account.', 422);
            }
        }

        if ($user->isAdmin() && (($data['role'] ?? null) === 'user' || ($data['is_active'] ?? true) === false)) {
            $otherAdmins = User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->count();

            if ($otherAdmins === 0) {
                throw new ApiException('last_admin', 'At least one active administrator account must remain.', 422);
            }
        }

        if (isset($data['name'])) {
            $data['name'] = trim(strip_tags($data['name']));
        }

        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }

        if (array_key_exists('password', $data) && blank($data['password'])) {
            unset($data['password']);
        }

        $passwordChanged = isset($data['password']);

        $user->fill($data);
        $user->save();

        if ($passwordChanged) {
            // Force the user to sign in again everywhere after an admin reset.
            $user->tokens()->delete();
        }

        $changes = array_keys($data);
        if ($passwordChanged) {
            $changes = array_values(array_diff($changes, ['password']));
            $changes[] = 'password';
        }

        $this->audit->log('admin.user_updated', $actor, $user, ['fields' => $changes], $request);

        return $this->ok((new UserResource($user->fresh()->load('settings')))->resolve());
    }

    public function revokeTokens(Request $request, User $user): JsonResponse
    {
        $count = $user->tokens()->count();
        $user->tokens()->delete();

        $this->audit->log('admin.user_tokens_revoked', $this->authUser($request), $user, ['count' => $count], $request);

        return $this->message('User sessions revoked.', ['revoked' => $count]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $actor = $this->authUser($request);

        if ($actor->id === $user->id) {
            throw new ApiException('cannot_delete_self', 'You cannot delete your own account from the admin panel.', 422);
        }

        if ($user->isAdmin() && User::where('role', 'admin')->where('id', '!=', $user->id)->count() === 0) {
            throw new ApiException('last_admin', 'The last administrator account cannot be deleted.', 422);
        }

        $this->audit->log('admin.user_deleted', $actor, $user, ['email' => $user->email, 'name' => $user->name], $request);
        $this->accounts->deleteAccount($user);

        return $this->message('User and all associated data have been deleted.');
    }
}
