<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

class PaymentPinException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'payment_pin.operation_failed',
        public readonly ?CarbonInterface $lockedUntil = null,
        public readonly ?int $remainingAttempts = null,
    ) {
        parent::__construct($message);
    }

    public static function notSet(): self
    {
        return new self('Anda belum mengatur PIN pembayaran.', 422, 'payment_pin.not_set');
    }

    public static function required(): self
    {
        return new self('PIN pembayaran wajib diisi.', 422, 'payment_pin.required');
    }

    public static function alreadySet(): self
    {
        return new self('PIN pembayaran sudah diatur. Gunakan menu ubah PIN.', 422, 'payment_pin.already_set');
    }

    public static function invalid(int $remainingAttempts): self
    {
        return new self(
            "PIN salah. Sisa percobaan: {$remainingAttempts}.",
            422,
            'payment_pin.invalid',
            remainingAttempts: $remainingAttempts,
        );
    }

    public static function locked(CarbonInterface $until): self
    {
        return new self(
            'PIN terkunci karena terlalu banyak percobaan salah. Coba lagi setelah '.$until->format('H:i').'.',
            423,
            'payment_pin.locked',
            lockedUntil: $until,
        );
    }

    public static function invalidPassword(): self
    {
        return new self('Password akun salah.', 422, 'payment_pin.invalid_password');
    }

    public static function weak(): self
    {
        return new self('PIN terlalu mudah ditebak. Hindari angka berulang atau berurutan.', 422, 'payment_pin.weak');
    }

    public static function sameAsCurrent(): self
    {
        return new self('PIN baru harus berbeda dari PIN saat ini.', 422, 'payment_pin.same_as_current');
    }
}
