<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Satu titik konsolidasi bentuk respons JSON API (sukses & gagal).
 */
final class ApiResponder
{
    /**
     * @param  array<string, mixed>|null  $extra  Kunci tambahan di root JSON (mis. pagination).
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
     * @param  array<string, array<int, string>>|null  $errors  Kesalahan validasi per field.
     */
    public static function failure(string $message, int $status = 400, ?array $errors = null): JsonResponse
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public static function validationFailed(array $errors, string $message = 'Validation failed'): JsonResponse
    {
        return self::failure($message, 422, $errors);
    }

    /**
     * Respons 500: tidak mengekspos detail ke klien kecuali app.debug = true.
     */
    public static function serverError(string $message = 'Internal server error', Throwable|string|null $debug = null): JsonResponse
    {
        $payload = [
            'success' => false,
            'message' => $message,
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
}
