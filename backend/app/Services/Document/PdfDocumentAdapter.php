<?php

namespace App\Services\Document;

use App\Exceptions\ApiException;
use Dompdf\Dompdf;
use Dompdf\Options;
use Smalot\PdfParser\Parser;

/**
 * PDF adapter. Extracts text with Smalot PDF Parser and falls back to vision
 * OCR (PdfOcrService) when the PDF is scanned / has no text layer. Because
 * PDF layout reconstruction is unreliable, the translated PDF is generated
 * as a clean, readable document (A4) with embedded Khmer/Thai/Lao/Myanmar
 * fonts via Dompdf. Use DOCX output for pixel-faithful formatting.
 */
class PdfDocumentAdapter implements DocumentAdapter
{
    protected string $targetLanguage = 'en';

    protected string $direction = 'ltr';

    protected string $inputPath = '';

    protected bool $usedOcr = false;

    public function __construct(protected PdfOcrService $pdfOcr) {}

    public function outputExtension(): string
    {
        return 'pdf';
    }

    public function setTargetLanguage(string $code, string $direction = 'ltr'): void
    {
        $this->targetLanguage = $code;
        $this->direction = $direction === 'rtl' ? 'rtl' : 'ltr';
    }

    public function extract(string $inputPath): DocumentContent
    {
        $this->inputPath = $inputPath;
        $this->usedOcr = false;
        $pageCount = null;
        $text = '';

        try {
            $parser = new Parser;
            $pdf = $parser->parseFile($inputPath);
            $pageCount = count($pdf->getPages());
            $text = $pdf->getText();
        } catch (\Throwable $e) {
            throw new ApiException('pdf_parse_failed', 'The PDF could not be read. It may be corrupted or password-protected.', 422);
        }

        $segments = $this->splitIntoParagraphs($text);
        $letters = $this->countLetters($text);

        // Scanned PDFs contain little or no extractable text → use OCR.
        if ($letters < 20 || ($pageCount > 0 && $letters / $pageCount < 12)) {
            $ocr = $this->pdfOcr->extract($inputPath, [], 30);
            $this->usedOcr = true;

            return new DocumentContent(
                segments: $ocr['segments'],
                fullText: $ocr['text'],
                usedOcr: true,
                pageCount: $ocr['page_count'],
            );
        }

        return new DocumentContent(
            segments: $segments,
            fullText: implode("\n\n", $segments),
            usedOcr: false,
            pageCount: $pageCount,
        );
    }

    public function write(array $translations, string $outputPath): void
    {
        $paragraphs = '';

        foreach (array_values($translations) as $translation) {
            $paragraphs .= '<p>'.nl2br(htmlspecialchars((string) $translation, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>';
        }

        $dir = $this->direction;
        $lang = htmlspecialchars($this->targetLanguage, ENT_QUOTES, 'UTF-8');

        $fontFaces = '';
        $fonts = [
            'LinguaKhmer' => 'NotoSansKhmer-Regular.ttf',
            'LinguaThai' => 'NotoSansThai-Regular.ttf',
            'LinguaLao' => 'NotoSansLao-Regular.ttf',
            'LinguaMyanmar' => 'NotoSansMyanmar-Regular.ttf',
        ];

        foreach ($fonts as $family => $file) {
            $path = resource_path('fonts/'.$file);

            if (is_file($path)) {
                $fontFaces .= "@font-face { font-family: '{$family}'; font-style: normal; font-weight: normal; src: url('file://{$path}') format('truetype'); }\n";
            }
        }

        $html = '<!DOCTYPE html><html lang="'.$lang.'" dir="'.$dir.'"><head><meta charset="utf-8"><title>LinguaAI translated document</title><style>'
            .$fontFaces
            ."body { font-family: 'DejaVu Sans', 'LinguaKhmer', 'LinguaThai', 'LinguaLao', 'LinguaMyanmar', sans-serif; font-size: 12pt; line-height: 1.8; color: #111827; }"
            .'p { margin: 0 0 10pt 0; }'
            .'</style></head><body>'.$paragraphs.'</body></html>';

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot(base_path());
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(storage_path('framework/dompdf'));
        $options->setFontCache(storage_path('framework/dompdf-fonts'));

        foreach ([storage_path('framework/dompdf'), storage_path('framework/dompdf-fonts')] as $dirPath) {
            if (! is_dir($dirPath)) {
                @mkdir($dirPath, 0775, true);
            }
        }

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        file_put_contents($outputPath, $dompdf->output());
    }

    /**
     * @return array<int, string>
     */
    protected function splitIntoParagraphs(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\xC2\xA0"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;

        $blocks = preg_split('/\n\s*\n/u', $text) ?: [];

        $blocks = array_values(array_filter(array_map(function ($block) {
            $lines = array_map('trim', explode("\n", $block));

            return trim(implode("\n", array_filter($lines, fn ($l) => $l !== '')));
        }, $blocks), fn ($b) => $b !== ''));

        // Some PDFs only use single newlines between visual lines.
        if (count($blocks) <= 1) {
            $lines = preg_split('/\n/u', trim($text)) ?: [];
            $blocks = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
        }

        return $blocks;
    }

    protected function countLetters(string $text): int
    {
        return (int) preg_match_all('/[\p{L}]/u', $text);
    }
}
