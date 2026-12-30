<?php

namespace App\Exceptions;

class FeatureDisabledException extends ApiException
{
    public function __construct(public readonly string $feature)
    {
        parent::__construct(
            'feature_disabled',
            'This feature ('.str_replace('_', ' ', $feature).') is currently disabled by the administrator.',
            403,
            ['feature' => $feature],
        );
    }
}
