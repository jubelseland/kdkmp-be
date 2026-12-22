<?php

namespace App\Exports;

use App\Models\Cooperative;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SavingOpeningBalanceTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly Cooperative $cooperative) {}

    /**
     * @return array<int, SavingOpeningBalanceDataSheet|TemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new SavingOpeningBalanceDataSheet($this->cooperative),
            $this->guide(),
        ];
    }

    private function guide(): TemplateGuideSheet
    {
        return new TemplateGuideSheet(
            [
                'Isi lembar "Saldo Awal" dengan saldo simpanan tiap anggota pada akhir tanggal cut-off.',
                'Cocokkan total tiap jenis simpanan dengan akun simpanan pada jurnal Saldo Awal.',
            ],
            [
                ['no_anggota', 'Sudah terisi', 'A-001', 'Jangan diubah; dipakai untuk mengenali anggota'],
                ['nama', 'Sudah terisi', 'Budi Santoso', 'Hanya keterangan, tidak diimpor'],
                ['simpanan_pokok', 'Bila ada', '100000', 'Simpanan pokok yang sudah dibayar; tidak ditagih lagi'],
                ['simpanan_wajib', 'Bila ada', '600000', 'Total simpanan wajib yang terkumpul'],
                ['simpanan_sukarela', 'Bila ada', '250000', 'Saldo simpanan sukarela'],
            ],
            [
                'Kosong / 0' => 'Jenis simpanan itu dilewati.',
                'Unggah ulang' => 'Saldo yang sudah pernah diimpor ditolak, tidak diganti.',
                'File' => '.xls / .xlsx, maksimal 5 MB',
            ],
            [
                ['A-001', 'Budi Santoso', '100000', '600000', '250000'],
                ['A-002', 'Siti Aminah', '100000', '450000', ''],
            ],
        );
    }
}
