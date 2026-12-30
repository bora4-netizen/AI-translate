<?php

namespace App\Services\Document;

use App\Exceptions\ApiException;

class DocumentAdapterFactory
{
    public function forExtension(string $extension): DocumentAdapter
    {
        return match (strtolower($extension)) {
            'txt' => app(TxtDocumentAdapter::class),
            'docx' => app(DocxDocumentAdapter::class),
            'xlsx' => app(XlsxDocumentAdapter::class),
            'pptx' => app(PptxDocumentAdapter::class),
            'pdf' => app(PdfDocumentAdapter::class),
            default => throw new ApiException('unsupported_document', 'This document type is not supported.', 422),
        };
    }
}
