<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\EnforceQuota;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'account.active' => EnsureAccountActive::class,
            'feature' => EnsureFeatureEnabled::class,
            'quota' => EnforceQuota::class,
        ]);

        $middleware->api(append: [
            SecurityHeaders::class,
        ]);

        $middleware->trustProxies(at: '*');

        // API requests must never be redirected to a web login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport([
            ApiException::class,
            ValidationException::class,
            AuthenticationException::class,
            ThrottleRequestsException::class,
        ]);

        $error = function (string $code, string $message, int $status, array $details = []): \Illuminate\Http\JsonResponse {
            $payload = ['code' => $code, 'message' => $message];

            if ($details !== []) {
                $payload['details'] = $details;
            }

            return response()->json(['success' => false, 'error' => $payload], $status);
        };

        $exceptions->render(function (ValidationException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $error('validation_error', $e->getMessage(), 422, $e->errors());
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $error('unauthenticated', 'Please sign in to continue.', 401);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            $retryAfter = $e->getHeaders()['Retry-After'] ?? null;

            return $error('rate_limited', 'Too many requests. Please slow down and try again shortly.', 429, array_filter(['retry_after' => $retryAfter]));
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $error('not_found', 'The requested resource was not found.', 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $error('method_not_allowed', 'This HTTP method is not allowed for this endpoint.', 405);
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $error('forbidden', $e->getMessage() ?: 'You do not have permission to perform this action.', 403);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode() ?: 500;

            return $error($status === 404 ? 'not_found' : 'http_error', $e->getMessage() ?: 'The request could not be processed.', $status);
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($error) {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = config('app.debug') ? $e->getMessage() : 'An unexpected error occurred. Please try again later.';

            return $error('server_error', $message ?: 'An unexpected error occurred.', 500);
        });
    })->create();
