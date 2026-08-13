<?php

namespace App\Exceptions;

use RuntimeException;

class OrderOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'order.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message, string $code = 'order.not_found'): self
    {
        return new self($message, 404, $code);
    }

    public static function unprocessable(string $message, string $code = 'order.operation_failed', ?array $errors = null): self
    {
        return new self($message, 422, $code, $errors);
    }
}
