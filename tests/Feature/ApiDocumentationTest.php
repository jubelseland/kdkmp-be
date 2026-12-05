<?php

declare(strict_types=1);

use App\Support\ApiDocs\ErrorCodeAnalyzer;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;

/**
 * Spec dibuat sekali per proses karena analisis kode memakan beberapa detik.
 *
 * @return array<string, mixed>
 */
function apiSpecification(): array
{
    static $specification = null;

    return $specification ??= json_decode((string) json_encode(
        app(Generator::class)(Scramble::getGeneratorConfig('default')),
    ), true);
}

/**
 * @return array<string, array<string, mixed>> berkunci "METHOD /path/{}"
 */
function apiSpecificationOperations(): array
{
    $operations = [];

    foreach (apiSpecification()['paths'] as $path => $pathItem) {
        foreach (array_intersect_key($pathItem, array_flip(['get', 'post', 'put', 'patch', 'delete'])) as $method => $operation) {
            $operations[strtoupper($method).' '.preg_replace('/\{[^}]+\}/', '{}', $path)] = $operation;
        }
    }

    return $operations;
}

/**
 * @return array<string, IlluminateRoute> berkunci "METHOD /path/{}"
 */
function apiVersionOneRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }

        $path = preg_replace('/\{[^}]+\}/', '{}', substr($route->uri(), strlen('api/v1')));

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $routes["{$method} {$path}"] = $route;
        }
    }

    return $routes;
}

it('menghasilkan dokumen OpenAPI dengan struktur yang valid', function () {
    $specification = apiSpecification();

    expect($specification['openapi'])->toStartWith('3.1')
        ->and($specification['info']['title'])->not->toBeEmpty()
        ->and($specification['info']['description'])->toContain('Authorization: Bearer')
        ->and($specification['servers'][0]['url'])->toEndWith('/api/v1')
        ->and($specification['components']['securitySchemes']['http'])->toMatchArray(['type' => 'http', 'scheme' => 'bearer']);

    $references = [];
    array_walk_recursive($specification, function (mixed $value, int|string $key) use (&$references): void {
        if ($key === '$ref') {
            $references[] = $value;
        }
    });

    foreach (array_unique($references) as $reference) {
        $target = data_get($specification, str_replace('/', '.', substr($reference, 2)));

        expect($target)->not->toBeNull("Referensi {$reference} tidak ditemukan");
    }

    $operationIds = [];

    foreach ($specification['paths'] as $path => $pathItem) {
        preg_match_all('/\{([^}]+)\}/', $path, $matches);

        foreach (array_intersect_key($pathItem, array_flip(['get', 'post', 'put', 'patch', 'delete'])) as $method => $operation) {
            $pathParameters = collect($operation['parameters'] ?? [])->where('in', 'path')->pluck('name')->all();

            expect($operation['responses'])->not->toBeEmpty("{$method} {$path} tanpa respons")
                ->and($pathParameters)->toEqualCanonicalizing($matches[1]);

            $operationIds[] = $operation['operationId'];
        }
    }

    expect(array_unique($operationIds))->toHaveCount(count($operationIds));
});

it('mendokumentasikan tepat seluruh route /api/v1', function () {
    $documented = array_keys(apiSpecificationOperations());
    $registered = array_keys(apiVersionOneRoutes());

    // PUT dan PATCH ke aksi yang sama boleh didokumentasikan sekali atau dua kali.
    expect(array_values(array_diff($registered, $documented)))->toBe([])
        ->and(array_values(array_diff($documented, $registered)))->toBe([]);
});

it('menandai autentikasi sesuai middleware route', function () {
    $operations = apiSpecificationOperations();

    foreach (apiVersionOneRoutes() as $key => $route) {
        $isProtected = in_array('auth:sanctum', $route->gatherMiddleware(), true);
        $isPublicInSpecification = ($operations[$key]['security'] ?? null) === [];

        expect($isPublicInSpecification)->toBe(! $isProtected, "Autentikasi {$key} tidak sesuai")
            ->and(isset($operations[$key]['responses'][401]) || ! $isProtected)->toBeTrue("{$key} tanpa respons 401");
    }
});

