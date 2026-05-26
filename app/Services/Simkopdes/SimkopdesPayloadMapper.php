<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;
use App\Models\SavingTransaction;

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

    /**
     * @return array<string, mixed>
     */
    public function savingTransaction(SavingTransaction $transaction): array
    {
        $transaction->loadMissing('cooperative', 'savingAccount.member');

        return [
            'koperasi' => [
                'nik' => $transaction->cooperative?->nik,
                'nama_koperasi' => $transaction->cooperative?->name,
            ],
            'transaksi_simpanan' => [
                'id' => $transaction->id,
                'jenis' => $transaction->transaction_type,
                'jumlah' => (float) $transaction->amount,
                'tanggal' => $transaction->transaction_date?->format('Y-m-d'),
                'status_konfirmasi' => $transaction->confirmation_status,
                'nomor_referensi' => $transaction->reference_number,
                'keterangan' => $transaction->description,
            ],
            'anggota' => [
                'id' => $transaction->savingAccount?->member?->id,
                'nama' => $transaction->savingAccount?->member?->full_name ?? null,
                'nik' => $transaction->savingAccount?->member?->nik ?? null,
            ],
        ];
    }
}
