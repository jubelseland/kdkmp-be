<?php

namespace App\Services;

use App\Data\CourierStoreResult;
use App\Helpers\CourierCodeGenerator;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CourierAdminCreateService
{
    /**
     * Buat kurir baru, atau restore jika NIK soft-deleted sudah ada di koperasi.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, int $cooperativeId): CourierStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $nik = (string) ($data['nik'] ?? '');

        return DB::transaction(function () use ($data, $cooperativeId, $nik): CourierStoreResult {
            $active = Courier::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('nik', $nik)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'nik' => 'NIK sudah digunakan di koperasi ini.',
                ]);
            }

            $trashed = Courier::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('nik', $nik)
                ->first();

            $restored = false;

            if ($trashed) {
                $trashed->restore();
                $trashed->update(collect($data)->except(['user', 'code', 'id'])->all());
                $courier = $trashed->refresh();
                $restored = true;
            } else {
                if (empty($data['code'])) {
                    $data['code'] = CourierCodeGenerator::generate($cooperativeId);
                }

                $courier = Courier::create(collect($data)->except(['user'])->all());
            }

            $plainPassword = $this->attachUserAccount($courier, $data['user'] ?? [], $cooperativeId);

            return new CourierStoreResult($courier->fresh(['cooperative', 'user']), $restored, $plainPassword);
        });
    }

    /**
     * @param  array<string, mixed>  $userData
     */
    private function attachUserAccount(Courier $courier, array $userData, int $cooperativeId): ?string
    {
        if (empty($userData['email']) || empty($userData['name']) || empty($userData['password'])) {
            return null;
        }

        $plainPassword = $userData['password'];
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
                'password' => Hash::make($plainPassword),
                'cooperative_id' => $cooperativeId,
            ]);
            $user = $trashedUser;
        } else {
            $user = User::create([
                'name' => $userData['name'],
                'email' => $email,
                'password' => Hash::make($plainPassword),
                'cooperative_id' => $cooperativeId,
            ]);
        }

        $courier->update(['user_id' => $user->id]);

        return $plainPassword;
    }
}
