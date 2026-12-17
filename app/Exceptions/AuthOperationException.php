<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class AuthOperationException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>|null  $errors
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'auth.operation_failed',
        public readonly ?array $errors = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidCredentials(): self
    {
        return new self('Email atau password salah', 401, 'auth.invalid_credentials');
    }

    public static function unauthenticated(): self
    {
        return new self('User tidak terautentikasi', 401, 'auth.unauthenticated');
    }

    public static function userNotFound(): self
    {
        return new self('User tidak ditemukan', 404, 'auth.user_not_found');
    }

    public static function memberNotFound(): self
    {
        return new self(
            'Data anggota tidak ditemukan. Silakan lakukan verifikasi anggota terlebih dahulu.',
            404,
            'auth.member_not_found',
        );
    }

    public static function memberNotActive(string $membershipStatus): self
    {
        return new self(
            'Anda tidak dapat mengupdate profil. Status keanggotaan Anda: '.$membershipStatus,
            403,
            'auth.member_not_active',
        );
    }

    public static function emailUnchanged(): self
    {
        return new self('Email baru harus berbeda dengan email saat ini', 422, 'auth.email_unchanged');
    }

    public static function currentPasswordInvalid(): self
    {
        return new self('Password lama tidak sesuai', 422, 'auth.current_password_invalid');
    }

    public static function passwordUnchanged(): self
    {
        return new self('Password baru harus berbeda dengan password saat ini', 422, 'auth.password_unchanged');
    }

    public static function cooperativeNotFound(): self
    {
        return new self('Koperasi tidak ditemukan', 404, 'auth.cooperative_not_found');
    }

    public static function memberVerificationPending(): self
    {
        return new self(
            'Verifikasi anggota Anda sedang dalam proses review oleh admin.',
            400,
            'auth.member_verification_pending',
        );
    }

    public static function memberAlreadyActive(): self
    {
        return new self('Anda sudah menjadi anggota aktif.', 400, 'auth.member_already_active');
    }

    public static function identityLocked(): self
    {
        return new self(
            'Nama, jenis kelamin, dan tanggal lahir hanya bisa diubah oleh pengurus koperasi.',
            422,
            'auth.identity_locked',
        );
    }

    public static function accountRejected(): self
    {
        return new self('Akun Anda ditolak. Hubungi pengurus koperasi.', 403, 'auth.account_rejected');
    }

    public static function memberSuspended(): self
    {
        return new self(
            'Keanggotaan Anda ditangguhkan. Hubungi pengurus koperasi.',
            403,
            'auth.member_suspended',
        );
    }

    public static function nikUnavailable(): self
    {
        return new self(
            'NIK ini tercatat pada data anggota lama. Hubungi pengurus koperasi.',
            422,
            'auth.nik_unavailable',
        );
    }

    public static function uploadFailed(): self
    {
        return new self('Foto gagal diunggah. Silakan coba lagi.', 422, 'auth.upload_failed');
    }

    public static function resetTokenInvalid(string $message = 'Token tidak valid'): self
    {
        return new self($message, 422, 'auth.reset_token_invalid');
    }

    public static function resetTokenExpired(): self
    {
        return new self('Token sudah kadaluarsa. Silakan request token baru.', 422, 'auth.reset_token_expired');
    }

    public static function otpInvalid(): self
    {
        return new self('Kode OTP tidak valid', 422, 'auth.otp_invalid');
    }

    /**
     * Kegagalan kirim email: dipetakan controller ke serverErrorResponse
     * agar kontrak lama (500 + code server_error + debug) tetap terjaga.
     */
    public static function whatsappDeliveryFailed(): self
    {
        return new self('Gagal mengirim pesan WhatsApp. Silakan coba lagi nanti.', 500, 'server_error');
    }

    public static function phoneMissing(): self
    {
        return new self('Nomor HP belum diisi.', 422, 'auth.phone_missing');
    }

    public static function phoneRegistered(string $message = 'Nomor HP sudah terdaftar. Silakan masuk atau gunakan lupa kata sandi.'): self
    {
        return new self($message, 422, 'auth.phone_registered');
    }

    public static function registrationTokenInvalid(): self
    {
        return new self('Verifikasi nomor HP tidak berlaku. Ulangi verifikasi nomor Anda.', 422, 'auth.registration_token_invalid');
    }

    public static function phoneLocked(): self
    {
        return new self('Nomor HP mengikuti akun. Ganti lewat menu ganti nomor HP.', 422, 'auth.phone_locked');
    }

    public static function phoneAlreadyVerified(): self
    {
        return new self('Nomor HP sudah terverifikasi.', 422, 'auth.phone_already_verified');
    }

    public static function otpThrottled(): self
    {
        return new self('Tunggu sebentar sebelum meminta kode lagi.', 429, 'too_many_requests');
    }

    public static function mailDeliveryFailed(Throwable $previous): self
    {
        return new self('Gagal mengirim email. Silakan coba lagi nanti.', 500, 'server_error', null, $previous);
    }
}
