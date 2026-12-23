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
use Illuminate\Support\Str;

class PhoneVerificationService
{
    private const OTP_TTL_MINUTES = 10;

    private const OTP_MAX_ATTEMPTS = 5;

    private const REGISTRATION_TTL_MINUTES = 30;

    public function __construct(private readonly FontteWhatsAppService $whatsApp) {}

    public function send(User $user): void
    {
        if (! $user->phone) {
            throw AuthOperationException::phoneMissing();
        }

        if ($user->phone_verified_at) {
            throw AuthOperationException::phoneAlreadyVerified();
        }

        $this->sendCode('user:'.$user->id, $user->phone, $user->phone);
    }

    /**
     * Kirim kode ke nomor baru. Nomor akun baru berganti setelah kodenya benar, lihat verify().
     */
    public function sendForChange(User $user, string $phone): void
    {
        if ($user->phone === $phone && $user->phone_verified_at) {
            throw AuthOperationException::phoneAlreadyVerified();
        }

        $this->sendCode('user:'.$user->id, $phone, $user->phone);
    }

    public function verify(User $user, string $token): User
    {
        $phone = $this->checkCode('user:'.$user->id, $token, $user->phone);

        // Nomor bisa keburu dipakai akun lain selama kode ditunggu.
        if (User::withTrashed()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            throw AuthOperationException::phoneRegistered('Nomor HP sudah dipakai akun lain.');
        }

        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

        return $user->load(['cooperative', 'member', 'roles']);
    }

    /**
     * Kirim kode untuk mereset PIN pembayaran ke nomor akun yang sudah terverifikasi.
     */
    public function sendForPinReset(User $user): void
    {
        if (! $user->phone || ! $user->phone_verified_at) {
            throw AuthOperationException::phoneMissing();
        }

        $this->sendCode('pin-reset:'.$user->id, $user->phone, $user->phone, 'Kode reset PIN pembayaran Anda');
    }

    /**
     * Periksa dan habiskan kode reset PIN. Kode salah dihitung dan dibatasi seperti OTP lainnya.
     */
    public function verifyForPinReset(User $user, string $token): void
    {
        $this->checkCode('pin-reset:'.$user->id, $token, $user->phone);
    }

    /**
     * Kirim kode ke nomor calon pendaftar, sebelum akunnya ada.
     */
    public function sendForRegistration(string $phone): void
    {
        if (User::withTrashed()->where('phone', $phone)->exists()) {
            throw AuthOperationException::phoneRegistered();
        }

        $this->sendCode('register:'.$phone, $phone);
    }

    /**
     * Tukar kode yang benar dengan bukti verifikasi untuk dipakai saat mendaftar.
     */
    public function verifyForRegistration(string $phone, string $token): string
    {
        $this->checkCode('register:'.$phone, $token);

        $registrationToken = Str::random(64);
        Cache::put($this->registrationKey($registrationToken), $phone, now()->addMinutes(self::REGISTRATION_TTL_MINUTES));

        return $registrationToken;
    }

    public function isVerifiedForRegistration(string $phone, string $registrationToken): bool
    {
        return Cache::get($this->registrationKey($registrationToken)) === $phone;
    }

    public function forgetRegistration(string $registrationToken): void
    {
        Cache::forget($this->registrationKey($registrationToken));
    }

    /**
     * @param  string|null  $accountPhone  Nomor akun saat kode dikirim; kode batal bila nomor itu sudah berubah.
     * @param  string  $label  Awal kalimat pesan WhatsApp.
     */
    private function sendCode(string $subject, string $phone, ?string $accountPhone = null, string $label = 'Kode verifikasi nomor HP Anda'): void
    {
        // Jeda 60 detik antar kiriman, paling banyak 5 kali per jam.
        $cooldownKey = 'phone-otp-cooldown:'.$subject;
        $hourlyKey = 'phone-otp-hourly:'.$subject;

        // hit() dihitung sebelum mengirim agar permintaan bersamaan tidak mengirim ganda.
        if (RateLimiter::tooManyAttempts($hourlyKey, 5) || RateLimiter::hit($cooldownKey, 60) > 1) {
            throw AuthOperationException::otpThrottled();
        }

        $token = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $result = $this->whatsApp->sendMessage(
            $phone,
            "{$label}: {$token}\nBerlaku ".self::OTP_TTL_MINUTES.' menit. Jangan berikan kode ini kepada siapa pun.',
        );

        if (! $result['success']) {
            RateLimiter::clear($cooldownKey);
            Log::error('Failed to send phone verification: '.$result['message']);

            throw AuthOperationException::whatsappDeliveryFailed();
        }

        RateLimiter::hit($hourlyKey, 3600);
        RateLimiter::clear('phone-otp-fail:'.$subject);

        Cache::put(
            'phone-otp:'.$subject,
            ['phone' => $phone, 'account_phone' => $accountPhone, 'hash' => Hash::make($token)],
            now()->addMinutes(self::OTP_TTL_MINUTES),
        );
    }

    /**
     * @return string Nomor yang terbukti menerima kode.
     */
    private function checkCode(string $subject, string $token, ?string $accountPhone = null): string
    {
        $otp = Cache::get('phone-otp:'.$subject);

        if (! $otp || $otp['account_phone'] !== $accountPhone) {
            throw AuthOperationException::resetTokenExpired();
        }

        if (! Hash::check($token, $otp['hash'])) {
            if (RateLimiter::hit('phone-otp-fail:'.$subject, self::OTP_TTL_MINUTES * 60) >= self::OTP_MAX_ATTEMPTS) {
                Cache::forget('phone-otp:'.$subject);
            }

            throw AuthOperationException::otpInvalid();
        }

        Cache::forget('phone-otp:'.$subject);

        return $otp['phone'];
    }

    private function registrationKey(string $registrationToken): string
    {
        return 'phone-registration:'.hash('sha256', $registrationToken);
    }
}
