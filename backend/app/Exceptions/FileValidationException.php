<?php

namespace App\Exceptions;

class FileValidationException extends ApiException
{
    public function __construct(string $message, array $details = [])
    {
        parent::__construct('invalid_file', $message, 422, $details);
    }
}
