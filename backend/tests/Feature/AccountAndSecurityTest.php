<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Document;
use App\Models\DocumentTranslation;
use App\Models\ImageTranslation;
use App\Models\Translation;
use App\Models\VoiceRecord;
use App\Models\VoiceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_account_removes_all_owned_database_rows_and_private_files(): void
    {
        $disk = Storage::disk('private');
        $user = $this->makeUser(['email' => 'gdpr@example.com']);
        $headers = $this->bearer($user);

        // Seed one of each content type with files.
        Translation::create([
            'user_id' => $user->id, 'source_language' => 'en', 'target_language' => 'km',
            'source_text' => 'Hello', 'translated_text' => 'សួស្តី', 'mode' => 'standard',
            'provider' => 'openai', 'model' => 'fake', 'feature' => 'text_translation',
            'word_count' => 1, 'character_count' => 5,
        ]);

        $disk->put('documents/original/doc.docx', 'orig');
        $disk->put('documents/translated/doc.docx', 'out');
        $document = Document::create([
            'user_id' => $user->id, 'original_name' => 'doc.docx', 'stored_path' => 'documents/original/doc.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'extension' => 'docx', 'size' => 4,
        ]);
        DocumentTranslation::create([
            'document_id' => $document->id, 'user_id' => $user->id, 'source_language' => 'en',
            'target_language' => 'km', 'status' => 'completed', 'progress' => 100,
            'output_path' => 'documents/translated/doc.docx', 'output_format' => 'docx',
        ]);

        $disk->put('images/original/pic.png', 'img');
        $disk->put('images/translated/pic.svg', '<svg/>');
        ImageTranslation::create([
            'user_id' => $user->id, 'original_name' => 'pic.png', 'original_path' => 'images/original/pic.png',
            'translated_image_path' => 'images/translated/pic.svg', 'mime_type' => 'image/png', 'size' => 3,
            'width' => 32, 'height' => 32, 'source_language' => 'en', 'target_language' => 'km', 'status' => 'completed',
        ]);

        $disk->put('voice/input/a.wav', 'in');
        $disk->put('voice/output/a.mp3', 'out');
        $session = VoiceSession::create([
            'user_id' => $user->id, 'session_uuid' => '33333333-3333-4333-8333-333333333333',
            'mode' => 'single', 'source_language' => 'en', 'target_language' => 'km',
        ]);
        VoiceRecord::create([
            'voice_session_id' => $session->id, 'user_id' => $user->id, 'session_uuid' => $session->session_uuid,
            'speaker_label' => 'Speaker A', 'mode' => 'single', 'transcript' => 'Hello', 'translated_text' => 'សួស្តី',
            'source_language' => 'en', 'target_language' => 'km', 'input_path' => 'voice/input/a.wav',
            'output_path' => 'voice/output/a.mp3', 'duration_seconds' => 1.0, 'provider' => 'openai', 'model' => 'whisper-1',
        ]);

        $conversation = AiConversation::create(['user_id' => $user->id, 'title' => 'Chat', 'messages_count' => 0]);

        // Another user's file and row must remain untouched.
        $other = $this->makeUser();
        $disk->put('documents/original/other.docx', 'keep');
        Document::create([
            'user_id' => $other->id, 'original_name' => 'other.docx', 'stored_path' => 'documents/original/other.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'extension' => 'docx', 'size' => 4,
        ]);

        $this->withHeaders($headers)->deleteJson('/api/v1/auth/account', [
            'password' => 'Password123!',
            'confirm' => true,
        ])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('translations', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('documents', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('document_translations', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('image_translations', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('voice_sessions', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('voice_records', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('ai_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('user_settings', ['user_id' => $user->id]);

        foreach ([
            'documents/original/doc.docx', 'documents/translated/doc.docx',
            'images/original/pic.png', 'images/translated/pic.svg',
            'voice/input/a.wav', 'voice/output/a.mp3',
        ] as $path) {
            $disk->assertMissing($path);
        }

        // Other user's data intact.
        $disk->assertExists('documents/original/other.docx');
        $this->assertDatabaseHas('documents', ['user_id' => $other->id]);

        // Token no longer works.
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_api_responses_include_security_headers_and_cors_for_configured_origin(): void
    {
        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/v1/config');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-site')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

        // Unknown origins do not receive an allow-origin header.
        // With a single configured frontend origin the CORS library always emits
        // that origin (never the caller's), which browsers reject for other origins.
        $other = $this->getJson('/api/v1/config', ['Origin' => 'https://evil.example']);
        $this->assertNotSame('https://evil.example', $other->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $other->headers->get('Access-Control-Allow-Origin'));

        // Preflight requests are handled.
        $this->flushHeaders();
        $preflight = $this->call('OPTIONS', '/api/v1/translations', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);
        $this->assertContains($preflight->getStatusCode(), [200, 204]);
        $this->assertSame('http://localhost:5173', $preflight->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_tts_output_uses_signed_url_that_expires_tamper_proof(): void
    {
        $this->useTts();
        Storage::disk('private')->put('tts/11111111-1111-4111-8111-111111111111.mp3', 'AUDIO');
        $url = \URL::temporarySignedRoute('files.tts', now()->addMinutes(5), ['path' => 'tts/11111111-1111-4111-8111-111111111111.mp3']);
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->get($path)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $this->get('/api/v1/files/tts/tts/abc.mp3')->assertStatus(403);
        $this->get($path.'&tampered=1')->assertStatus(403);

        $expired = \URL::temporarySignedRoute('files.tts', now()->subMinute(), ['path' => 'tts/11111111-1111-4111-8111-111111111111.mp3']);
        $expiredPath = parse_url($expired, PHP_URL_PATH).'?'.parse_url($expired, PHP_URL_QUERY);
        $this->get($expiredPath)->assertStatus(403);
    }
}
