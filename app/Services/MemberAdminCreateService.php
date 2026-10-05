<?php

namespace App\Services;

use App\Data\MemberStoreResult;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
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

            app(MemberUserAccountService::class)->sync($member, $data['user'] ?? null);

            return new MemberStoreResult($member->fresh(), $restored);
        });
    }
}
