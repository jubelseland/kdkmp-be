<?php

use App\Models\PosShift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiContractAssertions;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function assertApiSuccess($response, ?array $dataSubset = null, int $status = 200)
{
    return ApiContractAssertions::assertApiSuccess($response, $dataSubset, $status);
}

function assertApiFailure($response, int $status, ?string $code = null)
{
    return ApiContractAssertions::assertApiFailure($response, $status, $code);
}

function assertApiValidationFailure($response, array $fields = [])
{
    return ApiContractAssertions::assertApiValidationFailure($response, $fields);
}

function assertApiPagination($response)
{
    return ApiContractAssertions::assertApiPagination($response);
}

/**
 * Buka shift kasir untuk pengguna di toko official koperasinya; layar kasir dan checkout butuh shift terbuka.
 */
function openPosShift(User $user, float $openingCash = 0): PosShift
{
    return PosShift::factory()->create([
        'cooperative_id' => $user->cooperative_id,
        'store_id' => Store::official()->where('cooperative_id', $user->cooperative_id)->value('id'),
        'cashier_id' => $user->id,
        'opening_cash' => $openingCash,
    ]);
}
