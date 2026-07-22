<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

/**
 * Satu titik konsolidasi bentuk respons JSON API (sukses & gagal).
 */
final class ApiResponder
{
    /**
     * @param  array<string, mixed>|null  $extra  Kunci tambahan di root JSON (mis. meta/links atau pagination lama).
     */
    public static function success(mixed $data = null, string $message = 'Success', int $status = 200, ?array $extra = null): JsonResponse
    {
        $payload = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        if ($extra !== null) {
            foreach ($extra as $key => $value) {
                $payload[$key] = $value;
            }
        }

        return response()->json($payload, $status);
    }

    /**
     * Response sukses untuk koleksi terpaginasi dengan kontrak meta.pagination + links.
     */
    public static function paginated(
        mixed $data,
        LengthAwarePaginator $paginator,
        string $message = 'Success',
        int $status = 200,
    ): JsonResponse {
        return self::success($data, $message, $status, self::paginationEnvelope($paginator));
    }

    /**
     * @return array{
     *     meta: array{pagination: array{current_page:int,last_page:int,per_page:int,total:int,from:int|null,to:int|null}},
     *     links: array{first:string|null,last:string|null,prev:string|null,next:string|null}
     * }
     */
    public static function paginationEnvelope(LengthAwarePaginator $paginator): array
    {
        return [
            'meta' => [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url(max($paginator->lastPage(), 1)),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ];
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors  Kesalahan validasi per field.
     */
    public static function failure(
        string $message,
        int $status = 400,
        ?array $errors = null,
        ?string $code = null,
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'code' => $code ?? self::defaultCodeForStatus($status),
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public static function validationFailed(
        array $errors,
        string $message = 'Validation failed',
        string $code = 'validation_failed',
    ): JsonResponse {
        return self::failure($message, 422, $errors, $code);
    }

    /**
     * Respons 500: tidak mengekspos detail ke klien kecuali app.debug = true.
     */
    public static function serverError(
        string $message = 'Internal server error',
        Throwable|string|null $debug = null,
        string $code = 'server_error',
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'code' => $code,
        ];

        if (config('app.debug') && $debug !== null) {
            if ($debug instanceof Throwable) {
                $payload['debug'] = [
                    'message' => $debug->getMessage(),
                    'file' => $debug->getFile(),
                    'line' => $debug->getLine(),
                ];
            } else {
                $payload['debug'] = [
                    'message' => $debug,
                ];
            }
        }

        return response()->json($payload, 500);
    }

    public static function defaultCodeForStatus(int $status): string
    {
        return match ($status) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            422 => 'unprocessable',
            429 => 'too_many_requests',
            500 => 'server_error',
            default => 'error',
        };
    }
}
