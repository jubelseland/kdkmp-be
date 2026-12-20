<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cooperative;
use App\Models\CooperativeDocumentType;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\MediaUrl;

/**
 * Menyusun data menu "Informasi Koperasi": profil, dokumen, pengurus, simpanan, dan anggota.
 */
class CooperativeInformationService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Cooperative $cooperative): array
    {
        $cooperative->loadMissing('village.district.regency.province');

        return [
            'profile' => $this->profile($cooperative),
            'documents' => $this->documents($cooperative),
            'officials' => $this->officials($cooperative),
            'savings' => $this->savings($cooperative),
            'members' => $this->members($cooperative),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Cooperative $cooperative): array
    {
        $village = $cooperative->village;

        return [
            'id' => $cooperative->id,
            'name' => $cooperative->name,
            'legal_number' => $cooperative->legal_number,
            'nik' => $cooperative->nik,
            'type' => $cooperative->type?->value,
            'established_date' => $cooperative->established_date?->format('Y-m-d'),
            'address' => $cooperative->address,
            'rt' => $cooperative->rt,
            'rw' => $cooperative->rw,
            'postal_code' => $cooperative->postal_code,
            'village' => $village?->name,
            'district' => $village?->district?->name,
            'regency' => $village?->district?->regency?->name,
            'province' => $village?->district?->regency?->province?->name,
            'latitude' => $cooperative->latitude !== null ? (float) $cooperative->latitude : null,
            'longitude' => $cooperative->longitude !== null ? (float) $cooperative->longitude : null,
            'phone' => $cooperative->phone,
            'email' => $cooperative->email,
            'logo' => $cooperative->logo_url,
            'business_activities' => $cooperative->businessActivities()
                ->orderBy('id')
                ->get(['kbli_code', 'title', 'business_type'])
                ->map(fn ($activity): array => [
                    'kbli_code' => $activity->kbli_code,
                    'title' => $activity->title,
                    'business_type' => $activity->business_type,
                ])
                ->all(),
        ];
    }

    /**
     * Satu baris per jenis dokumen (AD/ART dan lainnya); `file_url` null bila belum diunggah.
     *
     * @return list<array<string, mixed>>
     */
    private function documents(Cooperative $cooperative): array
    {
        $latestByType = $cooperative->documents()
            ->orderBy('uploaded_at')
            ->orderBy('id')
            ->get()
            ->keyBy('cooperative_document_type_id');

        return CooperativeDocumentType::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (CooperativeDocumentType $type) use ($cooperative, $latestByType): array {
                $document = $latestByType->get($type->id);
                $path = in_array($type->code, ['ad', 'art'], true)
                    ? $cooperative->legalDocumentPath($type->code)
                    : $document?->file_path;

                return [
                    'code' => $type->code,
                    'name' => $type->name,
                    'is_required' => $type->is_required,
                    'is_uploaded' => filled($path),
                    'file_name' => filled($path) ? basename($path) : null,
                    'file_url' => MediaUrl::fromKey($path),
                    'uploaded_at' => $document?->uploaded_at?->toISOString(),
                ];
            })
            ->all();
    }

    /**
     * Hanya nama, jabatan, dan peran; NIK, NPWP, dan telepon pengurus tidak dibuka ke anggota.
     *
     * @return array{pengurus: list<array<string, mixed>>, pengawas: list<array<string, mixed>>}
     */
    private function officials(Cooperative $cooperative): array
    {
        $officials = $cooperative->officials()->orderBy('id')->get();

        $mapRole = fn (string $role): array => $officials
            ->where('board_role', $role)
            ->map(fn ($official): array => [
                'id' => $official->id,
                'name' => $official->name,
                'position' => $official->position,
                'gender' => $official->gender,
            ])
            ->values()
            ->all();

        return [
            'pengurus' => $mapRole('PENGURUS'),
            'pengawas' => $mapRole('PENGAWAS'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function savings(Cooperative $cooperative): array
    {
        $totals = SavingAccount::query()
            ->where('cooperative_id', $cooperative->id)
            ->selectRaw('saving_type_id, COUNT(*) as accounts_count, SUM(balance) as total_balance')
            ->groupBy('saving_type_id')
            ->get()
            ->keyBy('saving_type_id');

        $types = SavingType::query()
            ->where('cooperative_id', $cooperative->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (SavingType $type): array => [
                'id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'description' => $type->description,
                'minimum_amount' => (float) $type->minimum_amount,
                'is_mandatory' => $type->is_mandatory,
                'is_withdrawable' => $type->is_withdrawable,
                'accounts_count' => (int) ($totals->get($type->id)?->accounts_count ?? 0),
                'total_balance' => (float) ($totals->get($type->id)?->total_balance ?? 0),
            ])
            ->all();

        return [
            'total_balance' => (float) $totals->sum('total_balance'),
            'by_type' => $types,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function members(Cooperative $cooperative): array
    {
        $summary = Member::query()
            ->where('cooperative_id', $cooperative->id)
            ->selectRaw("SUM(CASE WHEN membership_status = 'active' THEN 1 ELSE 0 END) as active")
            ->selectRaw("SUM(CASE WHEN membership_status = 'active' AND gender = 'male' THEN 1 ELSE 0 END) as male")
            ->selectRaw("SUM(CASE WHEN membership_status = 'active' AND gender = 'female' THEN 1 ELSE 0 END) as female")
            ->selectRaw("SUM(CASE WHEN membership_status = 'active' AND YEAR(join_date) = ? THEN 1 ELSE 0 END) as joined_this_year", [now()->year])
            ->selectRaw("SUM(CASE WHEN membership_status = 'inactive' THEN 1 ELSE 0 END) as inactive")
            ->first();

        return [
            'total_active' => (int) ($summary?->active ?? 0),
            'male' => (int) ($summary?->male ?? 0),
            'female' => (int) ($summary?->female ?? 0),
            'joined_this_year' => (int) ($summary?->joined_this_year ?? 0),
            'total_inactive' => (int) ($summary?->inactive ?? 0),
        ];
    }
}
