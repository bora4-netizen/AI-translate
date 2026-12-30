<?php

namespace Tests\Support;

use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpPresentation\IOFactory as PresentationIOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Style\Font;

class Fixtures
{
    public static function tempPath(string $extension): string
    {
        return sys_get_temp_dir().'/linguaai-test-'.bin2hex(random_bytes(8)).'.'.$extension;
    }

    public static function upload(string $name, string $contents, ?string $mime = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    /** A valid 16x16 (or custom) truecolor PNG generated without GD. */
    public static function pngBytes(int $width = 32, int $height = 32, array $rgb = [124, 58, 237]): string
    {
        $raw = '';

        for ($y = 0; $y < $height; $y++) {
            $raw .= chr(0); // filter type 0
            for ($x = 0; $x < $width; $x++) {
                $raw .= chr($rgb[0]).chr($rgb[1]).chr($rgb[2]);
            }
        }

        $chunk = function (string $type, string $data): string {
            return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        };

        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', $ihdr)
            .$chunk('IDAT', gzcompress($raw, 6))
            .$chunk('IEND', '');
    }

    /** A minimal valid 8kHz 8-bit mono WAV (0.2 seconds of silence). */
    public static function wavBytes(int $samples = 1600): string
    {
        $data = str_repeat("\x80", $samples);
        $fmt = pack('vvVVvv', 1, 1, 8000, 8000, 1, 8);

        return 'RIFF'.pack('V', 36 + strlen($data)).'WAVE'
            .'fmt '.pack('V', 16).$fmt
            .'data'.pack('V', strlen($data)).$data;
    }

    public static function eicar(): string
    {
        return 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
    }

    public static function pdf(string $text = 'Quarterly Report'): string
    {
        $dompdf = new Dompdf;
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $dompdf->loadHtml("<html><body><h1>{$escaped}</h1><p>Welcome to the annual conference in Phnom Penh.</p><p>The weather is warm and sunny today.</p></body></html>");
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function scannedPdf(): string
    {
        // A PDF with almost no extractable text (below the OCR threshold), so the
        // pipeline rasterises it with pdftoppm and runs OCR.
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<html><body><p style="font-size:48px">Hi</p></body></html>');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function docx(): string
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        $section->addTitle('Project Proposal', 1);
        $section->addText('Hello world from the first paragraph.', ['bold' => true, 'size' => 12]);
        $section->addText('The second paragraph explains the budget.');
        $section->addListItem('First list item', 0);
        $section->addListItem('Second list item', 0);

        $table = $section->addTable(['borderSize' => 6]);
        $row = $table->addRow();
        $row->addCell(2500)->addText('Name');
        $row->addCell(2500)->addText('Value');

        $header = $section->addHeader();
        $header->addText('Confidential header');

        $path = self::tempPath('docx');
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($path);

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    public static function xlsx(): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Budget');
        $sheet->setCellValue('A1', 'Item');
        $sheet->setCellValue('B1', 'Amount');
        $sheet->setCellValue('A2', 'Translation services');
        $sheet->setCellValue('B2', 1500);
        $sheet->setCellValue('A3', 'Total');
        $sheet->setCellValue('B3', '=SUM(B2:B2)');
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDDEEFF');
        $sheet->getColumnDimension('A')->setWidth(35);

        $path = self::tempPath('xlsx');
        SpreadsheetIOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    public static function pptx(): string
    {
        $presentation = new PhpPresentation;
        $slide = $presentation->getActiveSlide();

        $title = $slide->createRichTextShape()->setHeight(100)->setWidth(600)->setOffsetX(50)->setOffsetY(30);
        $title->getActiveParagraph()->setAlignment((new Alignment)->setHorizontal(Alignment::HORIZONTAL_CENTER));
        $title->createTextRun('Welcome to LinguaAI');

        $body = $slide->createRichTextShape()->setHeight(200)->setWidth(600)->setOffsetX(50)->setOffsetY(150);
        $body->createTextRun('This presentation explains our translation platform.');
        $body->createParagraph()->createTextRun('Second paragraph on the slide');

        $path = self::tempPath('pptx');
        PresentationIOFactory::createWriter($presentation, 'PowerPoint2007')->save($path);
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
