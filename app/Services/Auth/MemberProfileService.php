<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\AuthOperationException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MemberProfileService
{
    /**
     * Field member yang boleh diperbarui lewat endpoint profil.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'full_name',
        'birth_place',
        'birth_date',
        'gender',
        'address',
        'phone',
        'occupation',
        'education',
        'monthly_income',
        'emergency_contact_name',
        'emergency_contact_phone',
    ];

    /**
     * Update profil member. Upload foto dilakukan secara staged: file baru
     * diunggah dulu, DB di-commit, baru file lama dihapus. Jika gagal,
     * file baru yang sudah terunggah dibersihkan kembali.
     *
     * @param  array<string, mixed>  $data  Field profil yang dikirim client (sudah tervalidasi/di-merge).
     */
    public function updateProfile(?User $user, array $data, ?UploadedFile $profilePhoto = null): User
    {
        if (! $user) {
            throw AuthOperationException::unauthenticated();
        }

        $member = $user->member;

        if (! $member) {
            throw AuthOperationException::memberNotFound();
        }

        if ($member->membership_status !== 'active') {
            throw AuthOperationException::memberNotActive($member->membership_status);
        }

        $updateData = [];
        foreach (self::ALLOWED_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $updateData[$field] = ($value === '' || $value === null) ? null : $value;
            }
        }

        $oldPhotoPath = $member->profile_photo;
        $newPhotoPath = null;

        try {
            if ($profilePhoto) {
                $newPhotoPath = $profilePhoto->store('members/profile_photos', 's3');
                $updateData['profile_photo'] = $newPhotoPath;
            }

            if (! empty($updateData)) {
                DB::transaction(function () use ($member, $updateData): void {
                    $member->update($updateData);
                });
            }
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                Storage::disk('s3')->delete($newPhotoPath);
            }

            throw $e;
        }

        if ($newPhotoPath && $oldPhotoPath) {
            Storage::disk('s3')->delete($oldPhotoPath);
        }

        $member->refresh();

        return $user->load(['cooperative', 'member', 'roles']);
    }
}
