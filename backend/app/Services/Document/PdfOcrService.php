<?php

namespace App\Services\Document;

use App\Exceptions\ApiException;
use App\Services\ImageOCRService;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * OCR fallback for scanned PDFs: rasterise pages with poppler-utils
 * (pdftoppm) and send each page to the configured vision OCR provider.
 */
class PdfOcrService
{
    public function __construct(
        protected ImageOCRService $ocr,
    ) {}

    /**
     * @param  array<int, string>  $languageHints
     * @return array{segments: array<int, string>, page_count: int, text: string}
     */
    public function extract(string $pdfAbsolutePath, array $languageHints = [], int $maxPages = 30): array
    {
        if (! $this->hasPdftoppm()) {
            throw new ApiException(
                'ocr_unavailable',
                'This PDF appears to be scanned and needs OCR, but the PDF rasteriser (poppler-utils / pdftoppm) is not installed on the server.',
                422,
            );
        }

        $workDir = storage_path('app/tmp/pdf-ocr-'.Str::uuid()->toString());
        @mkdir($workDir, 0750, true);
        $prefix = $workDir.'/page';

        try {
            $result = Process::timeout(240)->run(['pdftoppm', '-png', '-r', '150', $pdfAbsolutePath, $prefix]);

            if (! $result->successful()) {
                throw new ApiException('pdf_render_failed', 'The scanned PDF could not be prepared for OCR. It may be corrupted or password-protected.', 422);
            }

            $pages = glob($prefix.'-*.png') ?: [];
            natsort($pages);

            if ($pages === []) {
                throw new ApiException('no_text_found', 'No readable text was found in this document.', 422);
            }

            if (count($pages) > $maxPages) {
                throw new ApiException('too_many_pages', "This scanned PDF has more than {$maxPages} pages. Please split it into smaller files and try again.", 422);
            }

            $segments = [];

            foreach (array_values($pages) as $pagePath) {
                $pageResult = $this->ocr->extract($pagePath, 'image/png', $languageHints, null, null, ['context' => 'pdf_ocr']);

                foreach ($pageResult->blocks as $block) {
                    $text = trim((string) $block['text']);

                    if ($text !== '') {
                        $segments[] = $text;
                    }
                }
            }

            if ($segments === []) {
                throw new ApiException('no_text_found', 'No readable text was found in this scanned PDF.', 422);
            }

            return [
                'segments' => $segments,
                'page_count' => count($pages),
                'text' => implode("\n", $segments),
            ];
        } finally {
            foreach (glob($workDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($workDir);
        }
    }

    protected function hasPdftoppm(): bool
    {
        try {
            return Process::timeout(5)->run(['which', 'pdftoppm'])->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
