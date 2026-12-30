<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends ApiController
{
    public function __construct(
        protected SettingsService $settings,
        protected AuditService $audit,
        protected AccountService $accounts,
    ) {}

    public function register(Request $request): JsonResponse
    {
        if (! $this->settings->featureEnabled('registration')) {
            throw new ApiException('registration_disabled', 'New account registration is currently disabled.', 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', $this->passwordRule()],
        ]);

        $user = User::create([
            'name' => trim(strip_tags($data['name'])),
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'role' => 'user',
            'is_active' => true,
        ]);

        UserSetting::create(['user_id' => $user->id]);

        $token = $user->createToken('api', ['*'])->plainTextToken;

        $this->audit->log('auth.register', $user, $user, [], $request);

        return $this->created([
            'user' => (new UserResource($user->load('settings')))->resolve(),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', mb_strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if (! $user->is_active) {
            throw new ApiException('account_disabled', 'Your account has been disabled. Please contact an administrator.', 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('api', ['*'])->plainTextToken;

        $this->audit->log('auth.login', $user, $user, [], $request);

        return $this->ok([
            'user' => (new UserResource($user->load('settings')))->resolve(),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->authUser($request);
        $user->load('settings');

        return $this->ok((new UserResource($user))->resolve());
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        if ($user) {
            $this->audit->log('auth.logout', $user, null, [], $request);
        }

        return $this->message('You have been signed out.');
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'avatar_url' => ['nullable', 'string', 'max:2048', 'url'],
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim(strip_tags($data['name']));
        }

        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }

        $user->fill($data);
        $user->save();

        $this->audit->log('auth.profile_updated', $user, $user, ['fields' => array_keys($data)], $request);

        return $this->ok((new UserResource($user->fresh()->load('settings')))->resolve());
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', $this->passwordRule()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill(['password' => $data['password']])->save();

        // Revoke all other sessions/tokens, keep the current one active.
        $currentId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        $this->audit->log('auth.password_changed', $user, $user, [], $request);

        return $this->message('Your password has been updated.');
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        $data = $request->validate([
            'password' => ['required', 'string'],
            'confirm' => ['accepted'],
        ]);

        if (! Hash::check($data['password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => ['The password is incorrect.'],
            ]);
        }

        if ($user->isAdmin() && User::where('role', 'admin')->where('id', '!=', $user->id)->count() === 0) {
            throw new ApiException('last_admin', 'The last administrator account cannot be deleted.', 422);
        }

        $this->audit->log('account.deleted_self', $user, null, ['email' => $user->email], $request);
        $this->accounts->deleteAccount($user);

        return $this->message('Your account and all associated data have been permanently deleted.');
    }

    protected function passwordRule(): Password
    {
        $rule = Password::min(8)->letters()->numbers();

        if ($this->settings->security('require_strong_passwords', true)) {
            $rule = Password::min(8)->letters()->mixedCase()->numbers();
        }

        return $rule;
    }
}