it('mewajibkan header Idempotency-Key pada operasi finansial', function () {
    $operations = apiSpecificationOperations();
    $idempotent = array_filter(apiVersionOneRoutes(), fn (IlluminateRoute $route): bool => collect($route->gatherMiddleware())
        ->contains(fn (string $middleware): bool => str_starts_with($middleware, 'idempotency:')));

    expect($idempotent)->not->toBeEmpty();

    foreach (array_keys($idempotent) as $key) {
        $header = collect($operations[$key]['parameters'])->firstWhere('name', 'Idempotency-Key');

        expect($header)->toMatchArray(['in' => 'header', 'required' => true])
            ->and($operations[$key]['responses'])->toHaveKey(409);
    }
});

it('mendokumentasikan envelope sukses dan error untuk setiap operasi', function () {
    foreach (apiSpecificationOperations() as $key => $operation) {
        $successes = array_filter($operation['responses'], fn (int $status): bool => $status < 300, ARRAY_FILTER_USE_KEY);

        expect($successes)->not->toBeEmpty("{$key} tanpa respons sukses");

        foreach ($successes as $response) {
            if (isset($response['content']['application/pdf'])) {
                continue;
            }

            $schema = $response['content']['application/json']['schema'];

            foreach ($schema['anyOf'] ?? [$schema] as $variant) {
                expect($variant['properties'] ?? [])->toHaveKeys(['success', 'message']);
            }
        }

        $serverError = $operation['responses'][500]['content']['application/json']['schema'];

        expect($serverError['required'])->toBe(['success', 'message', 'code']);
    }
});

it('mengambil parameter, body, dan kode error dari kode sumber', function () {
    $operations = apiSpecificationOperations();
    $deposit = $operations['POST /savings/deposit'];
    $schema = $deposit['requestBody']['content']['multipart/form-data']['schema'];
    $schema = isset($schema['$ref'])
        ? apiSpecification()['components']['schemas'][basename($schema['$ref'])]
        : $schema;

    expect($schema['required'])->toContain('saving_account_id', 'amount', 'payment_method_id')
        ->and($deposit['responses'][404]['content']['application/json']['schema']['properties']['code']['enum'])
        ->toContain('member_not_found', 'saving.account_not_found')
        ->and($operations['POST /auth/login']['responses'][401]['content']['application/json']['schema']['properties']['code']['enum'])
        ->toBe(['auth.invalid_credentials'])
        ->and(collect($operations['GET /articles']['parameters'])->pluck('name'))->toContain('page', 'per_page', 'search')
        ->and($operations['GET /reports/download-ad']['responses'][200]['content'])->toHaveKey('application/pdf');
});

it('mendokumentasikan tipe nominal dan isi daftar tanpa skema kosong', function () {
    $operations = apiSpecificationOperations();
    $schemas = apiSpecification()['components']['schemas'];

    $totalBalance = $operations['GET /savings/total-balance']['responses'][200]['content']['application/json']['schema']['properties']['data']['properties'];
    $payment = $operations['POST /savings/deposit']['responses'][201]['content']['application/json']['schema']['properties']['data']['properties']['payment'];

    expect($totalBalance['total_deposits']['type'])->toBe('number')
        ->and($totalBalance['total_withdrawals']['type'])->toBe('number')
        ->and($totalBalance['balance_by_type']['items']['properties']['total_balance']['type'])->toBe('number')
        ->and($payment['properties']['virtual_account_no']['type'])->toBe(['string', 'null'])
        ->and($payment['properties']['amount']['type'])->toBe('number')
        ->and($schemas['NotificationResource']['properties']['title']['type'])->toBe('string')
        ->and($schemas['LoanListResource']['properties']['collateral_file']['items']['type'])->toBe('string')
        ->and($schemas['OrderMutationResource']['properties']['id']['type'])->toBe('integer')
        ->and($schemas['ShippingQuoteResource']['properties']['total_fee']['type'])->toBe('number')
        ->and($schemas['CartStoreGroupResource']['properties']['items']['items']['$ref'])->toEndWith('/CartItemResource');

    foreach ($schemas as $name => $schema) {
        foreach ($schema['properties'] ?? [] as $property => $definition) {
            expect($definition)->not->toBe([], "{$name}.{$property} tanpa tipe");
        }
    }
});

it('menelusuri kode error lewat service dan factory exception', function () {
    [$controller, $method] = explode('@', apiVersionOneRoutes()['POST /courier/wallet/withdraw']->getActionName());

    $errors = app(ErrorCodeAnalyzer::class)->analyze($controller, $method);

    expect($errors[400])->toContain('courier.insufficient_balance')
        ->and($errors[404])->toContain('courier.bank_account_not_found');
});
