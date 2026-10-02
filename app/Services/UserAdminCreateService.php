<?php

namespace App\Services;

use App\Data\UserStoreResult;
use App\Models\User;
use App\Support\UserDirectory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserAdminCreateService
{
    /**
     * Buat pengguna baru, atau restore jika email soft-deleted sudah ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, ?User $actor = null): UserStoreResult
    {
        $actor ??= Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $data = UserDirectory::normalize($actor, $data);

        $email = (string) ($data['email'] ?? '');

        $data['status'] = $data['status'] ?? User::STATUS_APPROVED;
        $data['approved_by'] = $data['approved_by'] ?? Auth::id();
        $data['approved_at'] = $data['approved_at'] ?? now();

        return DB::transaction(function () use ($data, $email): UserStoreResult {
            $active = User::query()->where('email', $email)->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'email' => 'Email sudah digunakan.',
                ]);
            }

            $attributes = collect($data)
                ->only([
                    'cooperative_id',
                    'affiliation',
                    'name',
                    'email',
                    'password',
                    'status',
                    'approved_by',
                    'approved_at',
                    'avatar_url',
                ])
                ->all();

            $trashed = User::onlyTrashed()->where('email', $email)->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->fill($attributes);
                $trashed->save();

                return new UserStoreResult($trashed->fresh(), true);
            }

            return new UserStoreResult(User::create($attributes), false);
        });
    }
}
