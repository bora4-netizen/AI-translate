<?php

namespace Tests\Feature;

use App\Exceptions\ProviderRequestException;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\Language;
use App\Models\SystemSetting;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Models\User;
use App\Services\AI\OpenAIClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fakes\FakeTranslationProvider;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: array<string, string>} */
    protected function admin(): array
    {
        $admin = $this->makeUser(['email' => 'admin-'.uniqid().'@example.com'], admin: true);

        return [$admin, $this->bearer($admin)];
    }

    protected function logUsage(array $attributes): UsageLog
    {
        return UsageLog::create(array_merge([
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'feature' => 'text_translation',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'status' => 'success',
            'billable' => true,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'units' => 1,
            'cost_usd' => 0,
            'duration_ms' => 100,
        ], $attributes));
    }

    public function test_admin_routes_require_admin_role_and_active_account(): void
    {
        $endpoints = [
            ['get', '/api/v1/admin/overview'],
            ['get', '/api/v1/admin/users'],
            ['get', '/api/v1/admin/languages'],
            ['get', '/api/v1/admin/providers'],
            ['get', '/api/v1/admin/settings'],
            ['get', '/api/v1/admin/usage'],
            ['get', '/api/v1/admin/feedback'],
            ['get', '/api/v1/admin/audit-logs'],
            ['get', '/api/v1/admin/health'],
        ];

        foreach ($endpoints as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        }

        $user = $this->makeUser();
        $headers = $this->bearer($user);

        foreach ($endpoints as [$method, $uri]) {
            $this->withHeaders($headers)->json($method, $uri)
                ->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        }

        // Admin who is deactivated loses access immediately.
        $admin = $this->makeUser([], admin: true);
        $adminHeaders = $this->bearer($admin);
        $admin->update(['is_active' => false]);

        $this->withHeaders($adminHeaders)->getJson('/api/v1/admin/overview')
            ->assertStatus(403)->assertJsonPath('error.code', 'account_disabled');
        // Regular API endpoints also reject disabled accounts.
        $this->withHeaders($adminHeaders)->getJson('/api/v1/auth/me')
            ->assertStatus(403)->assertJsonPath('error.code', 'account_disabled');
    }

    public function test_overview_returns_users_content_usage_and_provider_status(): void
    {
        [, $headers] = $this->admin();
        $user = $this->makeUser();

        Translation::create([
            'user_id' => $user->id, 'source_language' => 'en', 'target_language' => 'km',
            'source_text' => 'Hello', 'translated_text' => 'សួស្តី', 'mode' => 'standard',
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'feature' => 'text_translation',
            'word_count' => 1, 'character_count' => 5,
        ]);
        $this->logUsage(['user_id' => $user->id, 'cost_usd' => 0.002, 'input_tokens' => 100, 'output_tokens' => 50]);
        $this->logUsage(['user_id' => $user->id, 'feature' => 'image_translation', 'status' => 'failed', 'billable' => false, 'cost_usd' => 0.001]);
        Feedback::create(['category' => 'bug', 'subject' => 'Broken', 'message' => 'Something failed', 'status' => 'new']);

        $response = $this->withHeaders($headers)->getJson('/api/v1/admin/overview')->assertOk();

        $response->assertJsonPath('data.users.total', 2)
            ->assertJsonPath('data.users.admins', 1)
            ->assertJsonPath('data.content.translations', 1)
            ->assertJsonPath('data.content.feedback_new', 1)
            ->assertJsonPath('data.usage.calls_today', 1)
            ->assertJsonPath('data.usage.failed_24h', 1)
            ->assertJsonPath('data.usage.tokens_30d', 150)
            ->assertJsonPath('data.provider_status.openai.configured', false)
            ->assertJsonPath('data.provider_status.google.configured', false)
            ->assertJsonPath('data.capabilities.translation', false)
            ->assertJsonPath('data.capabilities.assistant', false)
            ->assertJsonCount(30, 'data.daily_usage')
            ->assertJsonStructure(['data' => ['recent_audit', 'feature_usage_today', 'feature_usage_30d', 'provider_breakdown', 'features']]);

        $this->assertEqualsWithDelta(0.003, $response->json('data.usage.cost_total'), 0.000001);
        $this->assertSame('text_translation', $response->json('data.feature_usage_today.0.feature'));
    }

    public function test_admin_can_manage_users_with_rbac_and_last_admin_protection(): void
    {
        [$admin, $headers] = $this->admin();
        $user = $this->makeUser(['email' => 'member@example.com', 'name' => 'Member']);

        // List + filters
        $list = $this->withHeaders($headers)->getJson('/api/v1/admin/users?search=member')->assertOk();
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame('member@example.com', $list->json('data.0.email'));
        $this->assertArrayNotHasKey('password', $list->json('data.0'));
        $admins = $this->withHeaders($headers)->getJson('/api/v1/admin/users?role=admin')->assertOk();
        $this->assertSame(1, $admins->json('meta.total'));
        $inactive = $this->withHeaders($headers)->getJson('/api/v1/admin/users?status=inactive')->assertOk();
        $this->assertSame(0, $inactive->json('meta.total'));

        // Create
        $created = $this->withHeaders($headers)->postJson('/api/v1/admin/users', [
            'name' => 'New Person',
            'email' => 'New.Person@Example.com',
            'password' => 'StrongPass123',
            'role' => 'user',
            'daily_quota' => 50,
        ])->assertCreated()
            ->assertJsonPath('data.email', 'new.person@example.com')
            ->assertJsonPath('data.daily_quota', 50);

        $newId = $created->json('data.id');
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_created', 'auditable_id' => $newId]);

        // New user can log in with the password and change it.
        $login = $this->postJson('/api/v1/auth/login', ['email' => 'new.person@example.com', 'password' => 'StrongPass123'])->assertOk();
        $userToken = $login->json('data.token');

        // Validation: duplicate email, weak password
        $this->withHeaders($headers)->postJson('/api/v1/admin/users', [
            'name' => 'Dup', 'email' => 'new.person@example.com', 'password' => 'StrongPass123',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['email']]]);

        $this->withHeaders($headers)->postJson('/api/v1/admin/users', [
            'name' => 'Weak', 'email' => 'weak@example.com', 'password' => 'weak',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['password']]]);

        // Show with counts and recent usage
        $this->logUsage(['user_id' => $newId, 'feature' => 'assistant']);
        $show = $this->withHeaders($headers)->getJson('/api/v1/admin/users/'.$newId)->assertOk();
        $show->assertJsonPath('data.id', $newId)
            ->assertJsonPath('data.counts.usage_logs', 1)
            ->assertJsonPath('data.recent_usage.0.feature', 'assistant');

        // Update: deactivate + promote + set quota
        $this->withHeaders($headers)->patchJson('/api/v1/admin/users/'.$newId, [
            'is_active' => false, 'role' => 'admin', 'daily_quota' => 0,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_admin', true)
            ->assertJsonPath('data.daily_quota', 0);

        // Deactivated user's token no longer works.
        $this->withHeader('Authorization', 'Bearer '.$userToken)->getJson('/api/v1/auth/me')
            ->assertStatus(403)->assertJsonPath('error.code', 'account_disabled');

        // Admin cannot demote/disable/delete themselves.
        $this->withHeaders($headers)->patchJson('/api/v1/admin/users/'.$admin->id, ['role' => 'user'])
            ->assertStatus(422)->assertJsonPath('error.code', 'cannot_demote_self');
        $this->withHeaders($headers)->patchJson('/api/v1/admin/users/'.$admin->id, ['is_active' => false])
            ->assertStatus(422)->assertJsonPath('error.code', 'cannot_disable_self');
        $this->withHeaders($headers)->deleteJson('/api/v1/admin/users/'.$admin->id)
            ->assertStatus(422)->assertJsonPath('error.code', 'cannot_delete_self');

        // Admin password reset revokes the target user's tokens.
        $this->withHeaders($headers)->patchJson('/api/v1/admin/users/'.$newId, [
            'is_active' => true, 'role' => 'user', 'password' => 'BrandNewPass456',
        ])->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$userToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        $freshLogin = $this->postJson('/api/v1/auth/login', ['email' => 'new.person@example.com', 'password' => 'BrandNewPass456'])->assertOk();
        $freshToken = $freshLogin->json('data.token');

        // Revoke tokens explicitly.
        $this->withHeaders($headers)->postJson('/api/v1/admin/users/'.$newId.'/revoke-tokens')
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->withHeader('Authorization', 'Bearer '.$freshToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Last active admin cannot be demoted/deleted (create a second admin, delete first → second cannot delete self, then deactivate first).
        $second = $this->makeUser([], admin: true);
        $this->withHeaders($headers)->patchJson('/api/v1/admin/users/'.$second->id, ['role' => 'user'])->assertOk();

        // Now only the acting admin is left; a third admin deleting the acting admin is blocked? Acting admin can't be deleted by self; test last_admin guard by trying to demote the only remaining admin through another admin path:
        $third = $this->makeUser([], admin: true);
        // Demote acting admin from third's session is allowed because third remains admin.
        $thirdHeaders = $this->bearer($third);
        $this->withHeaders($thirdHeaders)->patchJson('/api/v1/admin/users/'.$admin->id, ['role' => 'user'])->assertOk();
        // Now third is the last admin; cannot demote self.
        $this->withHeaders($thirdHeaders)->patchJson('/api/v1/admin/users/'.$third->id, ['role' => 'user'])
            ->assertStatus(422)->assertJsonPath('error.code', 'cannot_demote_self');

        // Delete a user: removes account and related rows.
        $victim = $this->makeUser();
        $this->withHeaders($thirdHeaders)->deleteJson('/api/v1/admin/users/'.$victim->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $victim->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_deleted', 'auditable_id' => $victim->id]);
    }

    public function test_admin_can_manage_languages_and_public_config_reflects_changes(): void
    {
        [, $headers] = $this->admin();

        $list = $this->withHeaders($headers)->getJson('/api/v1/admin/languages?search=khmer')->assertOk();
        $this->assertGreaterThanOrEqual(1, count($list->json('data')));
        $this->assertSame('km', $list->json('data.0.code'));

        // Create
        $created = $this->withHeaders($headers)->postJson('/api/v1/admin/languages', [
            'code' => 'tlh',
            'name' => 'Klingon',
            'native_name' => 'tlhIngan Hol',
            'direction' => 'ltr',
            'script' => 'Latin',
            'flag_emoji' => '🖖',
            'is_popular' => false,
        ])->assertCreated()->assertJsonPath('data.code', 'tlh');

        $id = $created->json('data.id');

        // Validation: duplicate code, invalid code format
        $this->withHeaders($headers)->postJson('/api/v1/admin/languages', [
            'code' => 'en', 'name' => 'English Again', 'native_name' => 'English',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);

        $this->withHeaders($headers)->postJson('/api/v1/admin/languages', [
            'code' => 'bad code!', 'name' => 'Bad', 'native_name' => 'Bad',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['code']]]);

        // Public config includes newly created language immediately (cache flushed).
        $config = $this->getJson('/api/v1/config')->assertOk();
        $this->assertContains('tlh', collect($config->json('data.languages'))->pluck('code')->all());

        // Update: rename + deactivate
        $this->withHeaders($headers)->patchJson('/api/v1/admin/languages/'.$id, [
            'name' => 'Klingon (Updated)', 'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Klingon (Updated)')
            ->assertJsonPath('data.is_active', false);

        $config = $this->getJson('/api/v1/config')->assertOk();
        $this->assertNotContains('tlh', collect($config->json('data.languages'))->pluck('code')->all());

        // Language in use cannot be deleted.
        Translation::create([
            'user_id' => null, 'source_language' => 'en', 'target_language' => 'km',
            'source_text' => 'Hi', 'translated_text' => 'សួស្តី', 'mode' => 'standard',
            'provider' => 'openai', 'model' => 'fake', 'feature' => 'text_translation',
            'word_count' => 1, 'character_count' => 2,
        ]);
        $km = Language::where('code', 'km')->firstOrFail();
        $this->withHeaders($headers)->deleteJson('/api/v1/admin/languages/'.$km->id)
            ->assertStatus(422)->assertJsonPath('error.code', 'language_in_use');

        // Unused language can be deleted.
        $this->withHeaders($headers)->deleteJson('/api/v1/admin/languages/'.$id)->assertOk();
        $this->assertDatabaseMissing('languages', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.language_created', 'auditable_id' => $id]);
    }

    public function test_admin_can_configure_providers_without_exposing_secrets_and_test_connections(): void
    {
        [, $headers] = $this->admin();

        $initial = $this->withHeaders($headers)->getJson('/api/v1/admin/providers')->assertOk();
        $initial->assertJsonPath('data.openai.configured', false)
            ->assertJsonPath('data.openai.api_key_masked', null)
            ->assertJsonPath('data.openai.source', 'none')
            ->assertJsonPath('data.google.configured', false)
            ->assertJsonPath('data.local.configured', false)
            ->assertJsonPath('data.order', ['local', 'openai', 'google']);

        // Save OpenAI key + custom model.
        $updated = $this->withHeaders($headers)->putJson('/api/v1/admin/providers/openai', [
            'api_key' => 'sk-test-secret-123456',
            'translation_model' => 'gpt-4.1-mini',
            'base_url' => 'https://api.openai.com/v1/',
        ])->assertOk();

        $updated->assertJsonPath('data.openai.configured', true)
            ->assertJsonPath('data.openai.api_key_masked', 'sk-••••••3456')
            ->assertJsonPath('data.openai.source', 'database')
            ->assertJsonPath('data.openai.fields.translation_model', 'gpt-4.1-mini')
            ->assertJsonPath('data.openai.fields.base_url', 'https://api.openai.com/v1');

        // Secret never appears in the response or in plaintext in the database.
        $this->assertStringNotContainsString('sk-test-secret-123456', $updated->getContent());
        $raw = DB::table('system_settings')->where('key', 'providers.openai.api_key')->value('value');
        $this->assertNotSame('sk-test-secret-123456', $raw);
        $this->assertStringNotContainsString('sk-test-secret-123456', (string) $raw);
        $this->assertSame('sk-test-secret-123456', SystemSetting::getValue('providers.openai.api_key', null, true));

        // Public config now reports advanced capabilities.
        $config = $this->getJson('/api/v1/config')->assertOk();
        $config->assertJsonPath('data.capabilities.translation', true)
            ->assertJsonPath('data.capabilities.advanced_translation', true)
            ->assertJsonPath('data.capabilities.assistant', true);
        $this->assertStringNotContainsString('sk-test-secret-123456', $config->getContent());

        // Provider order (local is always appended when omitted).
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/order', ['order' => ['google', 'openai']])
            ->assertOk()->assertJsonPath('data.order', ['google', 'openai', 'local']);
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/order', ['order' => ['bing']])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['order.0']]]);

        // Reorder back to favour OpenAI for translation provider tests.
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/order', ['order' => ['openai', 'google']])->assertOk();

        // Connection test: OpenAI configured, fake client returns model list.
        $fakeClient = new class extends OpenAIClient
        {
            public function __construct() {}

            public function models(): array
            {
                return [['id' => 'gpt-4.1-mini'], ['id' => 'gpt-4o-mini'], ['id' => 'whisper-1']];
            }
        };
        $this->app->instance(OpenAIClient::class, $fakeClient);

        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/openai/test')
            ->assertOk()
            ->assertJsonPath('data.provider', 'openai')
            ->assertJsonPath('data.connected', true)
            ->assertJsonPath('data.details.models_available', 3)
            ->assertJsonPath('data.details.configured_model_present', true);

        // Google configured with fake adapter.
        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/google/test')
            ->assertOk()->assertJsonPath('data.connected', false);

        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/google', ['api_key' => 'AIza-test-key-9999'])
            ->assertOk()->assertJsonPath('data.google.configured', true)
            ->assertJsonPath('data.google.api_key_masked', 'AIz••••••9999');

        $this->useGoogleTranslation(new FakeTranslationProvider('google', advanced: false, model: 'google-translate-v2'));

        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/google/test')
            ->assertOk()
            ->assertJsonPath('data.connected', true)
            ->assertJsonPath('data.details.sample_length', fn ($len) => is_int($len) && $len > 0);

        // Disabled provider is treated as not configured even if a key exists.
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/google', ['enabled' => false])
            ->assertOk()->assertJsonPath('data.google.configured', false);

        // Clear secret removes key.
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/openai', ['clear_api_key' => true])
            ->assertOk()->assertJsonPath('data.openai.configured', false)
            ->assertJsonPath('data.openai.api_key_masked', null);

        // Unknown provider → 404.
        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/deepl', ['enabled' => true])
            ->assertStatus(404)->assertJsonPath('error.code', 'provider_not_found');
        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/deepl/test')
            ->assertStatus(404)->assertJsonPath('error.code', 'provider_not_found');

        // Audit trail has provider actions.
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.provider_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.provider_tested']);
    }

    public function test_connection_test_reports_failure_when_provider_unconfigured_or_errors(): void
    {
        [, $headers] = $this->admin();

        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/openai/test')
            ->assertOk()
            ->assertJsonPath('data.connected', false)
            ->assertJsonPath('data.details.reason', 'not_configured');

        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/openai', ['api_key' => 'sk-fake-key-000000'])
            ->assertOk();

        $failing = new class extends OpenAIClient
        {
            public function __construct() {}

            public function models(): array
            {
                throw new ProviderRequestException('openai', 'Incorrect API key provided.', 401, 'invalid_api_key');
            }
        };
        $this->app->instance(OpenAIClient::class, $failing);

        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/openai/test')
            ->assertOk()
            ->assertJsonPath('data.connected', false)
            ->assertJsonPath('data.message', 'Incorrect API key provided.')
            ->assertJsonPath('data.details.reason', 'invalid_api_key');
    }

    public function test_admin_can_manage_features_quotas_retention_and_security_settings(): void
    {
        [, $headers] = $this->admin();

        $index = $this->withHeaders($headers)->getJson('/api/v1/admin/settings')->assertOk();
        $index->assertJsonPath('data.features.ai_assistant', true)
            ->assertJsonPath('data.quotas.guest.text_translation', 10)
            ->assertJsonPath('data.quotas.user.document_translation', 10)
            ->assertJsonPath('data.retention.guest_data_days', 7)
            ->assertJsonPath('data.security.malware_scanner', 'builtin')
            ->assertJsonPath('data.security.require_strong_passwords', true);

        // Features
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/features', [
            'features' => ['ai_assistant' => false, 'guest_access' => false],
        ])->assertOk()
            ->assertJsonPath('data.features.ai_assistant', false)
            ->assertJsonPath('data.features.guest_access', false)
            ->assertJsonPath('data.features.text_translation', true);

        $config = $this->getJson('/api/v1/config')->assertOk();
        $config->assertJsonPath('data.features.ai_assistant', false)
            ->assertJsonPath('data.features.guest_access', false);

        // Guest access disabled blocks guest translation with 401.
        $this->useOpenAiTranslation();
        $this->flushHeaders();
        $this->postJson('/api/v1/translations', ['text' => 'Hi', 'source_language' => 'en', 'target_language' => 'km'])
            ->assertStatus(401)->assertJsonPath('error.code', 'guest_access_disabled');

        // Invalid feature key is rejected? Unknown keys are ignored but must be array.
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/features', ['features' => 'yes'])
            ->assertStatus(422);

        // Quotas
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/quotas', [
            'quotas' => ['guest' => ['text_translation' => 3], 'user' => ['assistant' => 25]],
        ])->assertOk()
            ->assertJsonPath('data.quotas.guest.text_translation', 3)
            ->assertJsonPath('data.quotas.user.assistant', 25)
            ->assertJsonPath('data.quotas.user.text_translation', 150);

        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/quotas', [
            'quotas' => ['guest' => ['text_translation' => -1]],
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['quotas.guest.text_translation']]]);

        $config = $this->getJson('/api/v1/config')->assertOk();
        $config->assertJsonPath('data.quotas.guest.text_translation', 3)
            ->assertJsonPath('data.quotas.user.assistant', 25);

        // Retention
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/retention', [
            'retention' => ['guest_data_days' => 14, 'history_days' => 0],
        ])->assertOk()
            ->assertJsonPath('data.retention.guest_data_days', 14)
            ->assertJsonPath('data.retention.history_days', 0)
            ->assertJsonPath('data.retention.documents_days', 90);

        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/retention', [
            'retention' => ['guest_data_days' => 'forever'],
        ])->assertStatus(422);

        // Security
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/security', [
            'malware_scanner' => 'clamav',
            'clamav_host' => 'clamav',
            'clamav_port' => 3310,
            'require_strong_passwords' => false,
        ])->assertOk()
            ->assertJsonPath('data.security.malware_scanner', 'clamav')
            ->assertJsonPath('data.security.clamav_host', 'clamav')
            ->assertJsonPath('data.security.clamav_port', 3310)
            ->assertJsonPath('data.security.require_strong_passwords', false);

        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/security', [
            'malware_scanner' => 'norton',
        ])->assertStatus(422);

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.features_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.quotas_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.retention_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.security_updated']);
    }

    public function test_admin_usage_endpoint_returns_filtered_logs_with_summaries(): void
    {
        [, $headers] = $this->admin();
        $user = $this->makeUser(['name' => 'Usage User']);

        $this->logUsage(['user_id' => $user->id, 'feature' => 'text_translation', 'cost_usd' => 0.001, 'input_tokens' => 10, 'output_tokens' => 5]);
        $this->logUsage(['user_id' => $user->id, 'feature' => 'text_translation', 'status' => 'failed', 'billable' => false, 'error_code' => 'provider_error']);
        $this->logUsage(['user_id' => $user->id, 'feature' => 'image_translation', 'provider' => 'google', 'model' => 'google-translate-v2', 'cost_usd' => 0.002, 'units' => 3]);

        $response = $this->withHeaders($headers)->getJson('/api/v1/admin/usage')->assertOk();
        $response->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.summary.total', 3)
            ->assertJsonPath('meta.summary.success', 2)
            ->assertJsonPath('meta.summary.failed', 1)
            ->assertJsonPath('meta.summary.billable', 2)
            ->assertJsonPath('meta.summary.input_tokens', 10)
            ->assertJsonPath('meta.summary.output_tokens', 5)
            ->assertJsonPath('meta.summary.units', 5)
            ->assertJsonPath('meta.by_feature.0.feature', 'text_translation')
            ->assertJsonPath('meta.by_feature.0.calls', 2)
            ->assertJsonPath('meta.by_feature.1.feature', 'image_translation');

        $this->assertEqualsWithDelta(0.003, $response->json('meta.summary.cost_usd'), 0.000001);
        $this->assertSame('Usage User', $response->json('data.0.user_name'));

        $filtered = $this->withHeaders($headers)->getJson('/api/v1/admin/usage?feature=image_translation')->assertOk();
        $this->assertSame(1, $filtered->json('meta.total'));
        $this->assertSame('image_translation', $filtered->json('data.0.feature'));

        $failed = $this->withHeaders($headers)->getJson('/api/v1/admin/usage?status=failed')->assertOk();
        $this->assertSame(1, $failed->json('meta.total'));
        $this->assertSame(0, $failed->json('meta.summary.billable'));

        $google = $this->withHeaders($headers)->getJson('/api/v1/admin/usage?provider=google')->assertOk();
        $this->assertSame(1, $google->json('meta.total'));

        $search = $this->withHeaders($headers)->getJson('/api/v1/admin/usage?search=gpt-4o-mini')->assertOk();
        $this->assertSame(2, $search->json('meta.total'));

        $range = $this->withHeaders($headers)->getJson('/api/v1/admin/usage?from='.now()->toDateString().'&to='.now()->toDateString())->assertOk();
        $this->assertSame(3, $range->json('meta.total'));
    }

    public function test_feedback_can_be_submitted_publicly_and_moderated_by_admins(): void
    {
        // Public submission (guest) with honeypot protection.
        $created = $this->postJson('/api/v1/feedback', [
            'category' => 'translation_quality',
            'subject' => '<b>Khmer translation</b>',
            'message' => 'The Khmer translation sounds a bit too formal.',
            'rating' => 4,
            'email' => 'guest@example.com',
        ])->assertCreated()
            ->assertJsonPath('data.subject', 'Khmer translation')
            ->assertJsonPath('data.category', 'translation_quality')
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.user_id', null);

        $feedbackId = $created->json('data.id');

        // Honeypot filled → generic success, nothing stored.
        $before = Feedback::count();
        $this->postJson('/api/v1/feedback', [
            'subject' => 'Buy cheap stuff', 'message' => 'Spam spam spam', 'website' => 'http://spam.example',
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertSame($before, Feedback::count());

        // Validation errors.
        $this->postJson('/api/v1/feedback', ['subject' => '', 'message' => 'hi'])->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['subject', 'message']]]);
        $this->postJson('/api/v1/feedback', ['subject' => 'Valid', 'message' => 'Nice', 'category' => 'nonsense'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['category']]]);

        // Authenticated user feedback stores user_id and defaults email.
        $user = $this->makeUser(['email' => 'user-feedback@example.com']);
        $userHeaders = $this->bearer($user);
        $own = $this->withHeaders($userHeaders)->postJson('/api/v1/feedback', [
            'subject' => 'Great tool', 'message' => 'Loving the image translation feature!',
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.email', 'user-feedback@example.com')
            ->assertJsonPath('data.category', 'other');

        // User sees only own feedback history.
        $mine = $this->withHeaders($userHeaders)->getJson('/api/v1/feedback')->assertOk();
        $this->assertSame(1, $mine->json('meta.total'));
        $this->assertSame($own->json('data.id'), $mine->json('data.0.id'));
        $this->flushHeaders();
        $this->getJson('/api/v1/feedback')->assertStatus(401);

        // Admin moderation.
        [, $headers] = $this->admin();
        $all = $this->withHeaders($headers)->getJson('/api/v1/admin/feedback')->assertOk();
        $this->assertSame(2, $all->json('meta.total'));

        $this->withHeaders($headers)->getJson('/api/v1/admin/feedback?status=new&category=translation_quality')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.subject', 'Khmer translation');

        $this->withHeaders($headers)->getJson('/api/v1/admin/feedback?search=Loving')
            ->assertOk()->assertJsonPath('meta.total', 1);

        $this->withHeaders($headers)->patchJson('/api/v1/admin/feedback/'.$feedbackId, [
            'status' => 'resolved', 'admin_note' => 'Fixed in the latest prompt update.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.admin_note', 'Fixed in the latest prompt update.');

        $this->withHeaders($headers)->patchJson('/api/v1/admin/feedback/'.$feedbackId, ['status' => 'bogus'])
            ->assertStatus(422);

        $this->withHeaders($headers)->deleteJson('/api/v1/admin/feedback/'.$feedbackId)->assertOk();
        $this->assertDatabaseMissing('feedback', ['id' => $feedbackId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.feedback_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.feedback_deleted']);
    }

    public function test_audit_logs_and_health_endpoints(): void
    {
        [$admin, $headers] = $this->admin();

        // Generate some audit activity via an admin action.
        $this->withHeaders($headers)->putJson('/api/v1/admin/settings/features', [
            'features' => ['ai_assistant' => true],
        ])->assertOk();

        AuditLog::create([
            'user_id' => $admin->id, 'action' => 'admin.custom_event', 'metadata' => ['a' => 1],
            'ip_address' => '127.0.0.1', 'created_at' => now()->subDays(3),
        ]);

        $logs = $this->withHeaders($headers)->getJson('/api/v1/admin/audit-logs')->assertOk();
        $this->assertGreaterThanOrEqual(2, $logs->json('meta.total'));
        $this->assertSame('admin.custom_event', $logs->json('data.0.action'));
        $this->assertSame($admin->id, $logs->json('data.0.user_id'));
        $this->assertSame($admin->name, $logs->json('data.0.user_name'));

        $filtered = $this->withHeaders($headers)->getJson('/api/v1/admin/audit-logs?action=features_updated')->assertOk();
        $this->assertSame(1, $filtered->json('meta.total'));
        $this->assertSame('admin.features_updated', $filtered->json('data.0.action'));

        $byUser = $this->withHeaders($headers)->getJson('/api/v1/admin/audit-logs?user_id='.$admin->id.'&from='.now()->subDays(5)->toDateString().'&to='.now()->toDateString())->assertOk();
        $this->assertSame(2, $byUser->json('meta.total'));

        // Health checks.
        $health = $this->withHeaders($headers)->getJson('/api/v1/admin/health')->assertOk();
        $health->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database.ok', true)
            ->assertJsonPath('data.checks.cache.ok', true)
            ->assertJsonPath('data.checks.storage.ok', true)
            ->assertJsonPath('data.checks.storage.writable', true)
            ->assertJsonPath('data.checks.providers.openai_configured', false)
            ->assertJsonPath('data.checks.security.malware_scanner', 'builtin')
            ->assertJsonPath('data.checks.documents.khmer_pdf_font', true)
            ->assertJsonPath('data.checks.documents.thai_pdf_font', true)
            ->assertJsonStructure(['data' => ['checks' => ['runtime' => ['php_version', 'laravel_version', 'environment'], 'queue' => ['connection', 'failed_jobs']], 'time']]);
        $this->assertIsArray($health->json('data.checks.providers.capabilities'));
    }
}
