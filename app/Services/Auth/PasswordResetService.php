<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PasswordResetService
{
    private const OTP_TTL_MINUTES = 60;

    /**
     * Kirim OTP reset password ke email user.
     *
     * @return string|null Email tujuan, atau null jika email tidak terdaftar
     *                     (pesan generik demi keamanan).
     */
    public function requestOtp(string $email): ?string
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            return null;
        }

        $token = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'email' => $email,
                'token' => Hash::make($token),
                'created_at' => now(),
            ]
        );

        try {
            Mail::to($user->email)->send(new PasswordResetMail($user, $token));
        } catch (\Exception $e) {
            Log::error('Failed to send password reset email: '.$e->getMessage());

            throw AuthOperationException::mailDeliveryFailed($e);
        }

        return $email;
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
            $this->deleteTokenIfExpired($email, $e);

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

                $user = User::where('email', $email)->first();

                if (! $user) {
                    throw AuthOperationException::userNotFound();
                }

                $user->password = Hash::make($newPassword);
                $user->save();

                DB::table('password_reset_tokens')
                    ->where('email', $email)
                    ->delete();

                $user->tokens()->delete();
            });
        } catch (AuthOperationException $e) {
            $this->deleteTokenIfExpired($email, $e);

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
     * Hapus token kadaluarsa di luar transaksi utama agar penghapusan
     * tidak ikut ter-rollback saat exception dilempar.
     */
    private function deleteTokenIfExpired(string $email, AuthOperationException $e): void
    {
        if ($e->errorCode === 'auth.reset_token_expired') {
            DB::table('password_reset_tokens')
                ->where('email', $email)
                ->delete();
        }
    }
}
