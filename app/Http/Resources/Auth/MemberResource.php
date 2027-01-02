<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\ApiJsonResource;
use App\Models\Member;
use Illuminate\Http\Request;

/**
 * @mixin Member
 */
class MemberResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_number' => $this->member_number,
            'nik' => $this->nik,
            'full_name' => $this->full_name,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'gender' => $this->gender,
            'address' => $this->address,
            'phone' => $this->phone,
            'occupation' => $this->occupation,
            'education' => $this->education,
            'monthly_income' => $this->monthly_income ? (float) $this->monthly_income : null,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'membership_status' => $this->membership_status,
            'terms_version' => $this->terms_version,
            'terms_accepted_at' => $this->terms_accepted_at?->toISOString(),
            'join_date' => $this->join_date?->format('Y-m-d'),
            'resign_date' => $this->resign_date?->format('Y-m-d'),
            'rejection_reason' => $this->rejection_reason,
            'profile_photo' => $this->profile_photo,
            'ktp_photo' => $this->when($this->relationLoaded('documents'), fn (): ?string => $this->documentFilePath('ktp')),
            'selfie_photo' => $this->when($this->relationLoaded('documents'), fn (): ?string => $this->documentFilePath('selfie_photo')),
            'employment' => $this->when($this->relationLoaded('employment'), fn (): ?array => $this->employment === null ? null : [
                'status' => $this->employment->status->value,
                'status_label' => $this->employment->status->label(),
                'agency' => $this->employment->agency === null ? null : [
                    'id' => $this->employment->agency->id,
                    'name' => $this->employment->agency->name,
                ],
                'nip' => $this->employment->nip,
                'grade' => $this->employment->grade,
                'service_end_date' => $this->employment->service_end_date?->format('Y-m-d'),
            ]),
            'cooperative' => $this->when($this->relationLoaded('cooperative'), function () {
                if (! $this->cooperative) {
                    return null;
                }

                return [
                    'id' => $this->cooperative->id,
                    'name' => $this->cooperative->name,
                    'code' => $this->cooperative->code,
                ];
            }),
            'user' => $this->when($this->relationLoaded('user'), function () {
                if (! $this->user) {
                    return null;
                }

                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                ];
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Path file di storage untuk tipe dokumen anggota (mis. ktp, selfie_photo).
     */
    protected function documentFilePath(string $documentType): ?string
    {
        if (! $this->relationLoaded('documents')) {
            return null;
        }

        return $this->documents->firstWhere('document_type', $documentType)?->file_path;
    }
}
