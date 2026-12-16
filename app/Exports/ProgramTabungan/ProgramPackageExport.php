<?php

namespace App\Exports\ProgramTabungan;

use Illuminate\Support\Collection;
use App\Models\ProgramPackage;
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

class ProgramPackageExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths
{
  protected int $cooperativeId;

  public function __construct(int $cooperativeId)
  {
    $this->cooperativeId = $cooperativeId;
  }

  public function collection(): Collection
  {
    return ProgramPackage::with([
      'programType',
      'partner',
      'variants',
    ])
      ->where('cooperative_id', $this->cooperativeId)
      ->orderBy('name', 'asc')
      ->get();
  }

  public function headings(): array
  {
    return [
      'No',
      'Nama Paket',
      'Jenis Program',
      'Mitra',
      'Harga',
      'Jumlah Varian',
      'Deskripsi',
      'Status',
      'Tanggal Dibuat',
    ];
  }

  public function map($package): array
  {
    static $rowNumber = 0;
    $rowNumber++;

    $statusLabel = $package->is_active ? 'Aktif' : 'Tidak Aktif';
    $price = is_numeric($package->price) ? (float) $package->price : 0;
    $variantsCount = $package->variants->count();

    return [
      $rowNumber,
      $package->name ?? '-',
      $package->programType->name ?? '-',
      $package->partner->name ?? '-',
      $price,
      $variantsCount,
      $package->description ? strip_tags($package->description) : '-',
      $statusLabel,
      $package->created_at ? Carbon::parse($package->created_at)->format('d/m/Y H:i') : '-',
    ];
  }

  public function columnWidths(): array
  {
    return [
      'A' => 8,   // No
      'B' => 40,  // Nama Paket
      'C' => 20,  // Jenis Program
      'D' => 30,  // Mitra
      'E' => 18,  // Harga
      'F' => 15,  // Jumlah Varian
      'G' => 50,  // Deskripsi
      'H' => 12,  // Status
      'I' => 20,  // Tanggal Dibuat
    ];
  }

  public function styles(Worksheet $sheet): ?array
  {
    // Header styling - Background merah dengan teks putih
    $sheet->getStyle('A1:I1')->applyFromArray([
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
        $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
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

        // Center align untuk kolom No, Jumlah Varian, Status
        $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("F{$row}:F{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("H{$row}:H{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }

      // Number format untuk kolom Harga (E)
      $sheet->getStyle("E2:E{$lastRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Date format untuk kolom tanggal (I)
      $sheet->getStyle("I2:I{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy hh:mm');
    }

    return [];
  }

  public function title(): string
  {
    return 'Daftar Paket Tabungan';
  }
}
