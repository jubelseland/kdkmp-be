<?php

namespace App\Exports;

use App\Models\ShuPeriod;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ShuMigrationContributionTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly ShuPeriod $period) {}

    /**
     * @return array<int, ShuMigrationContributionDataSheet|TemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new ShuMigrationContributionDataSheet($this->period),
            $this->guide(),
        ];
    }

    private function guide(): TemplateGuideSheet
    {
        $range = $this->period->period_start_date->format('d/m/Y').' sampai '.$this->period->period_end_date->format('d/m/Y');

        return new TemplateGuideSheet(
            [
                "Isi lembar \"Jasa Usaha\" dengan total per anggota selama {$range}.",
                'Hanya untuk transaksi yang dicatat di luar aplikasi. Yang sudah tercatat di aplikasi jangan diisi lagi, karena akan terhitung dua kali.',
            ],
            [
                ['no_anggota', 'Sudah terisi', 'A-001', 'Jangan diubah; dipakai untuk mengenali anggota'],
                ['nama', 'Sudah terisi', 'Budi Santoso', 'Hanya keterangan, tidak diimpor'],
                ['total_belanja', 'Ya', '2500000', 'Total belanja anggota di unit usaha koperasi, dalam rupiah'],
                ['jasa_pinjaman', 'Ya', '150000', 'Jasa/bunga pinjaman yang sudah dibayar anggota; pokok pinjaman tidak termasuk'],
            ],
            [
                'Kosong' => 'Kedua kolom kosong: data anggota itu tidak diubah.',
                'Angka 0' => 'Kedua kolom 0: angka yang pernah diimpor dihapus.',
                'Unggah ulang' => 'Mengganti angka lama anggota itu, bukan menambah. Isi kedua kolomnya lengkap.',
                'File' => '.xls / .xlsx, maksimal 5 MB',
            ],
            [
                ['A-001', 'Budi Santoso', '2500000', '150000'],
                ['A-002', 'Siti Aminah', '1200000', '0'],
            ],
        );
    }
}
