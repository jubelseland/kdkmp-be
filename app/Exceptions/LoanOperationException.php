<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class LoanOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'loan.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message, string $code = 'loan.not_found'): self
    {
        return new self($message, 404, $code);
    }

    public static function unprocessable(string $message, string $code = 'loan.operation_failed', ?array $errors = null): self
    {
        return new self($message, 422, $code, $errors);
    }

    public static function badRequest(string $message, string $code = 'loan.operation_failed'): self
    {
        return new self($message, 400, $code);
    }
}
