<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if ($user && ! $user->is_active) {
            throw new ApiException('account_disabled', 'Your account has been disabled. Please contact an administrator.', 403);
        }

        return $next($request);
    }
}
