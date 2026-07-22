<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class GeocodingOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 404,
        public readonly string $errorCode = 'geocoding.not_found',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function addressNotFound(): self
    {
        return new self(
            'Alamat tidak ditemukan. Silakan coba dengan alamat yang lebih spesifik.',
            404,
            'geocoding.address_not_found',
        );
    }

    public static function coordinatesNotFound(): self
    {
        return new self(
            'Koordinat tidak valid atau tidak ditemukan alamat.',
            404,
            'geocoding.coordinates_not_found',
        );
    }
}
