<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentTranslation;
use App\Models\Favorite;
use App\Models\ImageTranslation;
use App\Models\SystemSetting;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Models\VoiceRecord;
use App\Models\VoiceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

class RetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function age(string $table, int $id, int $days): void
    {
        $values = ['created_at' => now()->subDays($days)];
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'updated_at')) {
            $values['updated_at'] = now()->subDays($days);
        }
        DB::table($table)->where('id', $id)->update($values);
    }

    protected function translation(?int $userId, int $ageDays, string $text = 'Hello'): Translation
    {
        $t = Translation::create([
            'user_id' => $userId, 'source_language' => 'en', 'target_language' => 'km',
            'source_text' => $text, 'translated_text' => 'សួស្តី', 'mode' => 'standard',
            'provider' => 'openai', 'model' => 'fake', 'feature' => 'text_translation',
            'word_count' => 1, 'character_count' => strlen($text),
        ]);
        $this->age('translations', $t->id, $ageDays);

        return $t;
    }

    public function test_purge_command_enforces_retention_policies_dry_run_and_real(): void
    {
        $disk = Storage::disk('private');

        $user = $this->makeUser();

        // Translations: old guest (7d), fresh guest, old user w/ favorite, old user w/o favorite, fresh user.
        $oldGuest = $this->translation(null, 10, 'old guest');
        $freshGuest = $this->translation(null, 2, 'fresh guest');
        $oldUserFav = $this->translation($user->id, 400, 'old user favorite');
        Favorite::create(['user_id' => $user->id, 'translation_id' => $oldUserFav->id, 'note' => 'keep']);
        $oldUser = $this->translation($user->id, 400, 'old user plain');
        $freshUser = $this->translation($user->id, 5, 'fresh user');

        // Images: old guest with files, fresh guest.
        $disk->put('images/original/old.png', 'x');
        $disk->put('images/translated/old.svg', 'x');
        $oldImage = ImageTranslation::create([
            'user_id' => null, 'original_name' => 'old.png', 'original_path' => 'images/original/old.png',
            'translated_image_path' => 'images/translated/old.svg', 'mime_type' => 'image/png', 'size' => 1,
            'width' => 10, 'height' => 10, 'source_language' => 'en', 'target_language' => 'km',
            'status' => 'completed',
        ]);
        $this->age('image_translations', $oldImage->id, 12);
        $freshImage = ImageTranslation::create([
            'user_id' => null, 'original_name' => 'fresh.png', 'original_path' => 'images/original/fresh.png',
            'mime_type' => 'image/png', 'size' => 1, 'width' => 10, 'height' => 10,
            'source_language' => 'en', 'target_language' => 'km', 'status' => 'completed',
        ]);

        // Voice: old guest session with files, fresh user session.
        $disk->put('voice/input/old.wav', 'x');
        $disk->put('voice/output/old.mp3', 'x');
        $oldSession = VoiceSession::create(['user_id' => null, 'session_uuid' => '11111111-1111-4111-8111-111111111111', 'mode' => 'conversation', 'source_language' => 'km', 'target_language' => 'en']);
        $oldRecord = VoiceRecord::create([
            'voice_session_id' => $oldSession->id, 'user_id' => null, 'session_uuid' => $oldSession->session_uuid,
            'speaker_label' => 'Speaker A', 'mode' => 'conversation', 'transcript' => 'សួស្តី', 'translated_text' => 'Hello',
            'source_language' => 'km', 'target_language' => 'en', 'input_path' => 'voice/input/old.wav',
            'output_path' => 'voice/output/old.mp3', 'duration_seconds' => 2.0, 'provider' => 'openai', 'model' => 'whisper-1',
        ]);
        $this->age('voice_sessions', $oldSession->id, 30);
        $freshSession = VoiceSession::create(['user_id' => $user->id, 'session_uuid' => '22222222-2222-4222-8222-222222222222', 'mode' => 'single', 'source_language' => 'km', 'target_language' => 'en']);

        // Documents: old document + output; and an old translation on a fresh document.
        $disk->put('documents/original/old.docx', 'x');
        $disk->put('documents/translated/old.docx', 'x');
        $oldDoc = Document::create([
            'user_id' => $user->id, 'original_name' => 'old.docx', 'stored_path' => 'documents/original/old.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'extension' => 'docx', 'size' => 1,
        ]);
        $oldDocTr = DocumentTranslation::create([
            'document_id' => $oldDoc->id, 'user_id' => $user->id, 'source_language' => 'en', 'target_language' => 'km',
            'status' => 'completed', 'progress' => 100, 'output_path' => 'documents/translated/old.docx', 'output_format' => 'docx',
        ]);
        $this->age('documents', $oldDoc->id, 100);
        $this->age('document_translations', $oldDocTr->id, 100);

        $disk->put('documents/original/fresh.docx', 'y');
        $freshDoc = Document::create([
            'user_id' => $user->id, 'original_name' => 'fresh.docx', 'stored_path' => 'documents/original/fresh.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'extension' => 'docx', 'size' => 1,
        ]);
        $freshDocOldTr = DocumentTranslation::create([
            'document_id' => $freshDoc->id, 'user_id' => $user->id, 'source_language' => 'en', 'target_language' => 'fr',
            'status' => 'failed', 'progress' => 0,
        ]);
        $this->age('document_translations', $freshDocOldTr->id, 100);
        $freshDocNewTr = DocumentTranslation::create([
            'document_id' => $freshDoc->id, 'user_id' => $user->id, 'source_language' => 'en', 'target_language' => 'km',
            'status' => 'completed', 'progress' => 100, 'output_path' => null,
        ]);

        // Text-to-speech audio files are purged by file age.
        $disk->put('tts/old.mp3', 'old-tts');
        $disk->put('tts/fresh.mp3', 'fresh-tts');
        touch($disk->path('tts/old.mp3'), now()->subDays(10)->timestamp);
        touch($disk->path('tts/fresh.mp3'), now()->timestamp);

        // Conversations: old + fresh.
        $oldConversation = AiConversation::create(['user_id' => $user->id, 'title' => 'Old chat', 'messages_count' => 2]);
        AiMessage::create(['ai_conversation_id' => $oldConversation->id, 'role' => 'user', 'content' => 'hi']);
        AiMessage::create(['ai_conversation_id' => $oldConversation->id, 'role' => 'assistant', 'content' => 'hello']);
        $this->age('ai_conversations', $oldConversation->id, 400);
        $freshConversation = AiConversation::create(['user_id' => $user->id, 'title' => 'Fresh chat', 'messages_count' => 0]);

        // Usage logs & audit logs: old + fresh.
        $oldUsage = UsageLog::create(['user_id' => $user->id, 'ip_address' => '127.0.0.1', 'feature' => 'text_translation', 'status' => 'success', 'billable' => true, 'created_at' => now()->subDays(400)]);
        $freshUsage = UsageLog::create(['user_id' => $user->id, 'ip_address' => '127.0.0.1', 'feature' => 'text_translation', 'status' => 'success', 'billable' => true]);
        $oldAudit = AuditLog::create(['user_id' => $user->id, 'action' => 'old.action', 'created_at' => now()->subDays(400)]);
        $freshAudit = AuditLog::create(['user_id' => $user->id, 'action' => 'fresh.action']);

        // Dry run reports but deletes nothing.
        $this->artisan('linguaai:purge-expired', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] Retention purge complete')
            ->assertSuccessful();

        $this->assertDatabaseHas('translations', ['id' => $oldGuest->id]);
        $this->assertDatabaseHas('documents', ['id' => $oldDoc->id]);
        $this->assertDatabaseHas('ai_conversations', ['id' => $oldConversation->id]);
        $this->assertDatabaseHas('usage_logs', ['id' => $oldUsage->id]);
        $disk->assertExists('documents/translated/old.docx');
        $disk->assertExists('tts/old.mp3');
        $disk->assertExists('tts/fresh.mp3');

        // Real run.
        $this->artisan('linguaai:purge-expired')->assertSuccessful();

        // Guest data older than 7 days removed, fresh kept.
        $this->assertDatabaseMissing('translations', ['id' => $oldGuest->id]);
        $this->assertDatabaseHas('translations', ['id' => $freshGuest->id]);
        $this->assertDatabaseMissing('image_translations', ['id' => $oldImage->id]);
        $this->assertDatabaseHas('image_translations', ['id' => $freshImage->id]);
        $disk->assertMissing('images/original/old.png');
        $disk->assertMissing('images/translated/old.svg');
        $this->assertDatabaseMissing('voice_sessions', ['id' => $oldSession->id]);
        $this->assertDatabaseMissing('voice_records', ['id' => $oldRecord->id]);
        $disk->assertMissing('voice/input/old.wav');
        $disk->assertMissing('voice/output/old.mp3');
        $this->assertDatabaseHas('voice_sessions', ['id' => $freshSession->id]);
        $disk->assertMissing('tts/old.mp3');
        $disk->assertExists('tts/fresh.mp3');

        // Old user history: favorited translation kept, plain old removed, fresh kept.
        $this->assertDatabaseHas('translations', ['id' => $oldUserFav->id]);
        $this->assertDatabaseMissing('translations', ['id' => $oldUser->id]);
        $this->assertDatabaseHas('translations', ['id' => $freshUser->id]);

        // Documents older than 90 days removed with files; fresh document kept with fresh translation.
        $this->assertDatabaseMissing('documents', ['id' => $oldDoc->id]);
        $this->assertDatabaseMissing('document_translations', ['id' => $oldDocTr->id]);
        $disk->assertMissing('documents/original/old.docx');
        $disk->assertMissing('documents/translated/old.docx');
        $this->assertDatabaseHas('documents', ['id' => $freshDoc->id]);
        $disk->assertExists('documents/original/fresh.docx');
        $this->assertDatabaseMissing('document_translations', ['id' => $freshDocOldTr->id]);
        $this->assertDatabaseHas('document_translations', ['id' => $freshDocNewTr->id]);

        // Conversations, usage & audit logs.
        $this->assertDatabaseMissing('ai_conversations', ['id' => $oldConversation->id]);
        $this->assertSame(0, AiMessage::where('ai_conversation_id', $oldConversation->id)->count());
        $this->assertDatabaseHas('ai_conversations', ['id' => $freshConversation->id]);
        $this->assertDatabaseMissing('usage_logs', ['id' => $oldUsage->id]);
        $this->assertDatabaseHas('usage_logs', ['id' => $freshUsage->id]);
        $this->assertDatabaseMissing('audit_logs', ['id' => $oldAudit->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $freshAudit->id]);

        // Second run is a no-op.
        $this->artisan('linguaai:purge-expired')
            ->expectsOutputToContain('nothing to purge')
            ->assertSuccessful();
    }

    public function test_retention_command_respects_disabled_zero_and_custom_values(): void
    {
        // 0 days = keep forever for the category.
        SystemSetting::setValue('retention.guest_data_days', 0, 'retention', 'integer');
        SystemSetting::setValue('retention.history_days', 0, 'retention', 'integer');
        SystemSetting::setValue('retention.documents_days', 0, 'retention', 'integer');
        SystemSetting::setValue('retention.conversations_days', 0, 'retention', 'integer');
        SystemSetting::setValue('retention.usage_logs_days', 0, 'retention', 'integer');
        SystemSetting::setValue('retention.audit_logs_days', 0, 'retention', 'integer');

        $ancientGuest = $this->translation(null, 5000);
        $user = $this->makeUser();
        $ancientConversation = AiConversation::create(['user_id' => $user->id, 'title' => 'Ancient', 'messages_count' => 0]);
        $this->age('ai_conversations', $ancientConversation->id, 5000);
        $ancientUsage = UsageLog::create(['user_id' => $user->id, 'ip_address' => '127.0.0.1', 'feature' => 'text_translation', 'status' => 'success', 'billable' => true]);
        $this->age('usage_logs', $ancientUsage->id, 5000);

        $this->artisan('linguaai:purge-expired')->expectsOutputToContain('nothing to purge')->assertSuccessful();

        $this->assertDatabaseHas('translations', ['id' => $ancientGuest->id]);
        $this->assertDatabaseHas('ai_conversations', ['id' => $ancientConversation->id]);
        $this->assertDatabaseHas('usage_logs', ['id' => $ancientUsage->id]);

        // Custom short retention for conversations + guest data.
        SystemSetting::setValue('retention.guest_data_days', 1, 'retention', 'integer');
        SystemSetting::setValue('retention.conversations_days', 3, 'retention', 'integer');

        $this->artisan('linguaai:purge-expired')->assertSuccessful();

        $this->assertDatabaseMissing('translations', ['id' => $ancientGuest->id]);
        $this->assertDatabaseMissing('ai_conversations', ['id' => $ancientConversation->id]);
        $this->assertDatabaseHas('usage_logs', ['id' => $ancientUsage->id]);
    }
}
