<?php

namespace App\Exceptions;

class ContentPolicyException extends ApiException
{
    public function __construct(string $message = 'The request was rejected by the AI provider content policy.', array $details = [])
    {
        parent::__construct('content_policy', $message, 422, $details);
    }
}
