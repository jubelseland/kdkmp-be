<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\User;
use App\Services\Employment\MemberEmploymentService;
use App\Services\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MemberVerificationService
{
    public function __construct(private MemberEmploymentService $employments) {}

    /**
     * Submit verifikasi anggota (pertama kali atau verifikasi ulang).
     *
     * @param  array<string, mixed>  $data  Data anggota tervalidasi.
     * @param  array{profile_photo?: UploadedFile|null, ktp_photo?: UploadedFile|null, selfie_photo?: UploadedFile|null}  $files
     * @param  array<string, mixed>  $employment  Data kepegawaian; diabaikan bila fitur pegawai koperasinya mati.
     * @return array{member: Member, is_reverification: bool}
     */
    public function submitVerification(?User $user, array $data, array $files, array $employment = []): array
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

        // Data yang sudah dihapus tetap diperiksa agar penangguhan tidak bisa dilewati.
        if (Member::withTrashed()->where('user_id', $user->id)->where('membership_status', 'suspended')->exists()) {
            throw AuthOperationException::memberSuspended();
        }

        // Ditolak atau sudah keluar: ajukan lagi memakai data yang sama.
        $isReVerification = $existingMember && in_array($existingMember->membership_status, ['inactive', 'resigned'], true);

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

        if (filled($data['terms_version'] ?? null)) {
            $memberAttributes['terms_version'] = $data['terms_version'];
            $memberAttributes['terms_accepted_at'] = now();
        }

        $paths = $this->storePhotos($files);

        try {
            $member = $this->saveApplication($user, $existingMember, $isReVerification, $memberAttributes, $paths, $employment);
        } catch (\Throwable $e) {
            $this->deletePhotos($paths);

            throw $e;
        }

        $member->load(['cooperative', 'user', 'documents'])->loadEmploymentIfEnabled();

        if ($isReVerification) {
            NotificationService::notifyAdminsMemberReVerification($member);
        }

        return [
            'member' => $member,
            'is_reverification' => (bool) $isReVerification,
        ];
    }

    /**
     * @param  array<string, mixed>  $files
     * @return array<string, string>
     */
    private function storePhotos(array $files): array
    {
        $folders = [
            'profile_photo' => 'members/profile_photos',
            'ktp_photo' => 'members/documents',
            'selfie_photo' => 'members/documents',
        ];
        $paths = [];

        foreach ($folders as $field => $folder) {
            if (! isset($files[$field])) {
                continue;
            }

            try {
                $path = $files[$field]->store($folder, 's3');
            } catch (\Throwable $e) {
                report($e);
                $path = false;
            }

            if (! $path) {
                $this->deletePhotos($paths);

                throw AuthOperationException::uploadFailed();
            }

            $paths[$field] = $path;
        }

        return $paths;
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function deletePhotos(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('s3')->delete(array_values($paths));
        }
    }

    /**
     * @param  array<string, mixed>  $memberAttributes
     * @param  array<string, string>  $paths
     * @param  array<string, mixed>  $employment
     */
    private function saveApplication(User $user, ?Member $existingMember, bool $isReVerification, array $memberAttributes, array $paths, array $employment): Member
    {
        // Retry 5x jika terjadi deadlock.
        return DB::transaction(function () use ($user, $existingMember, $isReVerification, $memberAttributes, $paths, $employment): Member {
            $member = $this->saveMember($user, $existingMember, $isReVerification, $memberAttributes);
            $this->employments->save($member, $employment);

            if ($isReVerification) {
                MemberDocument::where('member_id', $member->id)
                    ->whereIn('document_type', ['ktp', 'selfie_photo'])
                    ->delete();
            }

            if (isset($paths['profile_photo'])) {
                $member->update(['profile_photo' => $paths['profile_photo']]);
            }

            foreach (['ktp_photo' => 'ktp', 'selfie_photo' => 'selfie_photo'] as $field => $type) {
                if (isset($paths[$field])) {
                    MemberDocument::create([
                        'member_id' => $member->id,
                        'document_type' => $type,
                        'file_path' => $paths[$field],
                    ]);
                }
            }

            return $member;
        }, 5);
    }

    /**
     * @param  array<string, mixed>  $memberAttributes
     */
    private function saveMember(User $user, ?Member $existingMember, bool $isReVerification, array $memberAttributes): Member
    {
        if ($isReVerification) {
            $existingMember->update([
                ...$memberAttributes,
                'membership_status' => 'pending',
                'resign_date' => null,
                'rejection_reason' => null,
                'rejected_at' => null,
                'rejected_by' => null,
                'join_date' => now(),
            ]);

            return $existingMember;
        }

        $trashedByNik = Member::onlyTrashed()
            ->where('cooperative_id', $user->cooperative_id)
            ->where('nik', $memberAttributes['nik'])
            ->first();

        if ($trashedByNik) {
            if ($trashedByNik->user_id && (int) $trashedByNik->user_id !== (int) $user->id) {
                throw AuthOperationException::nikUnavailable();
            }

            $trashedByNik->restore();
            $trashedByNik->update([
                ...$memberAttributes,
                'user_id' => $user->id,
                'membership_status' => 'pending',
                'resign_date' => null,
                'rejection_reason' => null,
                'rejected_at' => null,
                'rejected_by' => null,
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
