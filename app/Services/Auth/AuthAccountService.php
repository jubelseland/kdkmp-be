<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthAccountService
{
    public function __construct(private readonly PhoneVerificationService $phoneVerificationService) {}

    public function updateEmail(?User $user, string $email, string $currentPassword): User
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        if (! Hash::check($currentPassword, $user->password)) {
            throw AuthOperationException::currentPasswordInvalid();
        }

        if ($user->email === $email) {
            throw AuthOperationException::emailUnchanged();
        }

        DB::transaction(function () use ($user, $email): void {
            $user->email = $email;
            $user->email_verified_at = null;
            $user->save();
        });

        return $user->load(['cooperative', 'member', 'roles']);
    }

    /**
     * Dengan verifikasi aktif, nomor baru hanya dikirimi kode; penyimpanannya di PhoneVerificationService::verify().
     */
    public function updatePhone(?User $user, string $phone, string $currentPassword): User
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        if (! Hash::check($currentPassword, $user->password)) {
            throw AuthOperationException::currentPasswordInvalid();
        }

        if (config('auth.phone_verification')) {
            $this->phoneVerificationService->sendForChange($user, $phone);
        } else {
            $user->update(['phone' => $phone]);
        }

        return $user->load(['cooperative', 'member', 'roles']);
    }

    public function updatePassword(?User $user, string $currentPassword, string $newPassword): void
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        if (! Hash::check($currentPassword, $user->password)) {
            throw AuthOperationException::currentPasswordInvalid();
        }

        if (Hash::check($newPassword, $user->password)) {
            throw AuthOperationException::passwordUnchanged();
        }

        DB::transaction(function () use ($user, $newPassword): void {
            $user->password = Hash::make($newPassword);
            $user->save();
        });
    }
}
