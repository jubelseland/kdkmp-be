<?php

namespace App\Exceptions;

use RuntimeException;

class SavingOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function unprocessable(string $message): self
    {
        return new self($message, 422);
    }
}
