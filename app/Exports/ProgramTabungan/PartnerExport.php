<?php

namespace App\Exports\ProgramTabungan;

use Illuminate\Support\Collection;
use App\Models\Partner;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Illuminate\Support\Carbon;

class PartnerExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths
{
  protected int $cooperativeId;

  public function __construct(int $cooperativeId)
  {
    $this->cooperativeId = $cooperativeId;
  }

  public function collection(): Collection
  {
    return Partner::with([
      'programType',
    ])
      ->where('cooperative_id', $this->cooperativeId)
      ->orderBy('name', 'asc')
      ->get();
  }

  public function headings(): array
  {
    return [
      'No',
      'Nama Mitra',
      'Jenis Program',
      'No. Lisensi',
      'No. SK',
      'Nama Kontak',
      'Telepon',
      'Email',
      'Alamat',
      'Website',
      'Deskripsi',
      'Status',
      'Tanggal Dibuat',
    ];
  }

  public function map($partner): array
  {
    static $rowNumber = 0;
    $rowNumber++;

    $statusLabel = $partner->is_active ? 'Aktif' : 'Tidak Aktif';

    return [
      $rowNumber,
      $partner->name ?? '-',
      $partner->programType->name ?? '-',
      $partner->license_number ?? '-',
      $partner->sk_number ?? '-',
      $partner->contact_person ?? '-',
      $partner->phone ?? '-',
      $partner->email ?? '-',
      $partner->address ?? '-',
      $partner->website ?? '-',
      $partner->description ? strip_tags($partner->description) : '-',
      $statusLabel,
      $partner->created_at ? Carbon::parse($partner->created_at)->format('d/m/Y H:i') : '-',
    ];
  }

  public function columnWidths(): array
  {
    return [
      'A' => 8,   // No
      'B' => 30,  // Nama Mitra
      'C' => 20,  // Jenis Program
      'D' => 20,  // No. Lisensi
      'E' => 20,  // No. SK
      'F' => 25,  // Nama Kontak
      'G' => 18,  // Telepon
      'H' => 30,  // Email
      'I' => 40,  // Alamat
      'J' => 30,  // Website
      'K' => 50,  // Deskripsi
      'L' => 12,  // Status
      'M' => 20,  // Tanggal Dibuat
    ];
  }

  public function styles(Worksheet $sheet): ?array
  {
    // Header styling - Background merah dengan teks putih
    $sheet->getStyle('A1:M1')->applyFromArray([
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
    $sheet->getRowDimension(1)->setRowHeight(25);

    // Data rows styling
    $lastRow = $this->collection()->count() + 1;
    if ($lastRow > 1) {
      // Alternating row colors
      for ($row = 2; $row <= $lastRow; $row++) {
        $fillColor = $row % 2 == 0 ? 'F9FAFB' : 'FFFFFF';
        $sheet->getStyle("A{$row}:M{$row}")->applyFromArray([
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

        // Center align untuk kolom No, Status
        $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("L{$row}:L{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }

      // Date format untuk kolom tanggal (M)
      $sheet->getStyle("M2:M{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy hh:mm');
    }

    return [];
  }

  public function title(): string
  {
    return 'Daftar Mitra';
  }
}
