<?php

namespace App\Exports;

use App\Enums\Education;
use App\Enums\Occupation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MemberTemplateDataSheet implements FromArray, WithColumnWidths, WithHeadings, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Data Anggota';
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return [
            [
                'Budi Santoso',
                'L',
                "'3201234567890001",
                "'081234567890",
                'budi.santoso@example.com',
                'password123',
                'Jakarta',
                '1990-05-15',
                '2024-01-15',
                'Jl. Merdeka No. 123, Jakarta Pusat',
                'Karyawan Swasta',
                'Sarjana (S1/D4)',
                '5000000',
                'Ani Santoso',
                "'081298765432",
            ],
            [
                'Siti Nurhaliza',
                'P',
                "'3201234567890002",
                "'082345678901",
                '',
                '',
                'Bandung',
                '1992-08-20',
                '2024-02-10',
                'Jl. Sudirman No. 456, Bandung',
                'Wiraswasta',
                'Sarjana (S1/D4)',
                '7000000',
                'Ahmad Nurhaliza',
                "'082387654321",
            ],
            [
                'Ahmad Rizki',
                'L',
                "'3201234567890003",
                "'083456789012",
                'ahmad.rizki@example.com',
                'password123',
                'Surabaya',
                '1988-12-10',
                '2024-03-05',
                'Jl. Pahlawan No. 789, Surabaya',
                'Pegawai Negeri Sipil (PNS)',
                'Magister (S2)',
                '8000000',
                'Fatimah Rizki',
                "'083476543210",
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Nama Lengkap *',
            'Jenis Kelamin *',
            'NIK *',
            'No. Telepon *',
            'Email',
            'Password',
            'Tempat Lahir',
            'Tanggal Lahir',
            'Tanggal Bergabung',
            'Alamat',
            'Pekerjaan',
            'Pendidikan',
            'Penghasilan Bulanan',
            'Nama Kontak Darurat',
            'No. Telepon Kontak Darurat',
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 25,
            'B' => 18,
            'C' => 20,
            'D' => 18,
            'E' => 30,
            'F' => 15,
            'G' => 20,
            'H' => 18,
            'I' => 18,
            'J' => 40,
            'K' => 20,
            'L' => 28,
            'M' => 20,
            'N' => 25,
            'O' => 28,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:O1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(25);

        for ($row = 2; $row <= 4; $row++) {
            $fillColor = $row % 2 === 0 ? 'F9FAFB' : 'FFFFFF';
            $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $fillColor],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E5E7EB'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
        }

        $sheet->getStyle('C:C')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('O:O')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        $this->addDropdown($sheet, 'K', 'A', count(Occupation::cases()));
        $this->addDropdown($sheet, 'L', 'B', count(Education::cases()));

        return [];
    }

    private function addDropdown(Worksheet $sheet, string $column, string $sourceColumn, int $count): void
    {
        $lastRow = $count + 1;

        $sheet->getCell("{$column}2")->getDataValidation()
            ->setType(DataValidation::TYPE_LIST)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Pilihan tidak dikenal')
            ->setError('Pilih salah satu dari daftar.')
            ->setFormula1("'".MemberTemplateOptionsSheet::TITLE."'!\${$sourceColumn}\$2:\${$sourceColumn}\${$lastRow}")
            ->setSqref("{$column}2:{$column}1000");
    }
}
