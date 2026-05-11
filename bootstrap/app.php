<?php

use App\Http\Middleware\EnsureMemberExists;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiResponder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToRetrieveMetadata;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Add security headers to all responses
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'member.exists' => EnsureMemberExists::class,
        ]);

        // Trust all private-network and loopback addresses so that reverse-proxy
        // and Docker bridge headers (X-Forwarded-Proto, X-Forwarded-Prefix, etc.)
        // are honoured regardless of which internal IP the request arrives from.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Livewire temporary file race condition: file uploaded to one container but
        // form submitted to a different container (load balancer). Instead of a 500,
        // surface a validation error asking the user to re-upload.
        $exceptions->render(function (UnableToRetrieveMetadata $e, $request) {
            if ($request->hasHeader('X-Livewire')) {
                report($e);

                return response()->json([
                    'message' => 'File tidak ditemukan di server. Muat ulang halaman lalu upload kembali.',
                    'errors' => [
                        'file_upload' => ['File tidak ditemukan di server. Muat ulang halaman lalu upload kembali.'],
                    ],
                ], 422);
            }
        });

        // Handle API exceptions
        $exceptions->render(function (ModelNotFoundException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Resource not found', 404);
            }
        });

        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::validationFailed($e->errors());
            }
        });

        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Unauthenticated', 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, $request) {
            if ($request->is('api/*')) {
                $message = $e->getMessage();

                return ApiResponder::failure($message !== '' ? $message : 'Forbidden', 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Endpoint not found', 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Method not allowed', 405);
            }
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Too many requests. Please try again later.', 429);
            }
        });

        $exceptions->render(function (Throwable $e, $request) {
            if ($request->is('api/*') && config('app.debug') === false) {
                return ApiResponder::failure('Internal server error', 500);
            }
        });
    })->create();
