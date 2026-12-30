<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_register_and_receives_token_with_default_settings(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Sokha Chan',
            'email' => 'Sokha@Example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'sokha@example.com')
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.user.settings.preferred_source_language', 'auto')
            ->assertJsonPath('data.user.settings.preferred_target_language', 'en')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('users', ['email' => 'sokha@example.com', 'role' => 'user', 'is_active' => 1]);
        $this->assertDatabaseHas('user_settings', ['user_id' => $response->json('data.user.id')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.register']);
    }

    public function test_registration_validates_input_and_duplicate_email(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'A',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['message', 'details' => ['name', 'email', 'password']]]);

        $existing = $this->makeUser(['email' => 'taken@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Another User',
            'email' => 'taken@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertStatus(422)->assertJsonPath('error.details.email.0', 'The email has already been taken.');
    }

    public function test_registration_requires_mixed_case_and_numbers_when_strong_passwords_enabled(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Password User',
            'email' => 'weak@example.com',
            'password' => 'alllowercase123',
            'password_confirmation' => 'alllowercase123',
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['password']]]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Strong Password User',
            'email' => 'strong@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertCreated();
    }

    public function test_registration_can_be_disabled_by_admin_setting(): void
    {
        SystemSetting::setValue('features.registration', false, 'features', 'boolean');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertStatus(403)->assertJsonPath('error.code', 'registration_disabled');

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
    }

    public function test_user_can_login_and_receives_working_token(): void
    {
        $user = $this->makeUser(['email' => 'dara@example.com']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'DARA@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'dara@example.com');

        $token = $response->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'dara@example.com')
            ->assertJsonPath('data.is_admin', false);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_login_rejects_wrong_credentials_and_disabled_accounts(): void
    {
        $user = $this->makeUser(['email' => 'user@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'user@example.com', 'password' => 'WrongPass123'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['email']]]);

        $user->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => 'user@example.com', 'password' => 'Password123!'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'account_disabled');
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        $this->makeUser(['email' => 'throttle@example.com']);

        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'throttle@example.com', 'password' => 'WrongPass123'])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'throttle@example.com', 'password' => 'WrongPass123'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited');
    }

    public function test_unauthenticated_api_requests_receive_json_401_even_without_accept_header(): void
    {
        $this->get('/api/v1/translations')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer invalid-token'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = $this->makeUser();
        $tokenA = $this->tokenFor($user);
        $tokenB = $this->tokenFor($user);

        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$tokenA)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.$tokenB)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_user_can_update_profile_and_password(): void
    {
        $user = $this->makeUser(['email' => 'old@example.com']);
        $headers = $this->bearer($user);
        $otherDevice = $this->tokenFor($user);

        $this->withHeaders($headers)->patchJson('/api/v1/auth/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
        ])->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.com');

        // Wrong current password
        $this->withHeaders($headers)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'WrongPass123',
            'password' => 'EvenStronger456',
            'password_confirmation' => 'EvenStronger456',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['current_password']]]);

        // Correct current password
        $this->withHeaders($headers)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Password123!',
            'password' => 'EvenStronger456',
            'password_confirmation' => 'EvenStronger456',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('EvenStronger456', $user->password));

        // Other device token revoked, current token still valid
        $this->withHeader('Authorization', 'Bearer '.$otherDevice)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_user_can_delete_own_account_with_password_confirmation(): void
    {
        $user = $this->makeUser(['email' => 'delete-me@example.com']);
        $headers = $this->bearer($user);

        $translation = Translation::create([
            'user_id' => $user->id,
            'source_language' => 'en',
            'target_language' => 'km',
            'source_text' => 'Hello',
            'translated_text' => 'សួស្តី',
            'mode' => 'standard',
            'provider' => 'openai',
            'model' => 'fake',
            'feature' => 'text_translation',
            'word_count' => 1,
            'character_count' => 5,
        ]);

        $this->withHeaders($headers)->deleteJson('/api/v1/auth/account', [
            'password' => 'WrongPass123',
            'confirm' => true,
        ])->assertStatus(422);

        $this->withHeaders($headers)->deleteJson('/api/v1/auth/account', [
            'password' => 'Password123!',
            'confirm' => false,
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['confirm']]]);

        $this->withHeaders($headers)->deleteJson('/api/v1/auth/account', [
            'password' => 'Password123!',
            'confirm' => true,
        ])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('translations', ['id' => $translation->id]);
        $this->assertDatabaseMissing('user_settings', ['user_id' => $user->id]);
    }
}
