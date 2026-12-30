<?php

namespace App\Exceptions;

class ProviderNotConfiguredException extends ApiException
{
    public function __construct(public readonly ?string $provider = null, public readonly ?string $capability = null)
    {
        $label = $provider ? ucfirst($provider) : 'AI';
        $message = "The {$label} service for ".($capability ? str_replace('_', ' ', $capability) : 'this feature').' is not configured yet. An administrator needs to add provider credentials before this feature can be used.';

        parent::__construct('provider_not_configured', $message, 503, array_filter([
            'provider' => $provider,
            'capability' => $capability,
        ]));
    }
}
