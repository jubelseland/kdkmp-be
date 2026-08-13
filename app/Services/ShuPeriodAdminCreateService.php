<?php

namespace App\Services;

use App\Data\ShuPeriodStoreResult;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShuPeriodAdminCreateService
{
    /**
     * Buat periode SHU baru, atau restore jika tahun soft-deleted sudah ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, int $cooperativeId): ShuPeriodStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $periodYear = (int) ($data['period_year'] ?? 0);

        $hasDistributions = ShuDistribution::whereHas('shuPeriod', function ($query) use ($cooperativeId, $periodYear) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear);
        })->exists();

        if ($hasDistributions) {
            throw ValidationException::withMessages([
                'period_year' => 'Tidak dapat membuat periode SHU untuk tahun '.$periodYear.' karena sudah ada distribusi SHU untuk tahun tersebut.',
            ]);
        }

        return DB::transaction(function () use ($data, $cooperativeId, $periodYear): ShuPeriodStoreResult {
            $activeRecord = ShuPeriod::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->first();

            if ($activeRecord) {
                throw ValidationException::withMessages([
                    'period_year' => 'Periode SHU untuk tahun '.$periodYear.' sudah ada.',
                ]);
            }

            $softDeletedRecord = ShuPeriod::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->first();

            if ($softDeletedRecord) {
                $softDeletedRecord->restore();
                $softDeletedRecord->update([
                    'period_start_date' => $data['period_start_date'],
                    'period_end_date' => $data['period_end_date'],
                    'notes' => $data['notes'] ?? null,
                    'status' => 'draft',
                    'total_revenue' => 0,
                    'total_cogs' => 0,
                    'total_expense' => 0,
                    'shu_before_tax' => 0,
                    'tax_amount' => 0,
                    'shu_amount' => 0,
                    'calculated_at' => null,
                    'calculated_by' => null,
                ]);

                $softDeletedRecord->allocations()->delete();

                return new ShuPeriodStoreResult($softDeletedRecord->fresh(), true);
            }

            return new ShuPeriodStoreResult(ShuPeriod::create($data), false);
        });
    }
}
