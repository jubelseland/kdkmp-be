<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\User;
use App\Services\FontteWhatsAppService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class PhoneVerificationService
{
    private const OTP_TTL_MINUTES = 10;

    private const OTP_MAX_ATTEMPTS = 5;

    public function __construct(private readonly FontteWhatsAppService $whatsApp) {}

    public function send(User $user): void
    {
        if (! $user->phone) {
            throw AuthOperationException::phoneMissing();
        }

        if ($user->phone_verified_at) {
            throw AuthOperationException::phoneAlreadyVerified();
        }

        // Jeda 60 detik antar kiriman, paling banyak 5 kali per jam.
        $cooldownKey = 'phone-otp-cooldown:'.$user->id;
        $hourlyKey = 'phone-otp-hourly:'.$user->id;

        if (RateLimiter::tooManyAttempts($cooldownKey, 1) || RateLimiter::tooManyAttempts($hourlyKey, 5)) {
            throw AuthOperationException::otpThrottled();
        }

        $token = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $result = $this->whatsApp->sendMessage(
            $user->phone,
            "Kode verifikasi nomor HP Anda: {$token}\nBerlaku ".self::OTP_TTL_MINUTES.' menit. Jangan berikan kode ini kepada siapa pun.',
        );

        if (! $result['success']) {
            Log::error('Failed to send phone verification: '.$result['message']);

            throw AuthOperationException::whatsappDeliveryFailed();
        }

        RateLimiter::hit($cooldownKey, 60);
        RateLimiter::hit($hourlyKey, 3600);
        RateLimiter::clear('phone-otp-fail:'.$user->id);

        Cache::put(
            $this->cacheKey($user),
            ['phone' => $user->phone, 'hash' => Hash::make($token)],
            now()->addMinutes(self::OTP_TTL_MINUTES),
        );
    }

    public function verify(User $user, string $token): User
    {
        $otp = Cache::get($this->cacheKey($user));

        // Kode hanya berlaku untuk nomor yang dikirimi.
        if (! $otp || $otp['phone'] !== $user->phone) {
            throw AuthOperationException::resetTokenExpired();
        }

        if (! Hash::check($token, $otp['hash'])) {
            if (RateLimiter::hit('phone-otp-fail:'.$user->id, self::OTP_TTL_MINUTES * 60) >= self::OTP_MAX_ATTEMPTS) {
                Cache::forget($this->cacheKey($user));
            }

            throw AuthOperationException::otpInvalid();
        }

        Cache::forget($this->cacheKey($user));
        $user->forceFill(['phone_verified_at' => now()])->save();

        return $user->load(['cooperative', 'member', 'roles']);
    }

    private function cacheKey(User $user): string
    {
        return 'phone-otp:'.$user->id;
    }
}
