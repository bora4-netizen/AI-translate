<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Exceptions\FeatureDisabledException;
use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeatureEnabled
{
    public function __construct(protected SettingsService $settings) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user('sanctum');

        if (! $user && ! $this->settings->featureEnabled('guest_access')) {
            throw new ApiException('guest_access_disabled', 'Guest access is disabled. Please sign in or create a free account to continue.', 401);
        }

        if (! $this->settings->featureEnabled($feature)) {
            throw new FeatureDisabledException($feature);
        }

        return $next($request);
    }
}
