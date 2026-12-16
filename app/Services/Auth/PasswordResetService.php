<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\FontteWhatsAppService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class PasswordResetService
{
    private const OTP_TTL_MINUTES = 60;

    private const OTP_MAX_ATTEMPTS = 5;

    public function __construct(private readonly FontteWhatsAppService $whatsApp) {}

    /**
     * Kirim OTP ke email, atau ke WhatsApp bila identitasnya nomor HP.
     * Akun yang tidak terdaftar diabaikan diam-diam agar tidak bisa ditebak.
     */
    public function requestOtp(string $identifier): void
    {
        $user = $this->findUser($identifier);

        // Paling banyak 3 kiriman per 15 menit, supaya pesan tidak bisa dibanjirkan.
        if (! $user || ! RateLimiter::attempt('otp-send:'.$identifier, 3, fn () => true, 900)) {
            return;
        }

        $token = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $identifier],
            [
                'email' => $identifier,
                'token' => Hash::make($token),
                'created_at' => now(),
            ]
        );
        RateLimiter::clear('otp-fail:'.$identifier);

        if (str_contains($identifier, '@')) {
            try {
                Mail::to($user->email)->send(new PasswordResetMail($user, $token));
            } catch (\Exception $e) {
                Log::error('Failed to send password reset email: '.$e->getMessage());

                throw AuthOperationException::mailDeliveryFailed($e);
            }

            return;
        }

        $result = $this->whatsApp->sendMessage(
            $identifier,
            "Kode reset password Anda: {$token}\nBerlaku ".self::OTP_TTL_MINUTES.' menit. Jangan berikan kode ini kepada siapa pun.',
        );

        if (! $result['success']) {
            Log::error('Failed to send password reset WhatsApp: '.$result['message']);

            throw AuthOperationException::whatsappDeliveryFailed();
        }
    }

    private function findUser(string $identifier): ?User
    {
        return User::query()
            ->where(str_contains($identifier, '@') ? 'email' : 'phone', $identifier)
            ->first();
    }

    /**
     * Verifikasi kode OTP (langkah validasi di frontend).
     */
    public function verifyOtp(string $email, string $token): void
    {
        try {
            DB::transaction(function () use ($email, $token): void {
                $this->validateTokenRow($email, $token, 'Token tidak valid');
            });
        } catch (AuthOperationException $e) {
            $this->discardDeadToken($email, $e);

            throw $e;
        }
    }

    /**
     * Reset password menggunakan OTP. Token dikunci (lockForUpdate) di dalam
     * transaksi untuk mencegah pemakaian ganda.
     */
    public function resetPassword(string $email, string $token, string $newPassword): void
    {
        try {
            DB::transaction(function () use ($email, $token, $newPassword): void {
                $this->validateTokenRow($email, $token, 'Token tidak valid atau sudah kadaluarsa');

                $user = $this->findUser($email);

                if (! $user) {
                    throw AuthOperationException::userNotFound();
                }

                $user->password = Hash::make($newPassword);

                // Kode lewat WhatsApp sekaligus membuktikan kepemilikan nomor.
                if (! str_contains($email, '@')) {
                    $user->phone_verified_at ??= now();
                }

                $user->save();

                DB::table('password_reset_tokens')
                    ->where('email', $email)
                    ->delete();

                $user->tokens()->delete();
            });
        } catch (AuthOperationException $e) {
            $this->discardDeadToken($email, $e);

            throw $e;
        }
    }

    /**
     * Ambil dan validasi baris token dengan lockForUpdate agar token
     * kedaluwarsa/terpakai tidak bisa dipakai dua kali secara paralel.
     */
    private function validateTokenRow(string $email, string $token, string $missingMessage): void
    {
        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->lockForUpdate()
            ->first();

        if (! $resetRecord) {
            throw AuthOperationException::resetTokenInvalid($missingMessage);
        }

        $createdAt = Carbon::parse($resetRecord->created_at);
        if ($createdAt->addMinutes(self::OTP_TTL_MINUTES)->isPast()) {
            throw AuthOperationException::resetTokenExpired();
        }

        if (! Hash::check($token, $resetRecord->token)) {
            throw AuthOperationException::otpInvalid();
        }
    }

    /**
     * Hapus token kadaluarsa atau yang sudah 5 kali salah. Dilakukan di luar transaksi utama
     * agar penghapusan tidak ikut ter-rollback saat exception dilempar.
     */
    private function discardDeadToken(string $identifier, AuthOperationException $e): void
    {
        $exhausted = $e->errorCode === AuthOperationException::otpInvalid()->errorCode
            && RateLimiter::hit('otp-fail:'.$identifier, self::OTP_TTL_MINUTES * 60) >= self::OTP_MAX_ATTEMPTS;

        if ($exhausted || $e->errorCode === 'auth.reset_token_expired') {
            DB::table('password_reset_tokens')
                ->where('email', $identifier)
                ->delete();
        }
    }
}
