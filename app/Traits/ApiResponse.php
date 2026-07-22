<?php

declare(strict_types=1);

namespace App\Traits;

use App\Support\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Throwable;

trait ApiResponse
{
    /**
     * Bangun payload pagination lama (root `pagination`) untuk modul yang belum dimigrasi.
     *
     * @return array{current_page:int,last_page:int,per_page:int,total:int,from:int|null,to:int|null}
     */
    protected function paginationFrom(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    /**
     * @return array{current_page:int,last_page:int,per_page:int,total:int,from:int|null,to:int|null}
     */
    protected function simplePaginationFrom(Paginator $paginator): array
    {
        $count = $paginator->count();
        $current = $paginator->currentPage();

        return [
            'current_page' => $current,
            'last_page' => $current,
            'per_page' => $paginator->perPage(),
            'total' => $count,
            'from' => $count > 0 ? (($current - 1) * $paginator->perPage()) + 1 : null,
            'to' => $count > 0 ? (($current - 1) * $paginator->perPage()) + $count : null,
        ];
    }

    /**
     * @param  mixed  $data
     * @param  array<string, mixed>|null  $extra  Kunci tambahan di root JSON (mis. pagination).
     */
    protected function successResponse($data = null, string $message = 'Success', int $code = 200, ?array $extra = null): JsonResponse
    {
        return ApiResponder::success($data, $message, $code, $extra);
    }

    /**
     * Response sukses terpaginasi dengan kontrak `meta.pagination` + `links`.
     */
    protected function paginatedSuccessResponse(
        mixed $data,
        LengthAwarePaginator $paginator,
        string $message = 'Success',
        int $status = 200,
    ): JsonResponse {
        return ApiResponder::paginated($data, $paginator, $message, $status);
    }

    /**
     * @param  mixed  $data
     */
    protected function createdResponse($data = null, string $message = 'Resource created successfully'): JsonResponse
    {
        return ApiResponder::success($data, $message, 201);
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors
     */
    protected function errorResponse(
        string $message = 'Error occurred',
        int $status = 400,
        ?array $errors = null,
        ?string $code = null,
    ): JsonResponse {
        return ApiResponder::failure($message, $status, $errors, $code);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    protected function validationErrorResponse(
        array $errors,
        string $message = 'Validation failed',
        string $code = 'validation_failed',
    ): JsonResponse {
        return ApiResponder::validationFailed($errors, $message, $code);
    }

    protected function notFoundResponse(string $message = 'Resource not found', ?string $code = null): JsonResponse
    {
        return ApiResponder::failure($message, 404, null, $code);
    }

    protected function unauthorizedResponse(string $message = 'Unauthorized', ?string $code = null): JsonResponse
    {
        return ApiResponder::failure($message, 401, null, $code);
    }

    protected function forbiddenResponse(string $message = 'Forbidden', ?string $code = null): JsonResponse
    {
        return ApiResponder::failure($message, 403, null, $code);
    }

    protected function unprocessableResponse(
        string $message = 'Unprocessable entity',
        ?array $errors = null,
        ?string $code = null,
    ): JsonResponse {
        return ApiResponder::failure($message, 422, $errors, $code);
    }

    protected function serverErrorResponse(string $message = 'Internal server error', Throwable|string|null $debug = null): JsonResponse
    {
        return ApiResponder::serverError($message, $debug);
    }

    protected function paginatedResponse(ResourceCollection $collection, string $message = 'Success', $paginator = null): JsonResponse
    {
        if ($paginator instanceof LengthAwarePaginator) {
            return ApiResponder::paginated($collection->resolve(), $paginator, $message);
        }

        return ApiResponder::success(
            $collection->resolve(),
            $message,
            200,
            [
                'meta' => [
                    'pagination' => [
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => count($collection),
                        'total' => count($collection),
                        'from' => count($collection) > 0 ? 1 : null,
                        'to' => count($collection) > 0 ? count($collection) : null,
                    ],
                ],
                'links' => [
                    'first' => null,
                    'last' => null,
                    'prev' => null,
                    'next' => null,
                ],
            ]
        );
    }

    protected function resourceResponse(JsonResource $resource, string $message = 'Success', int $code = 200): JsonResponse
    {
        return ApiResponder::success($resource, $message, $code);
    }
}
