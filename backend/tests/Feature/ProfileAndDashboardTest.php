<?php

namespace Tests\Feature;

use App\Models\Favorite;
use App\Models\Translation;
use App\Models\UsageLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function makeTranslation($user, array $overrides = []): Translation
    {
        return Translation::create(array_merge([
            'user_id' => $user?->id,
            'source_language' => 'en',
            'target_language' => 'km',
            'source_text' => 'Hello world',
            'translated_text' => 'សួស្តីពិភពលោក',
            'mode' => 'standard',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'feature' => 'text_translation',
            'word_count' => 2,
            'character_count' => 11,
        ], $overrides));
    }

    public function test_user_can_read_and_update_settings(): void
    {
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        $this->withHeaders($headers)->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.preferred_source_language', 'auto')
            ->assertJsonPath('data.preferred_target_language', 'en')
            ->assertJsonPath('data.theme', 'system')
            ->assertJsonPath('data.formality_mode', 'standard')
            ->assertJsonPath('data.auto_speak', false)
            ->assertJsonPath('data.save_history', true)
            ->assertJsonPath('data.default_voice', 'alloy');

        $updated = $this->withHeaders($headers)->putJson('/api/v1/settings', [
            'preferred_source_language' => 'auto',
            'preferred_target_language' => 'Khmer',
            'theme' => 'dark',
            'formality_mode' => 'formal',
            'auto_speak' => true,
            'save_history' => false,
            'default_voice' => 'nova',
        ])->assertOk();

        $updated->assertJsonPath('data.preferred_source_language', 'auto')
            ->assertJsonPath('data.preferred_target_language', 'km')
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.formality_mode', 'formal')
            ->assertJsonPath('data.auto_speak', true)
            ->assertJsonPath('data.save_history', false)
            ->assertJsonPath('data.default_voice', 'nova')
            ->assertJsonPath('meta.user.settings.preferred_target_language', 'km')
            ->assertJsonPath('meta.user.settings.theme', 'dark')
            ->assertJsonPath('meta.user.settings.default_voice', 'nova');

        // Persisted: auth/me returns the same settings.
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.settings.preferred_target_language', 'km')
            ->assertJsonPath('data.settings.save_history', false);

        // Source can be set to a concrete language too.
        $this->withHeaders($headers)->putJson('/api/v1/settings', ['preferred_source_language' => 'english'])
            ->assertOk()->assertJsonPath('data.preferred_source_language', 'en');
    }

    public function test_settings_update_validates_every_field(): void
    {
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        $this->withHeaders($headers)->putJson('/api/v1/settings', [
            'preferred_source_language' => 'klingon',
            'preferred_target_language' => 'elvish',
            'theme' => 'neon',
            'formality_mode' => 'sarcastic',
            'auto_speak' => 'maybe',
            'save_history' => 'sometimes',
            'default_voice' => 'robot',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => [
                'preferred_source_language', 'preferred_target_language', 'theme', 'formality_mode', 'auto_speak', 'save_history', 'default_voice',
            ]]]);

        // Nothing was changed.
        $this->withHeaders($headers)->getJson('/api/v1/settings')
            ->assertOk()->assertJsonPath('data.theme', 'system')->assertJsonPath('data.formality_mode', 'standard');

        // Guests can't access settings.
        $this->flushHeaders();
        $this->getJson('/api/v1/settings')->assertStatus(401);
        $this->putJson('/api/v1/settings', ['theme' => 'dark'])->assertStatus(401);
    }

    public function test_dashboard_aggregates_user_content_and_usage(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $headers = $this->bearer($user);

        $t1 = $this->makeTranslation($user, ['source_text' => 'Good morning', 'word_count' => 2, 'character_count' => 12]);
        $t2 = $this->makeTranslation($user, ['source_text' => 'Thank you', 'word_count' => 2, 'character_count' => 9, 'target_language' => 'fr']);
        $this->makeTranslation($other, ['source_text' => 'Other user', 'word_count' => 2, 'character_count' => 10]);

        Favorite::create(['user_id' => $user->id, 'translation_id' => $t1->id, 'note' => 'Saved']);

        UsageLog::create([
            'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'feature' => 'text_translation',
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'status' => 'success', 'billable' => true,
            'input_tokens' => 20, 'output_tokens' => 10, 'units' => 1, 'cost_usd' => 0.0004, 'duration_ms' => 250,
            'created_at' => now(),
        ]);
        UsageLog::create([
            'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'feature' => 'assistant',
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'status' => 'failed', 'billable' => false,
            'units' => 0, 'cost_usd' => 0, 'duration_ms' => 100, 'error_code' => 'provider_error',
            'created_at' => now(),
        ]);
        // Another user's usage is not counted.
        UsageLog::create([
            'user_id' => $other->id, 'ip_address' => '127.0.0.2', 'feature' => 'text_translation',
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'status' => 'success', 'billable' => true,
            'units' => 1, 'cost_usd' => 0.01, 'duration_ms' => 100, 'created_at' => now(),
        ]);

        $response = $this->withHeaders($headers)->getJson('/api/v1/dashboard')->assertOk();

        $response->assertJsonPath('data.totals.translations', 2)
            ->assertJsonPath('data.totals.favorites', 1)
            ->assertJsonPath('data.totals.documents', 0)
            ->assertJsonPath('data.totals.images', 0)
            ->assertJsonPath('data.totals.voice_sessions', 0)
            ->assertJsonPath('data.totals.conversations', 0)
            ->assertJsonPath('data.totals.words_translated', 4)
            ->assertJsonPath('data.totals.characters_translated', 21)
            ->assertJsonPath('data.billable_calls_today', 1)
            ->assertJsonPath('data.quota.text_translation.used', 1)
            ->assertJsonPath('data.quota.text_translation.limit', 150)
            ->assertJsonPath('data.quota.text_translation.remaining', 149)
            ->assertJsonCount(14, 'data.daily_usage')
            ->assertJsonCount(2, 'data.recent_translations')
            ->assertJsonPath('data.recent_translations.0.id', $t2->id)
            ->assertJsonPath('data.recent_translations.1.is_favorite', true)
            ->assertJsonStructure(['data' => ['quota_resets_at', 'usage_by_feature', 'recent_documents', 'recent_images']]);

        $today = collect($response->json('data.daily_usage'))->last();
        $this->assertSame(now()->toDateString(), $today['date']);
        $this->assertSame(2, $today['calls']);
        $this->assertSame(1, $today['by_feature']['text_translation']);
        $this->assertEqualsWithDelta(0.0004, $today['cost'], 0.000001);
        $this->assertSame('text_translation', $response->json('data.usage_by_feature.0.feature'));

        // Guest cannot access dashboard.
        $this->flushHeaders();
        $this->getJson('/api/v1/dashboard')->assertStatus(401);
    }

    public function test_translation_history_supports_mode_source_target_and_favorites_filters(): void
    {
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        $a = $this->makeTranslation($user, ['source_language' => 'en', 'target_language' => 'km', 'mode' => 'formal', 'source_text' => 'Hello formal']);
        $b = $this->makeTranslation($user, ['source_language' => 'km', 'target_language' => 'en', 'mode' => 'casual', 'source_text' => 'សួស្តី casual']);
        $this->makeTranslation($user, ['source_language' => 'en', 'target_language' => 'fr', 'mode' => 'standard', 'source_text' => 'Hello fr']);
        Favorite::create(['user_id' => $user->id, 'translation_id' => $b->id]);

        $this->assertSame(1, $this->withHeaders($headers)->getJson('/api/v1/translations?mode=formal')->json('meta.total'));
        $this->assertSame(2, $this->withHeaders($headers)->getJson('/api/v1/translations?source_language=en')->json('meta.total'));
        $this->assertSame(1, $this->withHeaders($headers)->getJson('/api/v1/translations?target_language=en')->json('meta.total'));
        $this->assertSame(1, $this->withHeaders($headers)->getJson('/api/v1/translations?favorites_only=1')->json('meta.total'));
        $fav = $this->withHeaders($headers)->getJson('/api/v1/translations?favorites_only=1')->json('data.0');
        $this->assertSame($b->id, $fav['id']);
        $this->assertSame(1, $this->withHeaders($headers)->getJson('/api/v1/translations?q=casual')->json('meta.total'));
        $this->assertSame(1, $this->withHeaders($headers)->getJson('/api/v1/translations?q=សួស្តី casual')->json('meta.total'));

        // Pagination metadata.
        $page = $this->withHeaders($headers)->getJson('/api/v1/translations?per_page=2&page=1')->assertOk();
        $this->assertCount(2, $page->json('data'));
        $this->assertSame(3, $page->json('meta.total'));
        $this->assertSame(2, $page->json('meta.last_page'));
        $this->assertSame(2, $page->json('meta.per_page'));
        $this->assertNotNull($a->id);
    }
}
