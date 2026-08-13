<?php

namespace App\Exceptions;

use RuntimeException;

class SavingOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'saving.operation_failed',
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message, string $code = 'saving.not_found'): self
    {
        return new self($message, 404, $code);
    }

    public static function forbidden(string $message, string $code = 'saving.forbidden'): self
    {
        return new self($message, 403, $code);
    }

    public static function unprocessable(string $message, string $code = 'saving.operation_failed'): self
    {
        return new self($message, 422, $code);
    }
}
