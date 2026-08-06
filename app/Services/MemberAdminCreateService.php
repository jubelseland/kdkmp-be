<?php

namespace App\Services;

use App\Data\MemberStoreResult;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MemberAdminCreateService
{
    /**
     * Buat anggota dari admin Filament, atau restore jika NIK soft-deleted sudah ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, int $cooperativeId): MemberStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $data['membership_status'] = $data['membership_status'] ?? 'pending';
        $nik = (string) ($data['nik'] ?? '');

        return DB::transaction(function () use ($data, $cooperativeId, $nik): MemberStoreResult {
            $active = Member::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('nik', $nik)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'nik' => 'NIK sudah digunakan di koperasi ini.',
                ]);
            }

            $trashed = Member::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('nik', $nik)
                ->first();

            $restored = false;

            if ($trashed) {
                $trashed->restore();
                $trashed->update([
                    ...collect($data)->except(['user', 'id'])->all(),
                    'membership_status' => 'pending',
                ]);
                $member = $trashed->refresh();
                $restored = true;
            } else {
                $member = Member::create(collect($data)->except(['user'])->all());
            }

            $this->attachUserAccount($member, $data['user'] ?? [], $cooperativeId);

            return new MemberStoreResult($member->fresh(), $restored);
        });
    }

    /**
     * @param  array<string, mixed>  $userData
     */
    private function attachUserAccount(Member $member, array $userData, int $cooperativeId): void
    {
        if (empty($userData['email']) || empty($userData['name']) || empty($userData['password'])) {
            return;
        }

        $email = $userData['email'];

        $activeUser = User::query()->where('email', $email)->first();
        if ($activeUser) {
            throw ValidationException::withMessages([
                'user.email' => 'Email sudah digunakan.',
            ]);
        }

        $trashedUser = User::onlyTrashed()->where('email', $email)->first();
        if ($trashedUser) {
            $trashedUser->restore();
            $trashedUser->update([
                'name' => $userData['name'],
                'password' => Hash::make($userData['password']),
                'cooperative_id' => $cooperativeId,
            ]);
            $user = $trashedUser;
        } else {
            $user = User::create([
                'name' => $userData['name'],
                'email' => $email,
                'password' => Hash::make($userData['password']),
                'cooperative_id' => $cooperativeId,
            ]);
        }

        $member->update(['user_id' => $user->id]);
    }
}
