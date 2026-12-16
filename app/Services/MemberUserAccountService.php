<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Models\Member;
use App\Models\User;
use Illuminate\Validation\ValidationException;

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

        $linkUserId = isset($userData['link_user_id']) ? (int) $userData['link_user_id'] : 0;
        $name = trim((string) ($userData['name'] ?? ''));
        $email = strtolower(trim((string) ($userData['email'] ?? '')));
        $password = $userData['password'] ?? null;

        if ($member->user_id) {
            $this->updateExistingUser($member, $name, $email, $password);

            return;
        }

        if ($linkUserId > 0) {
            $this->linkExistingUser($member, User::query()->findOrFail($linkUserId));

            return;
        }

        if ($name === '' || $email === '') {
            return;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            $this->linkExistingUser($member, $existing);

            return;
        }

        $this->createUserForMember($member, $name, $email, $password);
    }

    /**
     * Beri login panel ke anggota yang belum punya akun, atau tautkan ke pengelola yang sudah ada.
     *
     * @param  array<string, mixed>  $userData
     */
    public function grantManagerAccess(Member $member, array $userData): User
    {
        if ($member->user_id) {
            return $member->user()->firstOrFail();
        }

        $this->sync($member, $userData);

        $user = $member->fresh()?->user;

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'Isi email dan kata sandi, atau pilih akun pengelola yang sudah ada.',
            ]);
        }

        return $user;
    }

    public function assertCanLink(Member $member, User $user): void
    {
        $this->assertUserIsLinkable($user, (int) $member->cooperative_id, $member->id);
    }

    public function assertUserIsLinkable(User $user, int $cooperativeId, ?int $exceptMemberId = null): void
    {
        $alreadyLinked = Member::query()
            ->where('user_id', $user->id)
            ->when($exceptMemberId, fn ($query, int $memberId) => $query->where('id', '!=', $memberId))
            ->exists();

        if ($alreadyLinked) {
            throw ValidationException::withMessages($this->linkErrorMessages(
                'Akun ini sudah tertaut ke anggota lain.',
            ));
        }

        if ((int) $user->cooperative_id !== $cooperativeId) {
            throw ValidationException::withMessages($this->linkErrorMessages(
                'Akun tersebut milik koperasi lain.',
            ));
        }

        if (! $user->isCooperativeUser()) {
            throw ValidationException::withMessages($this->linkErrorMessages(
                'Hanya akun pengelola koperasi yang dapat ditautkan ke anggota.',
            ));
        }
    }

    /**
     * @return array<string, string>
     */
    protected function linkErrorMessages(string $message): array
    {
        return [
            'user.email' => $message,
            'email' => $message,
            'link_user_id' => $message,
            'user.link_user_id' => $message,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function linkableManagerOptions(int $cooperativeId): array
    {
        return User::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('affiliation', Affiliation::Cooperative)
            ->whereDoesntHave('member')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user): array => [
                $user->id => "{$user->name} (".($user->email ?: $user->phone).')',
            ])
            ->all();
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

    protected function linkExistingUser(Member $member, User $user): void
    {
        $this->assertCanLink($member, $user);

        $member->update(['user_id' => $user->id]);
    }

    protected function createUserForMember(Member $member, string $name, string $email, mixed $password): void
    {
        if (blank($password)) {
            throw ValidationException::withMessages([
                'user.password' => 'Kata sandi wajib diisi saat membuat akun login baru.',
                'password' => 'Kata sandi wajib diisi saat membuat akun login baru.',
            ]);
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'cooperative_id' => $member->cooperative_id,
            'affiliation' => Affiliation::Cooperative,
            'status' => User::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $member->update(['user_id' => $user->id]);
    }
}
