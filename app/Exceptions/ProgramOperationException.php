<?php

namespace App\Exceptions;

use RuntimeException;

class ProgramOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'program.operation_failed',
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message, string $code = 'program.not_found'): self
    {
        return new self($message, 404, $code);
    }

    public static function unprocessable(string $message, string $code = 'program.operation_failed'): self
    {
        return new self($message, 422, $code);
    }
}
