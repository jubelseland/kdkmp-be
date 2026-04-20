<?php

declare(strict_types=1);

use App\Support\ApiResponder;
use Tests\TestCase;

use function Pest\Laravel\getJson;

uses(TestCase::class);

test('endpoint api yang tidak ada mengembalikan envelope error standar', function () {
    getJson('/api/__nonexistent_route_kdmp__')
        ->assertStatus(404)
        ->assertJson([
            'success' => false,
        ])
        ->assertJsonStructure(['success', 'message']);
});

test('ApiResponder failure membangun payload konsisten', function () {
    $response = ApiResponder::failure('Pesan uji', 400);
    expect($response->getStatusCode())->toBe(400)
        ->and($response->getData(true))->toMatchArray([
            'success' => false,
            'message' => 'Pesan uji',
        ]);
});

test('ApiResponder validationFailed menyertakan errors', function () {
    $response = ApiResponder::validationFailed(['email' => ['The email field is required.']]);
    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData(true))->toMatchArray([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => ['email' => ['The email field is required.']],
        ]);
});
