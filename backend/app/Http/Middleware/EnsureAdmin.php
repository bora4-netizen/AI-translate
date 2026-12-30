<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if (! $user) {
            throw new ApiException('unauthenticated', 'Please sign in to continue.', 401);
        }

        if (! $user->is_active) {
            throw new ApiException('account_disabled', 'Your account has been disabled. Please contact an administrator.', 403);
        }

        if (! $user->isAdmin()) {
            throw new ApiException('forbidden', 'You do not have permission to access this resource.', 403);
        }

        return $next($request);
    }
}
