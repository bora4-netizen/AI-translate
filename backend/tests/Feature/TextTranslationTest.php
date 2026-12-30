<?php

namespace Tests\Feature;

use App\Models\Favorite;
use App\Models\SystemSetting;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\Fakes\FakeTranslationProvider;
use Tests\TestCase;

class TextTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_translate_text_with_auto_source_detection(): void
    {
        $seen = null;
        $this->useOpenAiTranslation(new FakeTranslationProvider(
            responder: function (TranslationRequest $r) use (&$seen) {
                $seen = $r;

                return new TranslationResult(
                    text: 'Hello, how are you?',
                    detectedSourceLanguage: 'km',
                    provider: 'openai',
                    model: 'gpt-4o-mini',
                    inputTokens: 55,
                    outputTokens: 12,
                    units: 1,
                    costUsd: 0.0002,
                );
            },
        ));

        $response = $this->postJson('/api/v1/translations', [
            'text' => 'សួស្តី តើអ្នកសុខសប្បាយទេ?',
            'source_language' => 'auto',
            'target_language' => 'en',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.translation.source_language', 'km')
            ->assertJsonPath('data.translation.target_language', 'en')
            ->assertJsonPath('data.translation.translated_text', 'Hello, how are you?')
            ->assertJsonPath('data.translation.source_text', 'សួស្តី តើអ្នកសុខសប្បាយទេ?')
            ->assertJsonPath('data.translation.provider', 'openai')
            ->assertJsonPath('data.translation.model', 'gpt-4o-mini')
            ->assertJsonPath('data.translation.feature', 'text_translation')
            ->assertJsonPath('data.translation.is_favorite', false)
            ->assertJsonPath('data.detected_source_language', 'km')
            ->assertJsonPath('data.warnings', [])
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 10)
            ->assertJsonPath('data.quota.remaining', 9);

        $this->assertNotNull($seen);
        $this->assertSame('auto', $seen->sourceLanguage);
        $this->assertSame('en', $seen->targetLanguage);
        $this->assertSame('standard', $seen->mode);
        $this->assertStringContainsString('English', (string) $seen->targetLanguageName);

        $translation = Translation::firstOrFail();
        $this->assertNull($translation->user_id);
        $this->assertSame('km', $translation->source_language);
        $this->assertSame('Hello, how are you?', $translation->translated_text);
        $this->assertSame(25, $translation->character_count);

        $usage = UsageLog::firstOrFail();
        $this->assertSame('text_translation', $usage->feature);
        $this->assertTrue($usage->billable);
        $this->assertSame('success', $usage->status);
        $this->assertSame(55, $usage->input_tokens);
        $this->assertSame(12, $usage->output_tokens);
        $this->assertEqualsWithDelta(0.0002, (float) $usage->cost_usd, 0.000001);
        $this->assertNull($usage->user_id);
    }

    public function test_authenticated_translation_is_saved_to_history(): void
    {
        $this->useOpenAiTranslation();
        $user = $this->makeUser();

        $response = $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', [
            'text' => 'Good morning, welcome to Cambodia!',
            'source_language' => 'en',
            'target_language' => 'km',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.translation.user_id', $user->id)
            ->assertJsonPath('data.translation.source_language', 'en')
            ->assertJsonPath('data.translation.target_language', 'km')
            ->assertJsonPath('data.translation.translated_text', '«km» Good morning, welcome to Cambodia!')
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 150);

        $this->assertDatabaseHas('translations', ['user_id' => $user->id, 'target_language' => 'km']);
        $this->assertDatabaseHas('translation_history', ['user_id' => $user->id, 'action' => 'translate']);
        $this->assertDatabaseHas('usage_logs', ['user_id' => $user->id, 'billable' => 1, 'feature' => 'text_translation']);
    }

    public function test_history_is_not_saved_when_user_disables_save_history_setting(): void
    {
        $this->useOpenAiTranslation();
        $user = $this->makeUser();
        $user->settings()->update(['save_history' => false]);

        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', [
            'text' => 'Hello there',
            'source_language' => 'en',
            'target_language' => 'fr',
        ])->assertOk();

        $this->assertDatabaseHas('translations', ['user_id' => $user->id]);
        $this->assertDatabaseCount('translation_history', 0);
    }

    public function test_advanced_options_are_passed_to_provider_and_returned(): void
    {
        $fake = $this->useOpenAiTranslation();

        $response = $this->postJson('/api/v1/translations', [
            'text' => 'hey can u send me the report asap',
            'source_language' => 'en',
            'target_language' => 'km',
            'mode' => 'professional',
            'alternatives' => true,
            'grammar_correction' => true,
            'explain_words' => true,
            'context' => 'Business email to a client',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.translation.mode', 'professional')
            ->assertJsonCount(2, 'data.translation.alternatives')
            ->assertJsonPath('data.translation.alternatives.0.nuance', 'More literal')
            ->assertJsonPath('data.translation.corrected_text', 'Corrected: hey can u send me the report asap')
            ->assertJsonCount(1, 'data.translation.grammar_notes')
            ->assertJsonCount(1, 'data.translation.word_explanations')
            ->assertJsonPath('data.translation.word_explanations.0.term', 'hello')
            ->assertJsonPath('data.warnings', []);

        $sent = $fake->requests[0];
        $this->assertSame('professional', $sent->mode);
        $this->assertTrue($sent->alternatives);
        $this->assertTrue($sent->grammarCorrection);
        $this->assertTrue($sent->explainWords);
        $this->assertSame('Business email to a client', $sent->context);
        $this->assertTrue($sent->wantsAdvancedOutput());
    }

    public function test_basic_provider_fallback_adds_warning_when_advanced_options_requested(): void
    {
        $this->useGoogleTranslation();

        $response = $this->postJson('/api/v1/translations', [
            'text' => 'Please confirm the meeting.',
            'source_language' => 'en',
            'target_language' => 'es',
            'mode' => 'formal',
            'alternatives' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.translation.provider', 'google')
            ->assertJsonPath('data.translation.mode', 'formal')
            ->assertJsonCount(0, 'data.translation.alternatives')
            ->assertJsonCount(1, 'data.warnings');

        $this->assertStringContainsString('advanced translation provider', $response->json('data.warnings.0'));
        $this->assertDatabaseHas('usage_logs', ['feature' => 'text_translation', 'provider' => 'google', 'billable' => 1]);
    }

    public function test_translation_returns_503_when_no_provider_is_configured(): void
    {
        $response = $this->postJson('/api/v1/translations', [
            'text' => 'Hello world',
            'source_language' => 'en',
            'target_language' => 'km',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'provider_not_configured');

        $this->assertDatabaseCount('translations', 0);
        $this->assertDatabaseCount('usage_logs', 0);
    }

    public function test_translation_validates_input_languages_and_length(): void
    {
        $this->useOpenAiTranslation();

        $this->postJson('/api/v1/translations', ['target_language' => 'km'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['text', 'source_language']]]);

        $this->postJson('/api/v1/translations', [
            'text' => 'Hello', 'source_language' => 'en', 'target_language' => 'xx-unknown',
        ])->assertStatus(422)->assertJsonPath('error.code', 'unsupported_language');

        $this->postJson('/api/v1/translations', [
            'text' => 'Hello', 'source_language' => 'en', 'target_language' => 'en',
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['target_language']]]);

        $this->postJson('/api/v1/translations', [
            'text' => 'Hello', 'source_language' => 'en', 'target_language' => 'km', 'mode' => 'sarcastic',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['mode']]]);

        $tooLong = str_repeat('a', (int) config('linguaai.limits.text_max_chars') + 1);
        $this->postJson('/api/v1/translations', [
            'text' => $tooLong, 'source_language' => 'en', 'target_language' => 'km',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['text']]]);

        // Language aliases are normalised (Chinese → zh-CN, Khmer → km).
        $this->postJson('/api/v1/translations', [
            'text' => 'Hello', 'source_language' => 'english', 'target_language' => 'chinese',
        ])->assertOk()->assertJsonPath('data.translation.target_language', 'zh-CN');
    }

    public function test_guest_quota_is_enforced_per_ip_and_resets_daily(): void
    {
        $this->useOpenAiTranslation();
        SystemSetting::setValue('quotas.guest.text_translation', 2, 'quotas', 'integer');

        $payload = ['text' => 'One', 'source_language' => 'en', 'target_language' => 'fr'];

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->postJson('/api/v1/translations', $payload)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->postJson('/api/v1/translations', $payload)->assertOk();

        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->postJson('/api/v1/translations', $payload);

        $blocked->assertStatus(429)
            ->assertJsonPath('error.code', 'quota_exceeded')
            ->assertJsonPath('error.details.feature', 'text_translation')
            ->assertJsonPath('error.details.limit', 2)
            ->assertJsonPath('error.details.plan', 'guest');

        // Another guest from a different IP is unaffected.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])->postJson('/api/v1/translations', $payload)->assertOk();

        // Next day the quota is reset.
        Carbon::setTestNow(now()->addDay());
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->postJson('/api/v1/translations', $payload)->assertOk();
        Carbon::setTestNow();
    }

    public function test_user_quota_and_per_user_override_are_enforced(): void
    {
        $this->useOpenAiTranslation();
        $user = $this->makeUser(['daily_quota' => 1]);
        $other = $this->makeUser();

        $payload = ['text' => 'Quota check', 'source_language' => 'en', 'target_language' => 'km'];

        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', $payload)->assertOk();
        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error.details.limit', 1)
            ->assertJsonPath('error.details.plan', 'user');

        // User quota does not affect guests or other users.
        $this->withHeaders($this->bearer($other))->postJson('/api/v1/translations', $payload)->assertOk();
        $this->postJson('/api/v1/translations', $payload)->assertOk();
    }

    public function test_feature_flags_and_guest_access_can_block_requests(): void
    {
        $this->useOpenAiTranslation();
        $payload = ['text' => 'Feature test', 'source_language' => 'en', 'target_language' => 'km'];

        SystemSetting::setValue('features.guest_access', false, 'features', 'boolean');

        $this->postJson('/api/v1/translations', $payload)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'guest_access_disabled');

        // Signed-in users can still translate.
        $user = $this->makeUser();
        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', $payload)->assertOk();

        SystemSetting::setValue('features.text_translation', false, 'features', 'boolean');

        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', $payload)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'feature_disabled');
    }

    public function test_history_endpoints_are_scoped_to_the_owner_with_search_and_pagination(): void
    {
        $this->useOpenAiTranslation();
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', ['text' => 'Good morning', 'source_language' => 'en', 'target_language' => 'km'])->assertOk();
        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', ['text' => 'Thank you very much', 'source_language' => 'en', 'target_language' => 'fr'])->assertOk();
        $this->withHeaders($this->bearer($other))->postJson('/api/v1/translations', ['text' => 'Other user text', 'source_language' => 'en', 'target_language' => 'km'])->assertOk();

        $mine = $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations')->assertOk();
        $this->assertCount(2, $mine->json('data'));
        $this->assertSame(2, $mine->json('meta.total'));
        $this->assertSame('Thank you very much', $mine->json('data.0.source_text'));

        $searched = $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations?q=morning')->assertOk();
        $this->assertCount(1, $searched->json('data'));
        $this->assertSame('Good morning', $searched->json('data.0.source_text'));

        $byTarget = $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations?target_language=fr')->assertOk();
        $this->assertCount(1, $byTarget->json('data'));

        $otherTranslation = Translation::where('user_id', $other->id)->firstOrFail();
        $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations/'.$otherTranslation->id)->assertStatus(404);
        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/translations/'.$otherTranslation->id)->assertStatus(404);
        $this->assertDatabaseHas('translations', ['id' => $otherTranslation->id]);

        $first = Translation::where('user_id', $user->id)->firstOrFail();
        $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations/'.$first->id)
            ->assertOk()->assertJsonPath('data.id', $first->id);

        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/translations/'.$first->id)->assertOk();
        $this->assertDatabaseMissing('translations', ['id' => $first->id]);

        // Guests cannot access history at all.
        $this->flushHeaders();
        $this->getJson('/api/v1/translations')->assertStatus(401);
    }

    public function test_favorites_can_be_created_listed_updated_and_removed(): void
    {
        $this->useOpenAiTranslation();
        $user = $this->makeUser();
        $other = $this->makeUser();

        $translationId = $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations', [
            'text' => 'Favorite me', 'source_language' => 'en', 'target_language' => 'km',
        ])->json('data.translation.id');

        $otherTranslationId = $this->withHeaders($this->bearer($other))->postJson('/api/v1/translations', [
            'text' => 'Not yours', 'source_language' => 'en', 'target_language' => 'km',
        ])->json('data.translation.id');

        $this->withHeaders($this->bearer($user))->postJson('/api/v1/favorites', [
            'translation_id' => $otherTranslationId,
        ])->assertStatus(404);

        $created = $this->withHeaders($this->bearer($user))->postJson('/api/v1/favorites', [
            'translation_id' => $translationId, 'note' => 'Useful for travel',
        ])->assertCreated()
            ->assertJsonPath('data.note', 'Useful for travel')
            ->assertJsonPath('data.translation.is_favorite', true);

        $favoriteId = $created->json('data.id');

        // Creating the same favorite again is idempotent.
        $this->withHeaders($this->bearer($user))->postJson('/api/v1/favorites', [
            'translation_id' => $translationId, 'note' => 'Updated note',
        ])->assertCreated()->assertJsonPath('data.id', $favoriteId);
        $this->assertSame(1, Favorite::where('user_id', $user->id)->count());

        $this->withHeaders($this->bearer($user))->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.translation.id', $translationId)
            ->assertJsonPath('data.0.note', 'Updated note');

        $this->withHeaders($this->bearer($user))->getJson('/api/v1/translations/'.$translationId)
            ->assertOk()->assertJsonPath('data.is_favorite', true);

        $this->withHeaders($this->bearer($other))->patchJson('/api/v1/favorites/'.$favoriteId, ['note' => 'Hacked'])->assertStatus(404);

        $this->withHeaders($this->bearer($user))->patchJson('/api/v1/favorites/'.$favoriteId, ['note' => 'Even better'])->assertOk()
            ->assertJsonPath('data.note', 'Even better');

        // Unfavorite through the favorite resource
        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/favorites/'.$favoriteId)->assertOk();
        $this->assertDatabaseCount('favorites', 0);

        // Unfavorite through the translation endpoint
        $this->withHeaders($this->bearer($user))->postJson('/api/v1/translations/'.$translationId.'/favorite')->assertCreated();
        $this->assertDatabaseCount('favorites', 1);
        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/translations/'.$translationId.'/favorite')->assertOk();
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_text_to_speech_returns_playable_signed_audio_and_enforces_quota(): void
    {
        $fake = $this->useTts(new \Tests\Support\Fakes\FakeTextToSpeechProvider('configured', audioBytes: 'FAKE-MP3-BYTES-123'));

        $response = $this->postJson('/api/v1/text-to-speech', [
            'text' => 'សួស្តីពិភពលោក',
            'language' => 'km',
            'voice' => 'nova',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.format', 'mp3')
            ->assertJsonPath('data.mime_type', 'audio/mpeg')
            ->assertJsonPath('data.characters', 13)
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 10);

        $this->assertSame('nova', $fake->calls[0]['voice']);
        $this->assertSame('km', $fake->calls[0]['language']);

        $url = $response->json('data.audio_url');
        $this->assertStringContainsString('signature=', $url);

        $audio = $this->get($url);
        $audio->assertOk();
        $this->assertSame('FAKE-MP3-BYTES-123', $audio->streamedContent());
        $this->assertStringContainsString('audio/mpeg', $audio->headers->get('Content-Type'));

        // Tampered signature is rejected
        $this->get(str_replace('signature=', 'signature=00', $url))->assertStatus(403);

        // Expired signature is rejected
        Carbon::setTestNow(now()->addMinutes(31));
        $this->get($url)->assertStatus(403);
        Carbon::setTestNow();

        // Quota enforcement
        SystemSetting::setValue('quotas.guest.text_to_speech', 1, 'quotas', 'integer');
        $this->postJson('/api/v1/text-to-speech', ['text' => 'Hello', 'language' => 'en'])
            ->assertStatus(429)->assertJsonPath('error.code', 'quota_exceeded');

        $this->assertDatabaseHas('usage_logs', ['feature' => 'text_to_speech', 'billable' => 1, 'status' => 'success']);
    }

    public function test_text_to_speech_requires_configured_provider_and_valid_language(): void
    {
        $this->useTts(new \Tests\Support\Fakes\FakeTextToSpeechProvider(configured: false));

        $this->postJson('/api/v1/text-to-speech', ['text' => 'Hello', 'language' => 'en'])
            ->assertStatus(503)->assertJsonPath('error.code', 'provider_not_configured');

        $this->useTts();

        $this->postJson('/api/v1/text-to-speech', ['text' => 'Hello', 'language' => 'klingon'])
            ->assertStatus(422)->assertJsonPath('error.code', 'unsupported_language');

        $this->postJson('/api/v1/text-to-speech', ['text' => 'Hello', 'language' => 'en', 'voice' => 'unknown'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        $this->postJson('/api/v1/text-to-speech', ['text' => '', 'language' => 'en'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
    }
}
