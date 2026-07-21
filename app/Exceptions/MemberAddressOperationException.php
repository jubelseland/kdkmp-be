<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class MemberAddressOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'member_address.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('Alamat tidak ditemukan', 404, 'member_address.not_found');
    }

    public static function unprocessable(string $message, string $code): self
    {
        return new self($message, 422, $code);
    }
}
