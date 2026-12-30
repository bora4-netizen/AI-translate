<?php

namespace App\Services\Security;

use App\Exceptions\FileValidationException;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class FileValidationService
{
    /**
     * Validate an uploaded image (real MIME, extension, binary signature, dimensions).
     *
     * @return array{mime: string, extension: string, width: int, height: int}
     */
    public function validateImage(UploadedFile $file): array
    {
        $this->assertUploadedOk($file, 'image');

        $ext = $this->clientExtension($file);
        $allowedExt = (array) config('linguaai.ocr.allowed_extensions', ['jpg', 'jpeg', 'png', 'webp']);

        if (! in_array($ext, $allowedExt, true)) {
            throw new FileValidationException('Unsupported image format. Allowed formats: JPG, JPEG, PNG and WebP.');
        }

        $maxKb = (int) config('linguaai.ocr.max_upload_kb', 10240);
        if ($file->getSize() > $maxKb * 1024) {
            throw new FileValidationException('The image is too large. Maximum size is '.round($maxKb / 1024, 1).' MB.');
        }

        $realMime = (string) $file->getMimeType();
        $allowedMimes = (array) config('linguaai.ocr.allowed_mimes', ['image/jpeg', 'image/png', 'image/webp']);

        if (! in_array($realMime, $allowedMimes, true)) {
            throw new FileValidationException('The file content does not match a supported image type (JPG, PNG, WebP).');
        }

        $info = @getimagesize($file->getRealPath());

        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new FileValidationException('The uploaded file is not a valid image.');
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        $maxDim = (int) config('linguaai.ocr.max_dimension', 8000);

        if ($width < 8 || $height < 8) {
            throw new FileValidationException('The image is too small to process (minimum 8×8 pixels).');
        }

        if ($width > $maxDim || $height > $maxDim) {
            throw new FileValidationException("The image dimensions are too large (maximum {$maxDim}px per side).");
        }

        // Verify the detected type matches the claimed extension.
        $expected = match ($ext) {
            'jpg', 'jpeg' => ['image/jpeg', IMAGETYPE_JPEG],
            'png' => ['image/png', IMAGETYPE_PNG],
            'webp' => ['image/webp', IMAGETYPE_WEBP],
            default => [null, null],
        };

        if ($expected[0] !== $realMime || (int) $info[2] !== $expected[1]) {
            throw new FileValidationException('The image extension does not match its actual content.');
        }

        return [
            'mime' => $realMime,
            'extension' => $ext === 'jpeg' ? 'jpg' : $ext,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Validate an uploaded audio file for speech-to-text.
     *
     * @return array{mime: string, extension: string}
     */
    public function validateAudio(UploadedFile $file): array
    {
        $this->assertUploadedOk($file, 'audio');

        $ext = $this->clientExtension($file);
        $allowedExt = (array) config('linguaai.stt.allowed_extensions', ['mp3', 'wav', 'webm', 'ogg', 'm4a', 'mp4', 'flac']);

        if (! in_array($ext, $allowedExt, true)) {
            throw new FileValidationException('Unsupported audio format. Allowed formats: MP3, WAV, WebM, OGG, M4A, FLAC.');
        }

        $maxKb = (int) config('linguaai.stt.max_upload_kb', 25600);
        if ($file->getSize() > $maxKb * 1024) {
            throw new FileValidationException('The audio file is too large. Maximum size is '.round($maxKb / 1024, 1).' MB.');
        }

        if ($file->getSize() < 64) {
            throw new FileValidationException('The audio file is empty or too short.');
        }

        $realMime = (string) $file->getMimeType();
        $allowedMimes = (array) config('linguaai.stt.allowed_mimes', []);

        if (! in_array($realMime, $allowedMimes, true)) {
            throw new FileValidationException('The file content does not match a supported audio type.');
        }

        if (! $this->matchesAudioSignature($ext, $file->getRealPath())) {
            throw new FileValidationException('The audio file appears to be corrupted or is not a valid '.strtoupper($ext).' file.');
        }

        return ['mime' => $realMime, 'extension' => $ext];
    }

    /**
     * Validate an uploaded document (PDF, DOCX, TXT, PPTX, XLSX).
     *
     * @return array{mime: string, extension: string, size: int}
     */
    public function validateDocument(UploadedFile $file): array
    {
        $this->assertUploadedOk($file, 'document');

        $ext = $this->clientExtension($file);
        $allowedExt = (array) config('linguaai.documents.allowed_extensions', ['pdf', 'docx', 'txt', 'pptx', 'xlsx']);

        if (! in_array($ext, $allowedExt, true)) {
            throw new FileValidationException('Unsupported document format. Allowed formats: PDF, DOCX, TXT, PPTX and XLSX.');
        }

        $maxKb = (int) config('linguaai.documents.max_upload_kb', 51200);
        if ($file->getSize() > $maxKb * 1024) {
            throw new FileValidationException('The document is too large. Maximum size is '.round($maxKb / 1024, 1).' MB.');
        }

        if ($file->getSize() < 8) {
            throw new FileValidationException('The uploaded file is empty.');
        }

        $realMime = (string) $file->getMimeType();
        $mimeMap = (array) config('linguaai.documents.mime_map', []);
        $allowedMimes = (array) ($mimeMap[$ext] ?? []);

        if (! in_array($realMime, $allowedMimes, true)) {
            throw new FileValidationException('The file content does not match the .'.$ext.' extension.');
        }

        $path = $file->getRealPath();

        match ($ext) {
            'pdf' => $this->validatePdf($path),
            'docx', 'xlsx', 'pptx' => $this->validateOfficeZip($path, $ext),
            'txt' => $this->validateTxt($path),
        };

        return ['mime' => $realMime, 'extension' => $ext, 'size' => (int) $file->getSize()];
    }

    protected function validatePdf(string $path): void
    {
        $handle = fopen($path, 'rb');
        $head = $handle ? (string) fread($handle, 1024) : '';
        if ($handle) {
            fclose($handle);
        }

        if (! str_contains($head, '%PDF-')) {
            throw new FileValidationException('The file is not a valid PDF document.');
        }

        if (preg_match('/\/JavaScript|\/JS\s|\/Launch|\/OpenAction\s*<<[^>]*\/S\s*\/JS/i', (string) file_get_contents($path, false, null, 0, 2_000_000))) {
            // Active content is refused outright; translated PDFs are regenerated anyway.
            throw new FileValidationException('PDF files containing embedded JavaScript or launch actions are not accepted.');
        }
    }

    protected function validateOfficeZip(string $path, string $ext): void
    {
        $required = [
            'docx' => 'word/document.xml',
            'xlsx' => 'xl/workbook.xml',
            'pptx' => 'ppt/presentation.xml',
        ][$ext];

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new FileValidationException('The file is not a valid '.strtoupper($ext).' document (invalid archive).');
        }

        try {
            $maxEntries = (int) config('linguaai.documents.max_zip_entries', 5000);
            $maxUncompressed = (int) config('linguaai.documents.max_uncompressed_mb', 200) * 1024 * 1024;

            if ($zip->numFiles <= 0 || $zip->numFiles > $maxEntries) {
                throw new FileValidationException('The document archive contains an unsupported number of entries.');
            }

            $totalUncompressed = 0;
            $hasRequired = false;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if (! is_array($stat)) {
                    continue;
                }

                $name = (string) $stat['name'];

                if (str_contains($name, '../') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    throw new FileValidationException('The document archive contains unsafe file paths.');
                }

                if (preg_match('/vbaProject\.bin$/i', $name)) {
                    throw new FileValidationException('Documents containing macros are not accepted.');
                }

                if ($name === $required) {
                    $hasRequired = true;
                }

                $totalUncompressed += (int) ($stat['size'] ?? 0);

                if ($totalUncompressed > $maxUncompressed) {
                    throw new FileValidationException('The document expands to an unsafe size and was rejected.');
                }
            }

            if (! $hasRequired) {
                throw new FileValidationException('The file is not a valid '.strtoupper($ext).' document.');
            }

            // Also refuse encrypted archives.
            if ($zip->statIndex(0) !== false && method_exists($zip, 'getStatusString') && $zip->numFiles > 0) {
                $first = $zip->statIndex(0);
                if (is_array($first) && (($first['encryption_method'] ?? 0) !== 0)) {
                    throw new FileValidationException('Password-protected documents are not supported.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    protected function validateTxt(string $path): void
    {
        $contents = (string) file_get_contents($path);
        $isUtf16 = str_starts_with($contents, "\xFF\xFE") || str_starts_with($contents, "\xFE\xFF");

        if (! $isUtf16 && str_contains(substr($contents, 0, 8192), "\0")) {
            throw new FileValidationException('The text file appears to be binary data, not plain text.');
        }

        if (trim($contents) === '') {
            throw new FileValidationException('The text file is empty.');
        }
    }

    protected function matchesAudioSignature(string $ext, string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 64);

        return match ($ext) {
            'mp3' => str_starts_with($head, 'ID3') || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0),
            'wav' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE',
            'ogg' => str_starts_with($head, 'OggS'),
            'flac' => str_starts_with($head, 'fLaC'),
            'webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            'm4a', 'mp4' => substr($head, 4, 4) === 'ftyp',
            default => false,
        };
    }

    protected function clientExtension(UploadedFile $file): string
    {
        return strtolower(trim((string) $file->getClientOriginalExtension()));
    }

    protected function assertUploadedOk(UploadedFile $file, string $kind): void
    {
        if (! $file->isValid()) {
            throw new FileValidationException("The {$kind} upload did not complete successfully. Please try again.");
        }

        if (! is_file($file->getRealPath())) {
            throw new FileValidationException("The {$kind} upload is missing.");
        }
    }
}
