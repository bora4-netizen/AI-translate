<?php

namespace App\Services\Dto;

use App\Models\Translation;

class TranslatedText
{
    public function __construct(
        public readonly Translation $translation,
        public readonly array $warnings = [],
    ) {}
}
