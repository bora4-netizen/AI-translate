<?php

namespace App\Services\Document;

class TxtDocumentAdapter implements DocumentAdapter
{
    protected string $original = '';

    /** @var array<int, array{start: int, end: int}> */
    protected array $blocks = [];

    public function outputExtension(): string
    {
        return 'txt';
    }

    public function extract(string $inputPath): DocumentContent
    {
        $raw = (string) file_get_contents($inputPath);
        $this->original = $this->decode($raw);
        $this->blocks = [];

        $parts = preg_split('/(\n{2,})/u', $this->original, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE) ?: [];
        $segments = [];

        foreach ($parts as $index => $part) {
            // Even indexes are content blocks, odd indexes are blank-line delimiters.
            if ($index % 2 !== 0) {
                continue;
            }

            [$text, $offset] = $part;

            if (trim($text) === '') {
                continue;
            }

            $this->blocks[] = ['start' => $offset, 'end' => $offset + strlen($text)];
            $segments[] = trim($text);
        }

        return new DocumentContent($segments, $this->original);
    }

    public function write(array $translations, string $outputPath): void
    {
        $out = '';
        $cursor = 0;

        foreach ($this->blocks as $i => $block) {
            $out .= substr($this->original, $cursor, $block['start'] - $cursor);
            $translation = $translations[$i] ?? substr($this->original, $block['start'], $block['end'] - $block['start']);
            $out .= trim($translation);
            $cursor = $block['end'];
        }

        $out .= substr($this->original, $cursor);
        file_put_contents($outputPath, $out);
    }

    protected function decode(string $raw): string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        if (str_starts_with($raw, "\xFF\xFE")) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }

        if (str_starts_with($raw, "\xFE\xFF")) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            return (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        return $raw;
    }
}
