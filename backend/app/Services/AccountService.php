<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\Document;
use App\Models\ImageTranslation;
use App\Models\Translation;
use App\Models\User;
use App\Models\VoiceSession;
use Illuminate\Support\Facades\DB;

/**
 * Handles complete removal of a user's private data (GDPR-style deletion)
 * including files stored on the private disk.
 */
class AccountService
{
    public function __construct(protected FileStorageService $files) {}

    public function deleteAccount(User $user): void
    {
        $paths = [];

        foreach (Document::where('user_id', $user->id)->with('translations')->get() as $document) {
            $paths[] = $document->stored_path;
            foreach ($document->translations as $translation) {
                $paths[] = $translation->output_path;
            }
        }

        foreach (ImageTranslation::where('user_id', $user->id)->get() as $image) {
            $paths[] = $image->original_path;
            $paths[] = $image->translated_image_path;
        }

        foreach (VoiceSession::where('user_id', $user->id)->with('records')->get() as $session) {
            foreach ($session->records as $record) {
                $paths[] = $record->input_path;
                $paths[] = $record->output_path;
            }
        }

        // Remove stored files first; DB rows are removed in the transaction below.
        $this->files->deleteMany(array_filter($paths));

        DB::transaction(function () use ($user) {
            Translation::where('user_id', $user->id)->delete();
            AiConversation::where('user_id', $user->id)->delete();
            $user->tokens()->delete();
            $user->delete();
        });
    }
}
