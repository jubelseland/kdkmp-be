<?php

use App\Http\Middleware\AuthenticateSimkopdesInbound;
use App\Http\Middleware\CompressUploadedImages;
use App\Http\Middleware\EnsureMemberExists;
use App\Http\Middleware\EnsureMembershipAccess;
use App\Http\Middleware\EnsurePhoneIsVerified;
use App\Http\Middleware\EnsureShopper;
use App\Http\Middleware\LegacyApiDeprecationHeaders;
use App\Http\Middleware\ProcessIdempotencyKey;
use App\Http\Middleware\RejectClosedCooperative;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiResponder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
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
        then: function (): void {
            Route::middleware('api')
                ->prefix('api/v1')
                ->as('api.v1.')
                ->group(function (): void {
                    require_once base_path('routes/api_v1.php');
                    registerApplicationApiRoutes('required');
                });
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Add security headers to all responses
        $middleware->append(SecurityHeaders::class);

        // Perkecil foto JPEG yang diunggah (API maupun Livewire/Filament) sebelum disimpan.
        $middleware->append(CompressUploadedImages::class);

        // Koperasi yang sedang direset tidak menerima permintaan.
        $middleware->appendToGroup('web', RejectClosedCooperative::class);
        $middleware->appendToGroup('api', RejectClosedCooperative::class);

        $middleware->alias([
            'member.exists' => EnsureMemberExists::class,
            'shopper' => EnsureShopper::class,
            'phone.verified' => EnsurePhoneIsVerified::class,
            'member.access' => EnsureMembershipAccess::class,
            'simkopdes.inbound' => AuthenticateSimkopdesInbound::class,
            'idempotency' => ProcessIdempotencyKey::class,
            'legacy.api' => LegacyApiDeprecationHeaders::class,
        ]);

        // Daftar proxy tepercaya dibaca dari config('trustedproxy.proxies') (env TRUSTED_PROXIES)
        // saat request, sehingga aman untuk config:cache. Default '*' (server GitLab di belakang
        // Traefik/Swarm); staging VPS memakai 172.16.0.0/12 agar X-Forwarded-* palsu diabaikan.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Handle API exceptions
        $exceptions->render(function (ModelNotFoundException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Resource not found', 404, null, 'not_found');
            }
        });

        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::validationFailed($e->errors());
            }
        });

        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Unauthenticated', 401, null, 'unauthenticated');
            }
        });

        $exceptions->render(function (AuthorizationException $e, $request) {
            if ($request->is('api/*')) {
                $message = $e->getMessage();

                return ApiResponder::failure($message !== '' ? $message : 'Forbidden', 403, null, 'forbidden');
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Endpoint not found', 404, null, 'endpoint_not_found');
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Method not allowed', 405, null, 'method_not_allowed');
            }
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponder::failure('Too many requests. Please try again later.', 429, null, 'too_many_requests');
            }
        });

        $exceptions->render(function (Throwable $e, $request) {
            if ($request->is('api/*') && config('app.debug') === false) {
                return ApiResponder::failure('Internal server error', 500, null, 'server_error');
            }
        });
    })->create();
