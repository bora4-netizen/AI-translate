<?php

namespace App\Exceptions;

class UnsupportedLanguageException extends ApiException
{
    public function __construct(string $language, string $field = 'language')
    {
        parent::__construct(
            'unsupported_language',
            "The language \"{$language}\" is not supported or is currently disabled.",
            422,
            ['field' => $field, 'language' => $language],
        );
    }
}
