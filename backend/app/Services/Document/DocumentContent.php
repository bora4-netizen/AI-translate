<?php

namespace App\Services\Document;

class DocumentContent
{
    /**
     * @param  array<int, string>  $segments  Translatable text segments in document order
     */
    public function __construct(
        public readonly array $segments,
        public readonly string $fullText,
        public readonly bool $usedOcr = false,
        public readonly ?int $pageCount = null,
    ) {}
}
