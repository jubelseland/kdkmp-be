<?php

declare(strict_types=1);

use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ApiContractAssertions;

it('mengunci envelope 401 unauthenticated', function () {
    $response = $this->getJson('/api/auth/profile');

    ApiContractAssertions::assertApiFailure($response, 401, 'unauthenticated');
});

it('mengunci envelope 404 endpoint_not_found', function () {
    $response = $this->getJson('/api/__nonexistent_route_kdmp__');

    ApiContractAssertions::assertApiFailure($response, 404, 'endpoint_not_found');
});

it('mengunci envelope 405 method_not_allowed', function () {
    $response = $this->postJson('/api/articles');

    ApiContractAssertions::assertApiFailure($response, 405, 'method_not_allowed');
});

it('mengunci envelope 422 validation_failed', function () {
    $response = $this->postJson('/api/auth/login', []);

    ApiContractAssertions::assertApiValidationFailure($response, ['email', 'password']);
});

it('mengunci envelope 429 too_many_requests', function () {
    RateLimiter::clear(sha1('auth|127.0.0.1'));

    // throttle:auth = 5/menit per IP
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', [
            'email' => 'throttle-'.$i.'@example.com',
            'password' => 'wrong-password',
        ]);
    }

    $response = $this->postJson('/api/auth/login', [
        'email' => 'throttle-final@example.com',
        'password' => 'wrong-password',
    ]);

    ApiContractAssertions::assertApiFailure($response, 429, 'too_many_requests');
});
