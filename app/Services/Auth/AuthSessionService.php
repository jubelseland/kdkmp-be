<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthSessionService
{
    /**
     * Identitas bisa berupa email, nomor HP, atau nomor anggota.
     *
     * @return array{user: User, access_token: string}
     */
    public function login(string $identifier, string $password): array
    {
        $user = $this->findByIdentifier($identifier, $password);

        if (! $user || ! Auth::attempt(['id' => $user->id, 'password' => $password])) {
            throw AuthOperationException::invalidCredentials();
        }

        /** @var User $user */
        $user = Auth::user();

        if ($user->status === User::STATUS_REJECTED) {
            throw AuthOperationException::accountRejected();
        }

        $user->load(['cooperative', 'member', 'roles']);

        return [
            'user' => $user,
            'access_token' => $user->createToken('auth_token')->plainTextToken,
        ];
    }

    /**
     * Nomor anggota hanya unik per koperasi, jadi password ikut menentukan akun yang dimaksud.
     */
    private function findByIdentifier(string $identifier, string $password): ?User
    {
        if (str_contains($identifier, '@')) {
            return User::query()->where('email', $identifier)->first();
        }

        $phone = PhoneNumber::normalize($identifier);

        $matches = User::query()
            ->where(function ($query) use ($identifier, $phone): void {
                $query->whereHas('member', fn ($member) => $member
                    ->where('member_number', $identifier)
                    ->whereIn('membership_status', ['active', 'suspended', 'resigned']));

                if ($phone) {
                    $query->orWhere('phone', $phone);
                }
            })
            ->limit(5)
            ->get()
            ->filter(fn (User $user): bool => Hash::check($password, $user->password));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function logout(?User $user): void
    {
        if (! $user) {
            throw AuthOperationException::userNotFound();
        }

        $user->currentAccessToken()->delete();
    }

    public function loadProfile(?User $user): User
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        $user->load(['cooperative', 'member', 'roles']);
        $user->member?->loadEmploymentIfEnabled();

        return $user;
    }
}
