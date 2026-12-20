<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PaymentPinException;
use App\Models\Member;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PIN pembayaran anggota. Percobaan salah dikunci sementara; hitungannya wajib tersimpan walau pembayaran
 * yang memanggilnya gagal, jadi verifikasi berjalan di transaksi kecilnya sendiri.
 */
class MemberPaymentPinService
{
    public const PIN_LENGTH = 6;

    public const MAX_FAILED_ATTEMPTS = 5;

    public const LOCK_MINUTES = 30;

    /** PIN yang terlalu umum, selain angka berulang dan berurutan. */
    private const COMMON_PINS = ['121212', '112233', '123123', '123321', '102030', '696969'];

    public function __construct(private readonly PhoneVerificationService $phoneVerification) {}

    /**
     * @return array{has_pin: bool, is_locked: bool, locked_until: ?string, remaining_attempts: ?int, set_at: ?string}
     */
    public function status(Member $member): array
    {
        $member->refresh();

        $hasPin = $member->payment_pin !== null;
        $isLocked = $hasPin && $member->payment_pin_locked_until?->isFuture() === true;

        return [
            'has_pin' => $hasPin,
            'is_locked' => $isLocked,
            'locked_until' => $isLocked ? $member->payment_pin_locked_until->toISOString() : null,
            'remaining_attempts' => $hasPin && ! $isLocked
                ? max(0, self::MAX_FAILED_ATTEMPTS - (int) $member->payment_pin_failed_attempts)
                : null,
            'set_at' => $member->payment_pin_set_at?->toISOString(),
        ];
    }

    /**
     * Atur PIN pertama kali. Memerlukan password akun agar token yang dicuri tidak cukup untuk memasang PIN.
     */
    public function set(Member $member, User $user, string $pin, string $password): void
    {
        $this->assertStrong($pin);

        if (! Hash::check($password, (string) $user->password)) {
            throw PaymentPinException::invalidPassword();
        }

        DB::transaction(function () use ($member, $pin): void {
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_pin !== null) {
                throw PaymentPinException::alreadySet();
            }

            $this->store($locked, $pin);
        });
    }

    /**
     * Ubah PIN. PIN lama diverifikasi lewat jalur yang sama dengan pembayaran, jadi salah memasukkannya
     * ikut dihitung dan bisa mengunci.
     */
    public function change(Member $member, string $currentPin, string $newPin): void
    {
        $this->assertStrong($newPin);

        if ($currentPin === $newPin) {
            throw PaymentPinException::sameAsCurrent();
        }

        $this->verify($member, $currentPin);

        DB::transaction(function () use ($member, $newPin): void {
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $this->store($locked, $newPin);
        });
    }

    /**
     * Kirim kode reset PIN ke WhatsApp pemilik akun.
     */
    public function sendResetCode(User $user): void
    {
        $this->phoneVerification->sendForPinReset($user);
    }

    /**
     * Pasang PIN baru setelah kode WhatsApp benar. Berlaku walau PIN lama terkunci. Kekuatan PIN dicek lebih
     * dulu agar kode tidak terpakai oleh PIN yang ditolak.
     */
    public function resetWithCode(Member $member, User $user, string $code, string $pin): void
    {
        $this->assertStrong($pin);

        $this->phoneVerification->verifyForPinReset($user, $code);

        DB::transaction(function () use ($member, $pin): void {
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $this->store($locked, $pin);
        });
    }

    /**
     * Admin: hapus PIN anggota. Anggota harus mengatur ulang PIN dengan password akunnya.
     */
    public function clear(Member $member): void
    {
        $member->forceFill([
            'payment_pin' => null,
            'payment_pin_set_at' => null,
            'payment_pin_failed_attempts' => 0,
            'payment_pin_locked_until' => null,
        ])->save();
    }

    /**
     * Admin: buka kunci tanpa mengganti PIN.
     */
    public function unlock(Member $member): void
    {
        $member->forceFill(['payment_pin_failed_attempts' => 0, 'payment_pin_locked_until' => null])->save();
    }

    /**
     * Periksa PIN. Panggil di luar transaksi database pembayaran: bila dipanggil di dalamnya, kegagalan
     * pembayaran ikut membatalkan hitungan percobaan salah dan PIN bisa ditebak tanpa batas.
     *
     * @throws PaymentPinException
     */
    public function verify(Member $member, string $pin): void
    {
        $failure = DB::transaction(function () use ($member, $pin): ?PaymentPinException {
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_pin === null) {
                return PaymentPinException::notSet();
            }

            if ($locked->payment_pin_locked_until?->isFuture()) {
                return PaymentPinException::locked($locked->payment_pin_locked_until);
            }

            if (Hash::check($pin, $locked->payment_pin)) {
                if ($locked->payment_pin_failed_attempts > 0 || $locked->payment_pin_locked_until !== null) {
                    $locked->forceFill(['payment_pin_failed_attempts' => 0, 'payment_pin_locked_until' => null])->save();
                }

                return null;
            }

            $attempts = (int) $locked->payment_pin_failed_attempts + 1;

            if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                $until = now()->addMinutes(self::LOCK_MINUTES);
                $locked->forceFill(['payment_pin_failed_attempts' => 0, 'payment_pin_locked_until' => $until])->save();

                return PaymentPinException::locked($until);
            }

            $locked->forceFill(['payment_pin_failed_attempts' => $attempts])->save();

            return PaymentPinException::invalid(self::MAX_FAILED_ATTEMPTS - $attempts);
        });

        if ($failure !== null) {
            throw $failure;
        }
    }

    private function store(Member $member, string $pin): void
    {
        $member->forceFill([
            'payment_pin' => Hash::make($pin),
            'payment_pin_set_at' => now(),
            'payment_pin_failed_attempts' => 0,
            'payment_pin_locked_until' => null,
        ])->save();
    }

    private function assertStrong(string $pin): void
    {
        if (preg_match('/^\d{'.self::PIN_LENGTH.'}$/', $pin) !== 1) {
            throw new PaymentPinException('PIN harus terdiri dari '.self::PIN_LENGTH.' angka.', 422, 'payment_pin.invalid_format');
        }

        $digits = array_map('intval', str_split($pin));
        $repeated = count(array_unique($digits)) === 1;
        $ascending = $this->isSequence($digits, 1);
        $descending = $this->isSequence($digits, -1);

        if ($repeated || $ascending || $descending || in_array($pin, self::COMMON_PINS, true)) {
            throw PaymentPinException::weak();
        }
    }

    /**
     * @param  list<int>  $digits
     */
    private function isSequence(array $digits, int $step): bool
    {
        for ($i = 1, $count = count($digits); $i < $count; $i++) {
            if ($step !== $digits[$i] - $digits[$i - 1]) {
                return false;
            }
        }

        return true;
    }
}
