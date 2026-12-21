<?php

namespace App\Exports;

use App\Models\ShuPeriod;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ShuMigrationContributionGuideSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    public function __construct(private readonly ShuPeriod $period) {}

    public function title(): string
    {
        return 'Petunjuk';
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        $range = $this->period->period_start_date->format('d/m/Y').' sampai '.$this->period->period_end_date->format('d/m/Y');

        return [
            ["Isi lembar \"Jasa Usaha\" dengan total per anggota selama {$range}."],
            ['Hanya untuk transaksi yang dicatat di luar aplikasi. Yang sudah tercatat di aplikasi jangan diisi lagi, karena akan terhitung dua kali.'],
            [''],
            ['Kolom', 'Diisi?', 'Contoh', 'Catatan'],
            ['no_anggota', 'Sudah terisi', 'A-001', 'Jangan diubah; dipakai untuk mengenali anggota'],
            ['nik', 'Sudah terisi', '3201234567890001', 'Dipakai bila no_anggota kosong'],
            ['nama', 'Sudah terisi', 'Budi Santoso', 'Hanya keterangan, tidak diimpor'],
            ['total_belanja', 'Ya', '2500000', 'Total belanja anggota di unit usaha koperasi, dalam rupiah'],
            ['jasa_pinjaman', 'Ya', '150000', 'Jasa/bunga pinjaman yang sudah dibayar anggota; pokok pinjaman tidak termasuk'],
            [''],
            ['Kosong', '', '', 'Kedua kolom kosong: data anggota itu tidak diubah.'],
            ['Angka 0', '', '', 'Kedua kolom 0: angka yang pernah diimpor dihapus.'],
            ['Unggah ulang', '', '', 'Mengganti angka lama anggota itu, bukan menambah. Isi kedua kolomnya lengkap.'],
            ['File', '', '', '.xls / .xlsx, maksimal 5 MB'],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 20, 'B' => 16, 'C' => 22, 'D' => 80];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:D2')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
        ]);

        $sheet->getStyle('A4:D4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->getStyle('A5:A14')->getFont()->setBold(true);
        $sheet->getStyle('D5:D14')->getAlignment()->setWrapText(true);

        return [];
    }
}
