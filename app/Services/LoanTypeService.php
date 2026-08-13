<?php

namespace App\Services;

use App\Data\LoanTypeStoreResult;
use App\Models\LoanType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanTypeService
{
    /**
     * Buat jenis pinjaman baru, atau pulihkan dari arsip jika kode sama pernah dipakai.
     */
    public function createOrRestore(array $data, int $cooperativeId): LoanTypeStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $data['required_documents'] ??= [];
        $code = (string) ($data['code'] ?? '');

        return DB::transaction(function () use ($data, $cooperativeId, $code): LoanTypeStoreResult {
            $active = LoanType::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'code' => "Kode \"{$code}\" sudah dipakai oleh jenis pinjaman \"{$active->name}\".",
                ]);
            }

            $trashed = LoanType::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update($data);

                return new LoanTypeStoreResult($trashed->fresh(), true);
            }

            return new LoanTypeStoreResult(LoanType::create($data), false);
        });
    }

    public function findTrashedByCode(int $cooperativeId, ?string $code): ?LoanType
    {
        if ($code === null || $code === '') {
            return null;
        }

        return LoanType::onlyTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('code', $code)
            ->first();
    }
}
