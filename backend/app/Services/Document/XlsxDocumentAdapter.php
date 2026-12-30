<?php

namespace App\Services\Document;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * XLSX adapter. Every text cell (including shared strings and rich text) is
 * translated individually; cell values are replaced in place so styles,
 * column widths, formulas, number formats and sheet structure are preserved.
 */
class XlsxDocumentAdapter implements DocumentAdapter
{
    protected ?Spreadsheet $spreadsheet = null;

    /** @var array<int, array{sheet: int, coordinate: string, text: string}> */
    protected array $refs = [];

    public function outputExtension(): string
    {
        return 'xlsx';
    }

    public function extract(string $inputPath): DocumentContent
    {
        $this->spreadsheet = IOFactory::load($inputPath);
        $this->refs = [];

        foreach ($this->spreadsheet->getAllSheets() as $sheetIndex => $sheet) {
            foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                $value = $cell->getValue();

                if ($value instanceof RichText) {
                    $text = $value->getPlainText();
                } elseif (is_string($value)) {
                    // Formulas are preserved verbatim; only literal strings are translated.
                    if (str_starts_with(ltrim($value), '=')) {
                        continue;
                    }
                    $text = $value;
                } else {
                    continue;
                }

                if (trim($text) === '') {
                    continue;
                }

                $this->refs[] = ['sheet' => $sheetIndex, 'coordinate' => $coordinate, 'text' => $text];
            }
        }

        $segments = array_column($this->refs, 'text');

        return new DocumentContent($segments, implode("\n", $segments));
    }

    public function write(array $translations, string $outputPath): void
    {
        if (! $this->spreadsheet) {
            throw new \RuntimeException('XLSX adapter was not extracted before writing.');
        }

        $sheets = $this->spreadsheet->getAllSheets();

        foreach ($this->refs as $i => $ref) {
            $translation = $translations[$i] ?? $ref['text'];

            // Guard against spreadsheet formula injection in translated output.
            if (is_string($translation) && $translation !== '' && in_array($translation[0], ['=', '+', '-', '@'], true)) {
                $translation = "'".$translation;
            }

            $sheets[$ref['sheet']]->setCellValueExplicit($ref['coordinate'], $translation, DataType::TYPE_STRING);
        }

        $writer = IOFactory::createWriter($this->spreadsheet, 'Xlsx');
        $writer->save($outputPath);
    }
}
