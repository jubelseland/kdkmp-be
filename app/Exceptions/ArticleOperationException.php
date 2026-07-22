<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ArticleOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'article.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('Artikel tidak ditemukan', 404, 'article.not_found');
    }
}
