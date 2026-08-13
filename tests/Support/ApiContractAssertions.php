<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;

final class ApiContractAssertions
{
    /**
     * @param  array<string, mixed>|null  $dataSubset
     */
    public static function assertApiSuccess(TestResponse $response, ?array $dataSubset = null, int $status = 200): TestResponse
    {
        $response->assertStatus($status)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'message']);

        if ($dataSubset !== null) {
            foreach ($dataSubset as $path => $value) {
                $response->assertJsonPath('data.'.$path, $value);
            }
        }

        return $response;
    }

    public static function assertApiFailure(
        TestResponse $response,
        int $status,
        ?string $code = null,
    ): TestResponse {
        $response->assertStatus($status)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'code']);

        $payload = $response->json();
        expect($payload['code'])->toBeString()->not->toBe('');

        if ($code !== null) {
            $response->assertJsonPath('code', $code);
        }

        if ($status !== 422) {
            $response->assertJsonMissingPath('errors');
        }

        return $response;
    }

    /**
     * @param  list<string>  $fields
     */
    public static function assertApiValidationFailure(TestResponse $response, array $fields = []): TestResponse
    {
        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['success', 'message', 'code', 'errors']);

        if ($fields !== []) {
            $response->assertJsonValidationErrors($fields);
        }

        return $response;
    }

    public static function assertApiPagination(TestResponse $response): TestResponse
    {
        $response->assertJsonStructure([
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
            ->assertJsonMissingPath('pagination')
            ->assertJsonMissingPath('data.pagination');

        $pagination = $response->json('meta.pagination');
        expect($pagination['current_page'])->toBeInt()
            ->and($pagination['last_page'])->toBeInt()
            ->and($pagination['per_page'])->toBeInt()
            ->and($pagination['total'])->toBeInt();

        return $response;
    }
}
