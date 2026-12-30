<?php

namespace App\Http\Middleware;

use App\Services\UsageTrackingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceQuota
{
    public function __construct(protected UsageTrackingService $usage) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $this->usage->ensureQuota($feature, $request->user('sanctum'), $request->ip());

        return $next($request);
    }
}
