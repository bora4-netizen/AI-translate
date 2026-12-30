<?php

namespace App\Exceptions;

use Throwable;

class ProviderRequestException extends ApiException
{
    public function __construct(
        public readonly string $provider,
        string $message = 'The AI provider could not complete the request. Please try again in a moment.',
        int $status = 502,
        public readonly ?string $reason = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct('provider_error', $message, $status, array_filter([
            'provider' => $provider,
            'reason' => $reason,
        ]), $previous);
    }

    public static function unavailable(string $provider, ?string $reason = null, ?Throwable $previous = null): self
    {
        return new self($provider, 'The AI provider is temporarily unavailable. Please try again shortly.', 503, $reason, $previous);
    }

    public static function rateLimited(string $provider): self
    {
        return new self($provider, 'The AI provider is temporarily rate-limited. Please wait a moment and try again.', 503, 'provider_rate_limited');
    }

    public static function invalidOutput(string $provider): self
    {
        return new self($provider, 'The AI provider returned an unexpected response. Please try again.', 502, 'invalid_provider_output');
    }
}
