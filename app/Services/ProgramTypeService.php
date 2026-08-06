<?php

namespace App\Services;

use App\Data\ProgramTypeStoreResult;
use App\Models\ProgramType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgramTypeService
{
    /**
     * Buat jenis program baru, atau pulihkan dari arsip jika kode sama pernah dipakai.
     */
    public function createOrRestore(array $data): ProgramTypeStoreResult
    {
        $code = (string) ($data['code'] ?? '');

        return DB::transaction(function () use ($data, $code): ProgramTypeStoreResult {
            $active = ProgramType::query()
                ->where('code', $code)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'code' => "Kode \"{$code}\" sudah dipakai oleh jenis tabungan \"{$active->name}\".",
                ]);
            }

            $trashed = ProgramType::onlyTrashed()
                ->where('code', $code)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update($data);

                return new ProgramTypeStoreResult($trashed->fresh(), true);
            }

            return new ProgramTypeStoreResult(ProgramType::create($data), false);
        });
    }
}
