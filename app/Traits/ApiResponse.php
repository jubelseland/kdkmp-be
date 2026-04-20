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
     * Bangun payload pagination yang konsisten.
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
     * @param  mixed  $data
     */
    protected function createdResponse($data = null, string $message = 'Resource created successfully'): JsonResponse
    {
        return ApiResponder::success($data, $message, 201);
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors
     */
    protected function errorResponse(string $message = 'Error occurred', int $code = 400, ?array $errors = null): JsonResponse
    {
        return ApiResponder::failure($message, $code, $errors);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    protected function validationErrorResponse(array $errors, string $message = 'Validation failed'): JsonResponse
    {
        return ApiResponder::validationFailed($errors, $message);
    }

    protected function notFoundResponse(string $message = 'Resource not found'): JsonResponse
    {
        return ApiResponder::failure($message, 404);
    }

    protected function unauthorizedResponse(string $message = 'Unauthorized'): JsonResponse
    {
        return ApiResponder::failure($message, 401);
    }

    protected function forbiddenResponse(string $message = 'Forbidden'): JsonResponse
    {
        return ApiResponder::failure($message, 403);
    }

    protected function unprocessableResponse(string $message = 'Unprocessable entity', ?array $errors = null): JsonResponse
    {
        return ApiResponder::failure($message, 422, $errors);
    }

    protected function serverErrorResponse(string $message = 'Internal server error', Throwable|string|null $debug = null): JsonResponse
    {
        return ApiResponder::serverError($message, $debug);
    }

    protected function paginatedResponse(ResourceCollection $collection, string $message = 'Success', $paginator = null): JsonResponse
    {
        if ($paginator) {
            return ApiResponder::success(
                $collection->resolve(),
                $message,
                200,
                [
                    'pagination' => $this->paginationFrom($paginator),
                ]
            );
        }

        return ApiResponder::success(
            $collection->resolve(),
            $message,
            200,
            [
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => count($collection),
                    'total' => count($collection),
                ],
            ]
        );
    }

    protected function resourceResponse(JsonResource $resource, string $message = 'Success', int $code = 200): JsonResponse
    {
        return ApiResponder::success($resource, $message, $code);
    }
}
