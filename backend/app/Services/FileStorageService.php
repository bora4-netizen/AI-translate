<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * All user files live on a private disk. Files are never exposed through a
 * public URL; access is granted through short-lived signed routes.
 */
class FileStorageService
{
    public function disk(): string
    {
        return (string) config('linguaai.storage.disk', 'private');
    }

    /**
     * @return array{path: string, size: int, mime: string, checksum: string, extension: string}
     */
    public function storeUploadedFile(UploadedFile $file, string $directory, string $extension): array
    {
        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin');
        $name = Str::uuid()->toString().'.'.$extension;
        $path = trim($directory, '/').'/'.$name;

        $stream = fopen($file->getRealPath(), 'r');

        try {
            Storage::disk($this->disk())->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'path' => $path,
            'size' => (int) $file->getSize(),
            'mime' => (string) $file->getMimeType(),
            'checksum' => hash_file('sha256', $file->getRealPath()) ?: '',
            'extension' => $extension,
        ];
    }

    /**
     * Move/copy a locally generated file into private storage without loading
     * the whole file into memory as a string.
     *
     * @return array{path: string, size: int}
     */
    public function storeLocalFile(string $localPath, string $directory, string $extension): array
    {
        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin');
        $path = trim($directory, '/').'/'.Str::uuid()->toString().'.'.$extension;
        $stream = fopen($localPath, 'r');

        try {
            Storage::disk($this->disk())->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return ['path' => $path, 'size' => (int) filesize($localPath)];
    }

    public function storeContents(string $contents, string $directory, string $extension): string
    {
        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin');
        $path = trim($directory, '/').'/'.Str::uuid()->toString().'.'.$extension;
        Storage::disk($this->disk())->put($path, $contents);

        return $path;
    }

    public function path(string $path): string
    {
        return Storage::disk($this->disk())->path($path);
    }

    public function exists(string $path): bool
    {
        return Storage::disk($this->disk())->exists($path);
    }

    public function size(string $path): int
    {
        return (int) Storage::disk($this->disk())->size($path);
    }

    /** @return resource|null */
    public function readStream(string $path)
    {
        return Storage::disk($this->disk())->readStream($path);
    }

    public function get(string $path): ?string
    {
        return Storage::disk($this->disk())->get($path);
    }

    public function delete(?string $path): void
    {
        if ($path && $path !== '') {
            Storage::disk($this->disk())->delete($path);
        }
    }

    /** @param array<int, string|null> $paths */
    public function deleteMany(array $paths): void
    {
        foreach ($paths as $path) {
            $this->delete($path);
        }
    }

    /**
     * Create a temporary signed URL for a named file-serving route.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function temporarySignedUrl(string $routeName, array $parameters, ?int $ttlMinutes = null): string
    {
        $ttl = $ttlMinutes ?? (int) config('linguaai.storage.signed_url_ttl_minutes', 60);

        return URL::temporarySignedRoute($routeName, now()->addMinutes(max(1, $ttl)), $parameters);
    }

    public function expiresAt(?int $ttlMinutes = null): string
    {
        $ttl = $ttlMinutes ?? (int) config('linguaai.storage.signed_url_ttl_minutes', 60);

        return now()->addMinutes($ttl)->toIso8601String();
    }
}
