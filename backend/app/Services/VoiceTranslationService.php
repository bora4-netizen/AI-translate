<?php

namespace App\Services;

use App\Exceptions\ProviderNotConfiguredException;
use App\Exceptions\UnsupportedLanguageException;
use App\Models\User;
use App\Models\VoiceRecord;
use App\Models\VoiceSession;
use App\Services\Security\FileValidationService;
use App\Services\Security\MalwareScanService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VoiceTranslationService
{
    public function __construct(
        protected SpeechToTextService $stt,
        protected TextToSpeechService $tts,
        protected TranslationService $translator,
        protected LanguageDetectionService $detector,
        protected LanguageRepository $languages,
        protected FileValidationService $validator,
        protected MalwareScanService $scanner,
        protected FileStorageService $files,
        protected UsageTrackingService $usage,
        protected SettingsService $settings,
    ) {}

    /**
     * Full voice pipeline: validate → transcribe → translate → synthesize.
     * Real speech recognition and translation; nothing is simulated.
     */
    public function translateVoice(
        UploadedFile $audio,
        string $targetLanguage,
        string $sourceLanguage = 'auto',
        string $mode = 'single',
        ?string $sessionUuid = null,
        ?string $speakerLabel = null,
        ?User $user = null,
        ?string $ip = null,
    ): VoiceRecord {
        $started = microtime(true);

        $target = $this->languages->normalize($targetLanguage);

        if (! $target) {
            throw new UnsupportedLanguageException($targetLanguage, 'target_language');
        }

        $source = strtolower(trim($sourceLanguage)) === 'auto' || trim($sourceLanguage) === ''
            ? 'auto'
            : $this->languages->normalize($sourceLanguage);

        if (! $source) {
            throw new UnsupportedLanguageException($sourceLanguage, 'source_language');
        }

        if ($source !== 'auto' && $source === $target) {
            throw ValidationException::withMessages(['target_language' => 'The source and target languages must be different.']);
        }

        // Fail fast with a clear message if speech services are not configured.
        if (! $this->stt->configured()) {
            throw new ProviderNotConfiguredException('openai', 'speech_to_text');
        }

        $audioInfo = $this->validator->validateAudio($audio);
        $this->scanner->scanOrFail($audio->getRealPath(), 'voice_upload');

        $stored = $this->files->storeUploadedFile($audio, 'voice/input', $audioInfo['extension']);

        $session = $this->resolveSession($sessionUuid, $user, $ip, $mode, $source, $target);
        $speaker = $speakerLabel ?: ($session->records()->count() % 2 === 0 ? 'Speaker A' : 'Speaker B');

        $record = VoiceRecord::create([
            'voice_session_id' => $session->id,
            'user_id' => $user?->id,
            'direction' => 'input',
            'speaker_label' => $speaker,
            'input_path' => $stored['path'],
            'input_mime' => $audioInfo['mime'],
            'source_language' => $source === 'auto' ? null : $source,
            'target_language' => $target,
        ]);

        try {
            $transcription = $this->stt->transcribe(
                $this->files->path($stored['path']),
                $source === 'auto' ? null : $source,
                $audioInfo['mime'],
                $user,
                $ip,
                'speech_to_text',
                false,
                ['voice_record_id' => $record->id, 'session_uuid' => $session->session_uuid],
            );

            $transcript = $transcription->text;

            $resolvedSource = $transcription->language
                ? ($this->languages->normalize($transcription->language) ?? $this->detector->detect($transcript, false)->language)
                : $this->detector->detect($transcript, false)->language;

            if ($resolvedSource === $target) {
                $translatedText = $transcript;
                $provider = $transcription->provider;
                $model = $transcription->model;
            } else {
                $translated = $this->translator->translateText(
                    text: $transcript,
                    source: $resolvedSource,
                    target: $target,
                    options: ['mode' => 'standard'],
                    user: $user,
                    ip: $ip,
                    feature: 'text_translation',
                    persist: false,
                    billable: false,
                    meta: ['context' => 'voice_translation', 'voice_record_id' => $record->id],
                );
                $translatedText = $translated->translation->translated_text;
                $provider = $translated->translation->provider;
                $model = $translated->translation->model;
            }

            $outputPath = null;
            $outputMime = null;
            $error = null;

            try {
                $speech = $this->tts->synthesize(
                    text: $translatedText,
                    language: $target,
                    voice: $user?->resolvedSettings()->default_voice,
                    user: $user,
                    ip: $ip,
                    feature: 'text_to_speech',
                    billable: false,
                    meta: ['context' => 'voice_translation', 'voice_record_id' => $record->id],
                    sourceCharacters: mb_strlen($translatedText),
                );
                $outputPath = $this->files->storeContents($speech->audio, 'voice/output', $speech->format);
                $outputMime = $speech->mimeType;
            } catch (\Throwable $ttsError) {
                // Text results are still valuable if speech synthesis fails.
                Log::warning('Voice translation TTS failed', ['record_id' => $record->id, 'error' => $ttsError->getMessage()]);
                $error = $ttsError instanceof \App\Exceptions\ApiException
                    ? $ttsError->getMessage()
                    : 'Speech audio could not be generated for this translation.';
            }

            $record->update([
                'output_path' => $outputPath,
                'output_mime' => $outputMime,
                'duration_seconds' => $transcription->durationSeconds,
                'transcript' => $transcript,
                'translated_text' => $translatedText,
                'source_language' => $resolvedSource,
                'target_language' => $target,
                'provider' => $provider,
                'model' => $model,
                'error_message' => $error,
            ]);

            $session->update([
                'source_language' => $resolvedSource,
                'target_language' => $target,
                'status' => 'active',
            ]);

            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => 'voice_translation',
                'provider' => $provider,
                'model' => $model,
                'status' => 'success',
                'billable' => true,
                'units' => 1,
                'cost_usd' => 0,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'metadata' => [
                    'voice_record_id' => $record->id,
                    'session_uuid' => $session->session_uuid,
                    'source_language' => $resolvedSource,
                    'target_language' => $target,
                    'mode' => $mode,
                ],
            ]);
        } catch (\Throwable $e) {
            $record->update(['error_message' => $e instanceof \App\Exceptions\ApiException ? $e->getMessage() : 'Voice translation failed.']);

            $this->usage->record([
                'user_id' => $user?->id,
                'ip_address' => $ip,
                'feature' => 'voice_translation',
                'status' => 'failed',
                'billable' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_code' => $e instanceof \App\Exceptions\ApiException ? $e->errorCode : 'provider_error',
                'metadata' => ['voice_record_id' => $record->id, 'session_uuid' => $session->session_uuid],
            ]);

            throw $e;
        }

        return $record->fresh(['session']) ?? $record;
    }

    protected function resolveSession(?string $uuid, ?User $user, ?string $ip, string $mode, string $source, string $target): VoiceSession
    {
        if ($uuid && Str::isUuid($uuid)) {
            $existing = VoiceSession::query()->where('session_uuid', $uuid)->first();

            if ($existing && (! $existing->user_id || $existing->user_id === $user?->id)) {
                return $existing;
            }
        }

        return VoiceSession::create([
            'user_id' => $user?->id,
            'session_uuid' => (string) Str::uuid(),
            'mode' => in_array($mode, ['single', 'conversation'], true) ? $mode : 'single',
            'source_language' => $source === 'auto' ? null : $source,
            'target_language' => $target,
            'status' => 'active',
            'ip_address' => $ip,
            'started_at' => now(),
        ]);
    }
}
