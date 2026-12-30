<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;

class QuotaExceededException extends ApiException
{
    public function __construct(
        public readonly string $feature,
        public readonly int $limit,
        public readonly string $plan,
        public readonly ?CarbonInterface $resetAt = null,
    ) {
        $label = str_replace('_', ' ', $feature);
        $message = "You have reached today's limit of {$limit} {$label} request(s) for the {$plan} plan.";

        if ($plan === 'guest') {
            $message .= ' Create a free account for higher limits, or try again tomorrow.';
        } else {
            $message .= ' Try again tomorrow or contact an administrator.';
        }

        parent::__construct('quota_exceeded', $message, 429, array_filter([
            'feature' => $feature,
            'limit' => $limit,
            'plan' => $plan,
            'reset_at' => $resetAt?->toIso8601String() ?? now()->addDay()->startOfDay()->toIso8601String(),
        ]));
    }
}
