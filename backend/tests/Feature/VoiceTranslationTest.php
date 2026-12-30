<?php

namespace Tests\Feature;

use App\Exceptions\ProviderRequestException;
use App\Models\SystemSetting;
use App\Models\VoiceRecord;
use App\Models\VoiceSession;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\Support\Fakes\FakeSpeechToTextProvider;
use Tests\Support\Fakes\FakeTextToSpeechProvider;
use Tests\Support\Fakes\FakeTranslationProvider;
use Tests\TestCase;

class VoiceTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useStt();
        $this->useOpenAiTranslation(new FakeTranslationProvider(
            responder: fn (TranslationRequest $r) => new TranslationResult(
                text: 'Hello, how are you?',
                provider: 'openai',
                model: 'gpt-4o-mini',
                inputTokens: 30,
                outputTokens: 10,
                units: 1,
                costUsd: 0.0001,
            ),
        ));
        $this->useTts();
    }

    public function test_guest_voice_pipeline_transcribes_translates_and_synthesizes_speech(): void
    {
        $response = $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('greeting.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'source_language' => 'auto',
            'mode' => 'single',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.record.transcript', 'សួស្តី តើអ្នកសុខសប្បាយទេ?')
            ->assertJsonPath('data.record.translated_text', 'Hello, how are you?')
            ->assertJsonPath('data.record.source_language', 'km')
            ->assertJsonPath('data.record.target_language', 'en')
            ->assertJsonPath('data.record.mode', 'single')
            ->assertJsonPath('data.record.speaker_label', 'Speaker A')
            ->assertJsonPath('data.record.error_message', null)
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 4);

        $record = VoiceRecord::with('session')->firstOrFail();
        $this->assertNull($record->user_id);
        $this->assertNotNull($record->session?->session_uuid);
        $this->assertSame('km', $record->session->source_language);
        $this->assertSame('en', $record->session->target_language);
        $this->assertEqualsWithDelta(2.5, $record->duration_seconds, 0.01);
        Storage::disk('private')->assertExists($record->input_path);
        Storage::disk('private')->assertExists($record->output_path);

        // Signed URLs serve the original upload and generated speech.
        $recordPayload = $response->json('data.record');
        $input = $this->get($recordPayload['input_url']);
        $input->assertOk();
        $this->assertSame(Fixtures::wavBytes(), $input->streamedContent());

        $output = $this->get($recordPayload['output_url']);
        $output->assertOk();
        $this->assertSame('ID3-FAKE-MP3-AUDIO-BYTES', $output->streamedContent());
        $this->assertStringContainsString('audio/mpeg', $output->headers->get('Content-Type'));

        // Usage: billable voice_translation, non-billable internal STT, translation and TTS rows.
        $this->assertDatabaseHas('usage_logs', ['feature' => 'voice_translation', 'billable' => 1, 'status' => 'success', 'user_id' => null]);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'speech_to_text', 'billable' => 0, 'status' => 'success']);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'text_to_speech', 'billable' => 0, 'status' => 'success']);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'text_translation', 'billable' => 0, 'status' => 'success']);

        // Tampered or unsigned URLs are refused.
        $this->get(str_replace('/files/voice/', '/files/voice/', $recordPayload['output_url']).'tampered')->assertStatus(403);
    }

    public function test_conversation_mode_keeps_turns_in_one_session_with_alternating_speakers(): void
    {
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        $first = $this->withHeaders($headers)->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('turn1.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
        ], ['Accept' => 'application/json']);

        $first->assertCreated()
            ->assertJsonPath('data.record.mode', 'conversation')
            ->assertJsonPath('data.record.speaker_label', 'Speaker A')
            ->assertJsonPath('data.record.session_uuid', fn ($uuid) => is_string($uuid) && strlen($uuid) === 36);

        $sessionUuid = $first->json('data.record.session_uuid');
        $sessionId = VoiceSession::where('session_uuid', $sessionUuid)->value('id');

        $second = $this->withHeaders($headers)->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('turn2.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
            'session_uuid' => $sessionUuid,
        ], ['Accept' => 'application/json']);

        $second->assertCreated()
            ->assertJsonPath('data.record.session_uuid', $sessionUuid)
            ->assertJsonPath('data.record.speaker_label', 'Speaker B');

        $this->assertSame(1, VoiceSession::where('session_uuid', $sessionUuid)->count());
        $this->assertSame(2, VoiceRecord::where('voice_session_id', $sessionId)->count());

        // Explicit speaker label overrides automatic alternation.
        $third = $this->withHeaders($headers)->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('turn3.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
            'session_uuid' => $sessionUuid,
            'speaker_label' => 'Interpreter',
        ], ['Accept' => 'application/json']);

        $third->assertCreated()->assertJsonPath('data.record.speaker_label', 'Interpreter');
    }

    public function test_another_user_cannot_hijack_a_voice_session(): void
    {
        $owner = $this->makeUser();
        $intruder = $this->makeUser();

        $sessionUuid = $this->withHeaders($this->bearer($owner))->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('owner.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
        ], ['Accept' => 'application/json'])->json('data.record.session_uuid');

        $response = $this->withHeaders($this->bearer($intruder))->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('intruder.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
            'session_uuid' => $sessionUuid,
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $this->assertNotSame($sessionUuid, $response->json('data.record.session_uuid'));
        $this->assertSame(1, VoiceSession::where('session_uuid', $sessionUuid)->firstOrFail()->records()->count());
    }

    public function test_voice_result_is_still_returned_when_tts_fails(): void
    {
        $this->useTts(new FakeTextToSpeechProvider);
        $this->app->make(\App\Services\AI\Contracts\TextToSpeechProvider::class);
        $fake = $this->app->bound(\App\Services\AI\Contracts\TextToSpeechProvider::class) ? $this->app->make(\App\Services\AI\Contracts\TextToSpeechProvider::class) : null;
        $fake->throw = new ProviderRequestException('openai', 'Speech synthesis is unavailable right now.', 502);

        $response = $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('greeting.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.record.transcript', 'សួស្តី តើអ្នកសុខសប្បាយទេ?')
            ->assertJsonPath('data.record.translated_text', 'Hello, how are you?')
            ->assertJsonPath('data.record.output_url', null);

        $record = VoiceRecord::firstOrFail();
        $this->assertNull($record->output_path);
        $this->assertStringContainsString('Speech synthesis is unavailable', (string) $record->error_message);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'voice_translation', 'billable' => 1, 'status' => 'success']);
    }

    public function test_voice_requires_configured_speech_recognition(): void
    {
        $this->useStt(new FakeSpeechToTextProvider(configured: false));

        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('greeting.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'provider_not_configured');

        $this->assertDatabaseCount('voice_records', 0);
        $this->assertDatabaseCount('voice_sessions', 0);
    }

    public function test_voice_rejects_invalid_audio_and_validates_language_input(): void
    {
        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('fake.wav', 'this is not audio at all, just plain text'),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_file');

        // Extension/content mismatch
        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('recording.mp3', Fixtures::wavBytes()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Malware (EICAR) disguised in an audio file is rejected.
        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('bad.wav', 'RIFF'.Fixtures::eicar().str_repeat("\0", 64)),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('ok.wav', Fixtures::wavBytes()),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['target_language']]]);

        $this->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('ok.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['target_language']]]);

        $this->assertDatabaseCount('voice_records', 0);
    }

    public function test_voice_quota_is_enforced(): void
    {
        SystemSetting::setValue('quotas.guest.voice_translation', 1, 'quotas', 'integer');

        $payload = [
            'audio' => Fixtures::upload('greeting.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
        ];

        $this->post('/api/v1/voice/translate', $payload, ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/voice/translate', $payload, ['Accept' => 'application/json'])
            ->assertStatus(429)->assertJsonPath('error.code', 'quota_exceeded');
    }

    public function test_voice_session_history_listing_and_deletion_remove_files(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->withHeaders($this->bearer($user))->post('/api/v1/voice/translate', [
            'audio' => Fixtures::upload('greeting.wav', Fixtures::wavBytes()),
            'target_language' => 'en',
            'mode' => 'conversation',
        ], ['Accept' => 'application/json'])->assertCreated();

        $session = VoiceSession::firstOrFail();
        $record = VoiceRecord::firstOrFail();

        $list = $this->withHeaders($this->bearer($user))->getJson('/api/v1/voice/sessions')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame($session->session_uuid, $list->json('data.0.session_uuid'));
        $this->assertSame(1, $list->json('data.0.records_count'));

        $this->withHeaders($this->bearer($user))->getJson('/api/v1/voice/sessions/'.$session->id)
            ->assertOk()->assertJsonCount(1, 'data.records');

        $this->withHeaders($this->bearer($other))->getJson('/api/v1/voice/sessions/'.$session->id)->assertStatus(404);
        $this->withHeaders($this->bearer($other))->deleteJson('/api/v1/voice/sessions/'.$session->id)->assertStatus(404);

        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/voice/sessions/'.$session->id)->assertOk();

        $this->assertDatabaseMissing('voice_sessions', ['id' => $session->id]);
        $this->assertDatabaseMissing('voice_records', ['id' => $record->id]);
        Storage::disk('private')->assertMissing($record->input_path);
        Storage::disk('private')->assertMissing($record->output_path);
    }
}
