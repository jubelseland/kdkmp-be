<?php

namespace App\Exports;

use App\Enums\Education;
use App\Enums\Occupation;
use App\Exports\Concerns\FormatsExcelIdentifier;
use App\Models\Member;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MemberExport implements FromCollection, WithColumnWidths, WithCustomStartCell, WithCustomValueBinder, WithHeadings, WithMapping, WithStyles, WithTitle
{
    use FormatsExcelIdentifier;

    /**
     * @return array<int, string>
     */
    protected function textColumns(): array
    {
        return ['D', 'I', 'O'];
    }

    protected Builder|Collection|null $query;

    public function __construct(Builder|Collection|null $query = null)
    {
        if ($query instanceof Builder) {
            $this->query = $query->with('user')->orderBy('full_name');
        } elseif ($query instanceof Collection) {
            $this->query = $query;
        } else {
            $this->query = Member::with('user')->orderBy('full_name');
        }
    }

    public function startCell(): string
    {
        return 'A5'; // Start data from row 5 (after header rows)
    }

    public function collection(): Collection
    {
        if ($this->query instanceof Builder) {
            return $this->query->get();
        }

        return $this->query ?? collect();
    }

    public function headings(): array
    {
        return [
            'No',
            'Nomor Anggota',
            'Nama Lengkap',
            'NIK',
            'Tempat Lahir',
            'Tanggal Lahir',
            'Jenis Kelamin',
            'Alamat',
            'No. Telepon',
            'Email',
            'Pekerjaan',
            'Pendidikan',
            'Penghasilan Bulanan',
            'Nama Kontak Darurat',
            'No. Telepon Kontak Darurat',
            'Status Keanggotaan',
            'Tanggal Bergabung',
            'Tanggal Keluar',
        ];
    }

    public function map($member): array
    {
        static $rowNumber = 0;
        $rowNumber++;

        return [
            $rowNumber,
            $member->member_number ?? '',
            $member->full_name ?? '',
            $this->asExcelText($member->nik),
            $member->birth_place ?? '',
            $member->birth_date ? Carbon::parse($member->birth_date)->format('d/m/Y') : '',
            $this->getGenderLabel($member->gender ?? ''),
            $member->address ?? '',
            $this->asExcelText($member->phone),
            $member->user?->email ?? '',
            Occupation::labelFor($member->occupation) ?? '',
            Education::labelFor($member->education) ?? '',
            $member->monthly_income ? number_format($member->monthly_income, 0, ',', '.') : '',
            $member->emergency_contact_name ?? '',
            $this->asExcelText($member->emergency_contact_phone),
            $this->getMembershipStatusLabel($member->membership_status ?? ''),
            $member->join_date ? Carbon::parse($member->join_date)->format('d/m/Y') : '',
            $member->resign_date ? Carbon::parse($member->resign_date)->format('d/m/Y') : '',
        ];
    }

    protected function getGenderLabel(string $gender): string
    {
        return match ($gender) {
            'male' => 'Laki-laki',
            'female' => 'Perempuan',
            default => $gender,
        };
    }

    protected function getMembershipStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Persetujuan',
            'active' => 'Aktif',
            'inactive' => 'Tidak Aktif',
            'suspended' => 'Ditangguhkan',
            'resigned' => 'Keluar',
            default => $status,
        };
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,   // No
            'B' => 18,  // Nomor Anggota
            'C' => 30,  // Nama Lengkap
            'D' => 18,  // NIK
            'E' => 20,  // Tempat Lahir
            'F' => 15,  // Tanggal Lahir
            'G' => 15,  // Jenis Kelamin
            'H' => 40,  // Alamat
            'I' => 18,  // No. Telepon
            'J' => 30,  // Email
            'K' => 20,  // Pekerjaan
            'L' => 15,  // Pendidikan
            'M' => 20,  // Penghasilan Bulanan
            'N' => 25,  // Nama Kontak Darurat
            'O' => 20,  // No. Telepon Kontak Darurat
            'P' => 20,  // Status Keanggotaan
            'Q' => 18,  // Tanggal Bergabung
            'R' => 18,  // Tanggal Keluar
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        // Get cooperative name
        $cooperativeName = Filament::getTenant()?->name ?? 'Koperasi';

        // Format period
        $exportDate = 'Tanggal Export: '.Carbon::now()->format('d F Y H:i:s');

        // Add header rows
        // Row 1: Title "DATA ANGGOTA"
        $sheet->setCellValue('A1', 'DATA ANGGOTA');
        $sheet->mergeCells('A1:R1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Row 2: Cooperative name
        $sheet->setCellValue('A2', $cooperativeName);
        $sheet->mergeCells('A2:R2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(25);

        // Row 3: Export date
        $sheet->setCellValue('A3', $exportDate);
        $sheet->mergeCells('A3:R3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => [
                'size' => 12,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(20);

        // Row 4: Empty (spacing)
        $sheet->getRowDimension(4)->setRowHeight(10);

        // Row 5: Column headers - Background merah dengan teks putih
        $sheet->getStyle('A5:R5')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 12,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'], // Red-600 (sesuai tema aplikasi)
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

        // Set row height untuk header
        $sheet->getRowDimension(5)->setRowHeight(25);

        // Data rows styling (starting from row 6)
        $dataStartRow = 6;
        $allMembers = $this->collection();
        $lastRow = $allMembers->count() + 5; // +5 because data starts at row 5

        if ($lastRow >= $dataStartRow) {
            // Alternating row colors
            for ($row = $dataStartRow; $row <= $lastRow; $row++) {
                $fillColor = $row % 2 == 0 ? 'F9FAFB' : 'FFFFFF';
                $sheet->getStyle("A{$row}:R{$row}")->applyFromArray([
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
                ]);

                // Center align untuk kolom No
                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // Left align untuk kolom teks
                $sheet->getStyle("B{$row}:R{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
        }

        // Total row (menampilkan jumlah data)
        if ($lastRow >= $dataStartRow) {
            $totalRow = $lastRow + 1;

            // Set empty cells
            $sheet->setCellValue("A{$totalRow}", '');
            $sheet->setCellValue("B{$totalRow}", '');
            $sheet->setCellValue("C{$totalRow}", 'Total: '.$allMembers->count().' Anggota');
            $sheet->mergeCells("C{$totalRow}:R{$totalRow}");

            // Set alignment untuk kolom TOTAL
            $sheet->getStyle("C{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Total row styling
            $sheet->getStyle("A{$totalRow}:R{$totalRow}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'size' => 11,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
                'borders' => [
                    'top' => [
                        'borderStyle' => Border::BORDER_DOUBLE,
                        'color' => ['rgb' => '000000'],
                    ],
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }

        $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('I:I')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('O:O')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        return [];
    }

    public function title(): string
    {
        return 'Data Anggota';
    }
}
