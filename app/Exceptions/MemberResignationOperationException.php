<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class MemberResignationOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'resignation.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message = 'Pengajuan pengunduran diri tidak ditemukan'): self
    {
        return new self($message, 404, 'resignation.not_found');
    }

    public static function badRequest(string $message, string $code): self
    {
        return new self($message, 400, $code);
    }

    public static function unprocessable(string $message, string $code): self
    {
        return new self($message, 422, $code);
    }
}
