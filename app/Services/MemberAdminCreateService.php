<?php

namespace App\Services;

use App\Data\MemberStoreResult;
use App\Models\Member;
use App\Services\Employment\MemberEmploymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemberAdminCreateService
{
    /**
     * Buat anggota dari admin Filament, atau restore jika NIK soft-deleted sudah ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, int $cooperativeId, bool $activate = false, ?int $activatedBy = null): MemberStoreResult
    {
        $result = $this->store($data, $cooperativeId);

        if (! $activate) {
            return $result;
        }

        // Anggota yang ditambahkan pengelola langsung aktif, dengan efek yang sama seperti Setujui.
        $issue = app(MemberActivationService::class)->activate($result->member, $activatedBy);

        return new MemberStoreResult($result->member->fresh(), $result->restored, $issue === null, $issue);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function store(array $data, int $cooperativeId): MemberStoreResult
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
                    ...collect($data)->except(['user', 'employment', 'id'])->all(),
                    'membership_status' => 'pending',
                ]);
                $member = $trashed->refresh();
                $restored = true;
            } else {
                $member = Member::create(collect($data)->except(['user', 'employment'])->all());
            }

            app(MemberUserAccountService::class)->sync($member, $data['user'] ?? null);
            app(MemberEmploymentService::class)->save($member, $data['employment'] ?? null);

            return new MemberStoreResult($member->fresh(), $restored);
        });
    }
}
