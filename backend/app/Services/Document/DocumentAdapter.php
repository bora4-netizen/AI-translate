<?php

namespace App\Services\Document;

interface DocumentAdapter
{
    /**
     * Parse the source document and return translatable segments in a
     * deterministic order. The adapter retains parsed state so write() can
     * apply translations in place and preserve formatting where possible.
     */
    public function extract(string $inputPath): DocumentContent;

    /**
     * Write a translated copy of the document to $outputPath.
     *
     * @param  array<int, string>  $translations  Same keys/order as extract() segments
     */
    public function write(array $translations, string $outputPath): void;

    public function outputExtension(): string;
}
