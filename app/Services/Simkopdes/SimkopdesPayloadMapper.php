<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;

final class SimkopdesPayloadMapper
{
    /**
     * Minimal cooperative payload based on the PDF structure.
     *
     * @return array<string, mixed>
     */
    public function cooperative(Cooperative $cooperative): array
    {
        $cooperative->loadMissing('village.district.regency.province');

        return [
            'koperasi' => [
                'nomor_sk' => $cooperative->legal_number,
                'nik' => $cooperative->nik,
                'nama_koperasi' => $cooperative->name,
                'nama_sk' => $cooperative->name,
            ],
            'kedudukan' => [
                'provinsi' => $cooperative->village?->district?->regency?->province?->code ?? null,
                'kabupaten' => $cooperative->village?->district?->regency?->code ?? null,
                'kecamatan' => $cooperative->village?->district?->code ?? null,
                'kelurahan' => $cooperative->village?->code ?? null,
                'alamat' => $cooperative->address,
                'rt' => null,
                'rw' => null,
                'kode_pos' => null,
            ],
        ];
    }
}
