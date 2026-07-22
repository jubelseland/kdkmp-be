<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class AuthSessionService
{
    /**
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, access_token: string}
     */
    public function login(array $credentials): array
    {
        if (! Auth::attempt($credentials)) {
            throw AuthOperationException::invalidCredentials();
        }

        /** @var User $user */
        $user = Auth::user();
        $user->load(['cooperative', 'member', 'roles']);

        return [
            'user' => $user,
            'access_token' => $user->createToken('auth_token')->plainTextToken,
        ];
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

        return $user->load(['cooperative', 'member', 'roles']);
    }
}
