<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserRegistrationService
{
    /**
     * @param  array{name: string, email?: string|null, phone: string, password: string, cooperative_id: int|string}  $data
     */
    public function register(array $data): User
    {
        $cooperative = Cooperative::find($data['cooperative_id']);

        if (! $cooperative) {
            throw AuthOperationException::cooperativeNotFound();
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'],
            'password' => Hash::make($data['password']),
            'cooperative_id' => $data['cooperative_id'],
        ]);

        return $user->load(['cooperative', 'roles']);
    }
}
