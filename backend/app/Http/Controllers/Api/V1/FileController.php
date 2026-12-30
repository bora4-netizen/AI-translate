<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Models\DocumentTranslation;
use App\Models\ImageTranslation;
use App\Models\VoiceRecord;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves private files exclusively through short-lived signed URLs.
 */
class FileController extends ApiController
{
    protected const DOCUMENT_MIMES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    public function __construct(protected FileStorageService $files) {}

    public function documentDownload(Request $request, DocumentTranslation $documentTranslation): StreamedResponse
    {
        if ($documentTranslation->status !== 'completed' || ! $documentTranslation->output_path) {
            throw new ApiException('file_not_ready', 'The translated document is not ready for download.', 404);
        }

        $document = $documentTranslation->document;
        $extension = $documentTranslation->output_format ?: $document?->extension ?: 'txt';
        $mime = self::DOCUMENT_MIMES[$extension] ?? 'application/octet-stream';
        $base = pathinfo($document?->original_name ?: 'document', PATHINFO_FILENAME);
        $filename = $base.'-'.$documentTranslation->target_language.'.'.$extension;
        $inline = $request->boolean('inline');

        return $this->stream($documentTranslation->output_path, $mime, $filename, $inline);
    }

    public function imageOriginal(Request $request, ImageTranslation $imageTranslation): StreamedResponse
    {
        $filename = $imageTranslation->original_name ?: 'image';

        return $this->stream($imageTranslation->original_path, $imageTranslation->mime_type, $filename, ! $request->boolean('download'));
    }

    public function imageTranslated(Request $request, ImageTranslation $imageTranslation): StreamedResponse
    {
        if (! $imageTranslation->translated_image_path) {
            throw new ApiException('file_not_found', 'The translated image is not available.', 404);
        }

        $base = pathinfo($imageTranslation->original_name ?: 'image', PATHINFO_FILENAME);

        return $this->stream(
            $imageTranslation->translated_image_path,
            'image/svg+xml',
            $base.'-'.$imageTranslation->target_language.'.svg',
            ! $request->boolean('download'),
            ['Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'"],
        );
    }

    public function voiceInput(Request $request, VoiceRecord $voiceRecord): StreamedResponse
    {
        return $this->stream($voiceRecord->input_path, $voiceRecord->input_mime ?: 'application/octet-stream', 'voice-input-'.$voiceRecord->id, true);
    }

    public function voiceOutput(Request $request, VoiceRecord $voiceRecord): StreamedResponse
    {
        $extension = $this->extensionForMime($voiceRecord->output_mime ?: 'audio/mpeg');

        return $this->stream($voiceRecord->output_path, $voiceRecord->output_mime ?: 'audio/mpeg', 'voice-output-'.$voiceRecord->id.'.'.$extension, ! $request->boolean('download'));
    }

    public function tts(Request $request, string $path): StreamedResponse
    {
        if (! preg_match('#^tts/[a-f0-9-]{36}\.(mp3|wav|opus|aac|flac)$#', $path)) {
            throw new ApiException('not_found', 'The requested file was not found.', 404);
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $mime = match ($extension) {
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'opus' => 'audio/ogg',
            'aac' => 'audio/aac',
            'flac' => 'audio/flac',
            default => 'application/octet-stream',
        };
        $inline = ! $request->boolean('download');

        return $this->stream($path, $mime, 'speech.'.$extension, $inline);
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function stream(?string $path, string $mime, string $filename, bool $inline, array $extraHeaders = []): StreamedResponse
    {
        if (! $path || ! $this->files->exists($path)) {
            throw new ApiException('file_not_found', 'The requested file is no longer available.', 404);
        }

        $safeName = str_replace(['"', "\r", "\n"], '', $filename);
        $asciiName = preg_replace('/[^\x20-\x7E]/', '_', $safeName) ?: 'file';
        $disposition = $inline ? 'inline' : 'attachment';

        $headers = array_merge([
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$asciiName.'"; filename*=UTF-8\'\''.rawurlencode($safeName),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ], $extraHeaders);

        $size = $this->files->size($path);

        if ($size > 0) {
            $headers['Content-Length'] = (string) $size;
        }

        return response()->stream(function () use ($path) {
            $stream = $this->files->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, $headers);
    }

    protected function extensionForMime(string $mime): string
    {
        return match (true) {
            str_contains($mime, 'mpeg'), str_contains($mime, 'mp3') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            str_contains($mime, 'ogg'), str_contains($mime, 'opus') => 'ogg',
            str_contains($mime, 'mp4'), str_contains($mime, 'aac') => 'm4a',
            str_contains($mime, 'flac') => 'flac',
            default => 'mp3',
        };
    }
}
