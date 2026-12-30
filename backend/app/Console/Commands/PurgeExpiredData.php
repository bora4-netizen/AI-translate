<?php

namespace App\Console\Commands;

use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentTranslation;
use App\Models\ImageTranslation;
use App\Models\Translation;
use App\Models\UsageLog;
use App\Models\VoiceSession;
use App\Services\FileStorageService;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class PurgeExpiredData extends Command
{
    protected $signature = 'linguaai:purge-expired {--dry-run : Report what would be deleted without deleting anything}';

    protected $description = 'Delete guest data, documents, conversations, usage and audit logs older than the configured retention periods';

    public function handle(SettingsService $settings, FileStorageService $files): int
    {
        $dry = (bool) $this->option('dry-run');
        $counts = [];

        $cutoff = fn (string $key): ?Carbon => ($days = $settings->retention($key)) > 0 ? now()->subDays($days) : null;

        // 1. Guest translations (text) older than guest_data_days.
        if ($guestCutoff = $cutoff('guest_data_days')) {
            $query = Translation::query()->whereNull('user_id')->where('created_at', '<', $guestCutoff);
            $counts['guest_translations'] = $query->count();
            if (! $dry) {
                $query->delete();
            }

            // 2. Guest images + files.
            $images = ImageTranslation::query()->whereNull('user_id')->where('created_at', '<', $guestCutoff)->get();
            $counts['guest_images'] = $images->count();
            foreach ($images as $image) {
                if (! $dry) {
                    $files->deleteMany([$image->original_path, $image->translated_image_path]);
                    $image->delete();
                }
            }

            // 3. Guest voice sessions + files.
            $sessions = VoiceSession::query()->whereNull('user_id')->where('created_at', '<', $guestCutoff)->with('records')->get();
            $counts['guest_voice_sessions'] = $sessions->count();
            foreach ($sessions as $session) {
                if (! $dry) {
                    $files->deleteMany($session->records->flatMap(fn ($r) => [$r->input_path, $r->output_path])->filter()->all());
                    $session->delete();
                }
            }

            // 4. Ephemeral text-to-speech audio files (not linked to a DB row).
            $disk = Storage::disk($files->disk());
            $expiredTts = 0;
            foreach ($disk->files('tts') as $path) {
                if ($disk->lastModified($path) < $guestCutoff->timestamp) {
                    $expiredTts++;
                    if (! $dry) {
                        $disk->delete($path);
                    }
                }
            }
            $counts['tts_files'] = $expiredTts;
        }

        // 4. Old translation history (keep favorited translations).
        if ($historyCutoff = $cutoff('history_days')) {
            $query = Translation::query()
                ->where('created_at', '<', $historyCutoff)
                ->whereDoesntHave('favorites');
            $counts['old_translations'] = $query->count();
            if (! $dry) {
                $query->delete();
            }
        }

        // 5. Documents older than documents_days (translations + outputs, then orphans).
        if ($docsCutoff = $cutoff('documents_days')) {
            $translations = DocumentTranslation::query()->where('created_at', '<', $docsCutoff)->get();
            $counts['document_translations'] = $translations->count();
            foreach ($translations as $translation) {
                if (! $dry) {
                    $files->delete($translation->output_path);
                    $translation->delete();
                }
            }

            $documents = Document::query()
                ->where('created_at', '<', $docsCutoff)
                ->whereDoesntHave('translations')
                ->get();
            $counts['documents'] = $documents->count();
            foreach ($documents as $document) {
                if (! $dry) {
                    $files->delete($document->stored_path);
                    $document->delete();
                }
            }
        }

        // 6. Assistant conversations.
        if ($convCutoff = $cutoff('conversations_days')) {
            $query = AiConversation::query()->where('created_at', '<', $convCutoff);
            $counts['conversations'] = $query->count();
            if (! $dry) {
                $query->delete();
            }
        }

        // 7. Usage logs.
        if ($usageCutoff = $cutoff('usage_logs_days')) {
            $query = UsageLog::query()->where('created_at', '<', $usageCutoff);
            $counts['usage_logs'] = $query->count();
            if (! $dry) {
                $query->delete();
            }
        }

        // 8. Audit logs.
        if ($auditCutoff = $cutoff('audit_logs_days')) {
            $query = AuditLog::query()->where('created_at', '<', $auditCutoff);
            $counts['audit_logs'] = $query->count();
            if (! $dry) {
                $query->delete();
            }
        }

        $summary = collect($counts)->filter(fn ($count) => $count > 0)->map(fn ($count, $key) => "{$key}={$count}")->implode(', ');
        $this->info(($dry ? '[dry-run] ' : '').'Retention purge complete: '.($summary ?: 'nothing to purge'));

        return self::SUCCESS;
    }
}
