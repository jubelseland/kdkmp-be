<?php

declare(strict_types=1);

use App\Support\ApiResponder;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

use function Pest\Laravel\getJson;

uses(TestCase::class);

test('endpoint api yang tidak ada mengembalikan envelope error standar dengan code', function () {
    getJson('/api/__nonexistent_route_kdmp__')
        ->assertStatus(404)
        ->assertJson([
            'success' => false,
            'code' => 'endpoint_not_found',
        ])
        ->assertJsonStructure(['success', 'message', 'code']);
});

test('ApiResponder failure membangun payload konsisten dengan code', function () {
    $response = ApiResponder::failure('Pesan uji', 400);
    expect($response->getStatusCode())->toBe(400)
        ->and($response->getData(true))->toMatchArray([
            'success' => false,
            'message' => 'Pesan uji',
            'code' => 'error',
        ]);
});

test('ApiResponder failure menerima code eksplisit', function () {
    $response = ApiResponder::failure('Tidak ditemukan', 404, null, 'saving.account_not_found');
    expect($response->getData(true))->toMatchArray([
        'success' => false,
        'message' => 'Tidak ditemukan',
        'code' => 'saving.account_not_found',
    ]);
});

test('ApiResponder validationFailed menyertakan errors dan code', function () {
    $response = ApiResponder::validationFailed(['email' => ['The email field is required.']]);
    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData(true))->toMatchArray([
            'success' => false,
            'message' => 'Validation failed',
            'code' => 'validation_failed',
            'errors' => ['email' => ['The email field is required.']],
        ]);
});

test('ApiResponder paginated membangun meta.pagination dan links', function () {
    $items = collect([
        ['id' => 1],
        ['id' => 2],
    ]);

    $paginator = new LengthAwarePaginator(
        $items,
        20,
        2,
        1,
        ['path' => 'http://localhost/api/savings/transactions']
    );

    $response = ApiResponder::paginated(
        ['transactions' => $items->all()],
        $paginator,
        'Riwayat transaksi berhasil diambil',
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toMatchArray([
            'success' => true,
            'message' => 'Riwayat transaksi berhasil diambil',
            'data' => [
                'transactions' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 10,
                    'per_page' => 2,
                    'total' => 20,
                    'from' => 1,
                    'to' => 2,
                ],
            ],
        ])
        ->and($response->getData(true)['links'])->toHaveKeys(['first', 'last', 'prev', 'next'])
        ->and($response->getData(true)['links']['prev'])->toBeNull()
        ->and($response->getData(true)['links']['next'])->not->toBeNull()
        ->and($response->getData(true))->not->toHaveKey('pagination');
});

test('ApiResponder serverError menyertakan code server_error', function () {
    $response = ApiResponder::serverError('Internal server error');
    expect($response->getStatusCode())->toBe(500)
        ->and($response->getData(true))->toMatchArray([
            'success' => false,
            'message' => 'Internal server error',
            'code' => 'server_error',
        ]);
});
