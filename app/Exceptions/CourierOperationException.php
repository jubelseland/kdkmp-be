<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class CourierOperationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'courier.operation_failed',
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function courierNotFound(): self
    {
        return new self('Data kurir tidak ditemukan', 404, 'courier.not_found');
    }

    public static function orderNotFound(): self
    {
        return new self('Pesanan tidak ditemukan', 404, 'courier.order_not_found');
    }

    public static function orderNotDeliverable(): self
    {
        return new self(
            'Status pengiriman hanya dapat diubah untuk pesanan yang sedang diproses atau dikirim.',
            422,
            'courier.order_not_deliverable',
        );
    }

    public static function bankAccountNotFound(): self
    {
        return new self('Rekening bank tidak ditemukan', 404, 'courier.bank_account_not_found');
    }

    public static function educationNotFound(): self
    {
        return new self('Konten edukasi tidak ditemukan', 404, 'courier.education_not_found');
    }

    public static function fcmTokenNotFound(): self
    {
        return new self('Courier or FCM token not found', 404, 'courier.fcm_token_not_found');
    }

    public static function insufficientBalance(array $errors): self
    {
        return new self('Saldo tersedia tidak mencukupi', 400, 'courier.insufficient_balance', $errors);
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
