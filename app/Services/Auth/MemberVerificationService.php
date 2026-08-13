<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class MemberVerificationService
{
    /**
     * Submit verifikasi anggota (pertama kali atau verifikasi ulang).
     *
     * @param  array<string, mixed>  $data  Data anggota tervalidasi.
     * @param  array{profile_photo?: UploadedFile|null, ktp_photo?: UploadedFile|null, selfie_photo?: UploadedFile|null}  $files
     * @return array{member: Member, is_reverification: bool}
     */
    public function submitVerification(?User $user, array $data, array $files): array
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        $existingMember = Member::where('user_id', $user->id)->first();

        if ($existingMember && in_array($existingMember->membership_status, ['pending', 'active'], true)) {
            throw $existingMember->membership_status === 'pending'
                ? AuthOperationException::memberVerificationPending()
                : AuthOperationException::memberAlreadyActive();
        }

        $isReVerification = $existingMember && $existingMember->membership_status === 'inactive';

        $memberAttributes = [
            'nik' => $data['nik'],
            'full_name' => $data['full_name'],
            'birth_place' => $data['birth_place'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'gender' => $data['gender'],
            'address' => $data['address'],
            'phone' => $data['phone'],
            'occupation' => $data['occupation'] ?? null,
            'education' => $data['education'] ?? null,
            'monthly_income' => $data['monthly_income'] ?? null,
            'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
        ];

        // Retry 5x jika terjadi deadlock.
        $member = DB::transaction(function () use ($user, $existingMember, $isReVerification, $memberAttributes): Member {
            if ($isReVerification) {
                $existingMember->update([
                    ...$memberAttributes,
                    'membership_status' => 'pending',
                    'resign_date' => null,
                    'join_date' => now(),
                ]);

                return $existingMember;
            }

            $trashedByNik = Member::onlyTrashed()
                ->where('cooperative_id', $user->cooperative_id)
                ->where('nik', $memberAttributes['nik'])
                ->first();

            if ($trashedByNik) {
                $trashedByNik->restore();
                $trashedByNik->update([
                    ...$memberAttributes,
                    'user_id' => $user->id,
                    'membership_status' => 'pending',
                    'resign_date' => null,
                    'join_date' => now(),
                    'member_number' => null,
                ]);

                return $trashedByNik->refresh();
            }

            return Member::create([
                ...$memberAttributes,
                'cooperative_id' => $user->cooperative_id,
                'user_id' => $user->id,
                'member_number' => null, // Di-generate saat admin approve.
                'membership_status' => 'pending',
                'join_date' => now(),
            ]);
        }, 5);

        if (! $member) {
            throw new \Exception('Gagal membuat/mengupdate anggota setelah beberapa kali percobaan.');
        }

        if ($isReVerification) {
            MemberDocument::where('member_id', $member->id)
                ->whereIn('document_type', ['ktp', 'selfie_photo'])
                ->delete();
        }

        if (isset($files['profile_photo'])) {
            $profilePath = $files['profile_photo']->store('members/profile_photos', 's3');
            $member->update(['profile_photo' => $profilePath]);
        }

        if (isset($files['ktp_photo'])) {
            MemberDocument::create([
                'member_id' => $member->id,
                'document_type' => 'ktp',
                'file_path' => $files['ktp_photo']->store('members/documents', 's3'),
            ]);
        }

        if (isset($files['selfie_photo'])) {
            MemberDocument::create([
                'member_id' => $member->id,
                'document_type' => 'selfie_photo',
                'file_path' => $files['selfie_photo']->store('members/documents', 's3'),
            ]);
        }

        $member->load(['cooperative', 'user', 'documents']);

        if ($isReVerification) {
            NotificationService::notifyAdminsMemberReVerification($member);
        }

        return [
            'member' => $member,
            'is_reverification' => (bool) $isReVerification,
        ];
    }

    /**
     * Ambil data anggota beserta relasi untuk status verifikasi.
     */
    public function getVerificationMember(?User $user): ?Member
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        return Member::with(['documents', 'cooperative'])
            ->where('user_id', $user->id)
            ->first();
    }
}
