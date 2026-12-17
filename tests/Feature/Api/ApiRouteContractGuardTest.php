<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/**
 * Endpoint eksternal yang sengaja di luar kontrak ApiResponse / throttle aplikasi.
 *
 * @return list<string>
 */
function apiExternalProtocolActions(): array
{
    return [
        'App\Http\Controllers\Api\PaymentGatewayCallbackController@handleBtnVaPayment',
        'App\Http\Controllers\Api\Simkopdes\SimkopdesPartnerAuthController@store',
        'App\Http\Controllers\Api\Simkopdes\SimkopdesCooperativeMemberController@store',
    ];
}

/**
 * Mutasi GET-shaped atau POST kalkulasi yang cukup dilindungi throttle:api.
 *
 * @return list<string>
 */
function apiMutationThrottleAllowlist(): array
{
    return [
        'App\Http\Controllers\Api\Order\OrderController@calculateShipping',
        'App\Http\Controllers\Api\ProgramTabungan\ProgramPackageController@calculateTenor',
        'App\Http\Controllers\Api\Auth\AuthController@logout',
    ];
}

it('memastikan mutasi API first-party punya throttle khusus atau allowlist terdokumentasi', function () {
    $mutations = collect(Route::getRoutes())
        ->filter(function ($route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/')) {
                return false;
            }

            $methods = array_diff($route->methods(), ['HEAD']);

            return collect($methods)->intersect(['POST', 'PUT', 'PATCH', 'DELETE'])->isNotEmpty();
        })
        ->values();

    expect($mutations)->not->toBeEmpty();

    $external = apiExternalProtocolActions();
    $allowlist = apiMutationThrottleAllowlist();

    foreach ($mutations as $route) {
        $action = $route->getActionName();
        $middleware = collect($route->gatherMiddleware())->map(fn ($m) => (string) $m);

        if (in_array($action, $external, true)) {
            continue;
        }

        $hasThrottle = $middleware->contains(fn (string $m) => str_starts_with($m, 'throttle:'));

        if (in_array($action, $allowlist, true)) {
            expect($hasThrottle || $middleware->contains('api'))->toBeTrue(
                "Allowlisted mutation {$action} must still run under api/throttle stack"
            );

            continue;
        }

        $hasSpecificThrottle = $middleware->contains(fn (string $m) => in_array($m, [
            'throttle:transactions',
            'throttle:checkout',
            'throttle:auth',
            'throttle:registration-otp',
            'throttle:geocoding',
            'throttle:uploads',
            'throttle:simkopdes-inbound',
        ], true));

        expect($hasSpecificThrottle)->toBeTrue(
            "Mutation {$action} ({$route->uri()}) missing specific throttle middleware"
        );
    }
});

it('memastikan nama route API unik', function () {
    $names = collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
        ->reject(fn ($route) => $route->getName() === 'api.v1.')
        ->map(fn ($route) => $route->getName())
        ->filter()
        ->values();

    expect($names->unique()->count())->toBe($names->count());
});
