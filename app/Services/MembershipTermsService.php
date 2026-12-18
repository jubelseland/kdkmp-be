<?php

namespace App\Services;

use App\Models\SavingType;

/**
 * Syarat keanggotaan (teks sama untuk semua koperasi) beserta nominal simpanan koperasi anggota.
 */
class MembershipTermsService
{
    /**
     * @return array{version: string, is_draft: bool, title: string, sections: list<array{title: string, points: list<string>}>, savings: array{pokok: float|null, wajib: float|null}}
     */
    public function forCooperative(?int $cooperativeId): array
    {
        return [
            ...config('membership_terms'),
            'savings' => [
                'pokok' => $this->savingAmount($cooperativeId, 'pokok'),
                'wajib' => $this->savingAmount($cooperativeId, 'wajib'),
            ],
        ];
    }

    /**
     * Jenis simpanan dicari dengan cara yang sama seperti saat anggota diaktifkan.
     * Null berarti koperasi belum mengatur nominalnya.
     */
    private function savingAmount(?int $cooperativeId, string $keyword): ?float
    {
        if (! $cooperativeId) {
            return null;
        }

        $amount = (float) SavingType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('name', 'like', "%{$keyword}%")
            ->where('is_active', true)
            ->value('minimum_amount');

        return $amount > 0 ? $amount : null;
    }
}
