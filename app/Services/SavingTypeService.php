<?php

namespace App\Services;

use App\Data\SavingTypeStoreResult;
use App\Enums\SavingInterestBasis;
use App\Enums\SavingInterestPayout;
use App\Models\SavingType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavingTypeService
{
    /**
     * Buat jenis simpanan baru, atau pulihkan dari arsip jika kode sama pernah dipakai.
     */
    public function createOrRestore(array $data, int $cooperativeId): SavingTypeStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $code = (string) ($data['code'] ?? '');

        return DB::transaction(function () use ($data, $cooperativeId, $code): SavingTypeStoreResult {
            $active = SavingType::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'code' => 'Kode Jenis Simpanan sudah digunakan di koperasi ini.',
                ]);
            }

            $trashed = SavingType::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update([
                    'name' => $data['name'],
                    'minimum_amount' => $data['minimum_amount'],
                    'is_mandatory' => $data['is_mandatory'] ?? false,
                    'is_withdrawable' => $data['is_withdrawable'] ?? true,
                    'counts_for_shu_capital' => $data['counts_for_shu_capital'] ?? true,
                    'interest_rate' => $data['interest_rate'] ?? 0,
                    'interest_basis' => $data['interest_basis'] ?? SavingInterestBasis::DailyAverage,
                    'interest_payout' => $data['interest_payout'] ?? SavingInterestPayout::ToBalance,
                    'is_auto_generate_monthly' => $data['is_auto_generate_monthly'] ?? false,
                    'monthly_due_date' => $data['monthly_due_date'] ?? null,
                    'description' => $data['description'] ?? null,
                    'is_active' => true,
                ]);

                return new SavingTypeStoreResult($trashed->fresh(), true);
            }

            return new SavingTypeStoreResult(SavingType::create($data), false);
        });
    }
}
