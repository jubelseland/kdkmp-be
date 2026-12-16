<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserRegistrationService
{
    public function __construct(private readonly PhoneVerificationService $phoneVerificationService) {}

    /**
     * @param  array{name: string, email?: string|null, phone: string, password: string, cooperative_id: int|string, registration_token?: string|null}  $data
     */
    public function register(array $data): User
    {
        $cooperative = Cooperative::find($data['cooperative_id']);

        if (! $cooperative) {
            throw AuthOperationException::cooperativeNotFound();
        }

        // Token wajib hanya bila verifikasi aktif (RegisterRequest); bila dikirim, selalu diperiksa.
        $registrationToken = $data['registration_token'] ?? null;

        if ($registrationToken && ! $this->phoneVerificationService->isVerifiedForRegistration($data['phone'], $registrationToken)) {
            throw AuthOperationException::registrationTokenInvalid();
        }

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'],
            'password' => Hash::make($data['password']),
            'cooperative_id' => $data['cooperative_id'],
        ]);
        $user->forceFill(['phone_verified_at' => $registrationToken ? now() : null])->save();

        if ($registrationToken) {
            $this->phoneVerificationService->forgetRegistration($registrationToken);
        }

        return $user->load(['cooperative', 'roles']);
    }
}
