<?php

namespace App\Services;

use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class MemberUserAccountService
{
    /**
     * Sinkronkan akun login anggota dari data form tab Data Akun.
     *
     * @param  array<string, mixed>|null  $userData
     */
    public function sync(Member $member, ?array $userData): void
    {
        if ($userData === null) {
            return;
        }

        $name = trim((string) ($userData['name'] ?? ''));
        $email = strtolower(trim((string) ($userData['email'] ?? '')));
        $password = $userData['password'] ?? null;

        if ($member->user_id) {
            $this->updateExistingUser($member, $name, $email, $password);

            return;
        }

        if ($name === '' || $email === '') {
            return;
        }

        $this->createUserForMember($member, $name, $email, $password);
    }

    protected function updateExistingUser(Member $member, string $name, string $email, mixed $password): void
    {
        $user = $member->user;

        if (! $user) {
            return;
        }

        if ($name !== '') {
            $user->name = $name;
        }

        if ($email !== '') {
            $user->email = $email;
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if (filled($password)) {
            $user->password = $password;
        }

        $user->save();
    }

    protected function createUserForMember(Member $member, string $name, string $email, mixed $password): void
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => filled($password) ? $password : Hash::make('kdkmp123'),
            'cooperative_id' => $member->cooperative_id,
        ]);

        $member->update(['user_id' => $user->id]);
    }
}
