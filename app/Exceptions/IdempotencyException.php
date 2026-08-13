<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class IdempotencyException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 409,
        public readonly string $errorCode = 'idempotency_error',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function keyConflict(): self
    {
        return new self(
            'Idempotency-Key sudah pernah digunakan dengan payload yang berbeda.',
            409,
            'idempotency_key_conflict',
        );
    }

    public static function inProgress(): self
    {
        return new self(
            'Permintaan dengan Idempotency-Key yang sama sedang diproses. Silakan coba lagi beberapa saat.',
            409,
            'idempotency_in_progress',
        );
    }
}
