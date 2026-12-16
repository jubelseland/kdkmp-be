<?php

namespace App\Exports\ProgramTabungan;

use Illuminate\Support\Collection;
use App\Models\ProgramAccount;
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

class ProgramAccountExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths
{
  protected int $cooperativeId;
  protected ?string $status = null;
  protected ?int $programPackageId = null;

  public function __construct(int $cooperativeId, ?string $status = null, ?int $programPackageId = null)
  {
    $this->cooperativeId = $cooperativeId;
    $this->status = $status;
    $this->programPackageId = $programPackageId;
  }

  public function collection(): Collection
  {
    $query = ProgramAccount::with([
      'member',
      'programPackage.programType',
      'programPackageVariant',
    ])
      ->where('cooperative_id', $this->cooperativeId)
      ->orderBy('created_at', 'desc');

    // Filter by status
    if ($this->status) {
      $query->where('status', $this->status);
    }

    // Filter by program package
    if ($this->programPackageId) {
      $query->where('program_package_id', $this->programPackageId);
    }

    return $query->get();
  }

  public function headings(): array
  {
    return [
      'No',
      'No. Rekening',
      'Nama Anggota',
      'Jenis Program',
      'Paket Tabungan',
      'Varian',
      'Target',
      'Saldo',
      'Progress (%)',
      'Sisa Target',
      'Tenor (Bulan)',
      'Setoran/Bulan',
      'Tanggal Mulai',
      'Tanggal Selesai',
      'Status',
      'No. Booking',
      'Tanggal Dibuat',
    ];
  }

  public function map($account): array
  {
    static $rowNumber = 0;
    $rowNumber++;

    $statusLabel = match ($account->status) {
      'saving' => 'Sedang Menabung',
      'target_reached' => 'Target Tercapai',
      'booking_requested' => 'Booking Dipesan',
      'booking_processed' => 'Booking Diproses',
      'booking_completed' => 'Booking Selesai',
      'cancelled' => 'Dibatalkan',
      default => $account->status,
    };

    // Format nama anggota dengan nomor anggota
    $memberName = $account->member->full_name ?? '-';
    $memberNumber = $account->member->member_number ?? null;
    $memberDisplay = $memberNumber ? "{$memberName} - {$memberNumber}" : $memberName;

    // Pastikan nilai uang adalah numeric
    $targetAmount = is_numeric($account->target_amount) ? (float) $account->target_amount : 0;
    $balance = is_numeric($account->balance) ? (float) $account->balance : 0;
    $monthlyDeposit = is_numeric($account->monthly_deposit) ? (float) $account->monthly_deposit : 0;
    $remainingAmount = max(0, $targetAmount - $balance);
    $progressPercentage = $targetAmount > 0 ? min(100, ($balance / $targetAmount) * 100) : 0;

    return [
      $rowNumber,
      $account->account_number ?? '-',
      $memberDisplay,
      $account->programPackage->programType->name ?? '-',
      $account->programPackage->name ?? '-',
      $account->programPackageVariant->name ?? '-',
      $targetAmount,
      $balance,
      round($progressPercentage, 2),
      $remainingAmount,
      $account->tenor_months ?? 0,
      $monthlyDeposit,
      $account->start_date ? Carbon::parse($account->start_date)->format('d/m/Y') : '-',
      $account->end_date ? Carbon::parse($account->end_date)->format('d/m/Y') : '-',
      $statusLabel,
      $account->booking_number ?? '-',
      $account->created_at ? Carbon::parse($account->created_at)->format('d/m/Y H:i') : '-',
    ];
  }

  public function columnWidths(): array
  {
    return [
      'A' => 8,   // No
      'B' => 20,  // No. Rekening
      'C' => 30,  // Nama Anggota
      'D' => 20,  // Jenis Program
      'E' => 30,  // Paket Tabungan
      'F' => 20,  // Varian
      'G' => 18,  // Target
      'H' => 18,  // Saldo
      'I' => 12,  // Progress (%)
      'J' => 18,  // Sisa Target
      'K' => 12,  // Tenor (Bulan)
      'L' => 18,  // Setoran/Bulan
      'M' => 15,  // Tanggal Mulai
      'N' => 15,  // Tanggal Selesai
      'O' => 20,  // Status
      'P' => 20,  // No. Booking
      'Q' => 20,  // Tanggal Dibuat
    ];
  }

  public function styles(Worksheet $sheet): ?array
  {
    // Header styling - Background merah dengan teks putih
    $sheet->getStyle('A1:Q1')->applyFromArray([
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
        $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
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

        // Center align untuk kolom No, Tenor, Progress
        $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("I{$row}:I{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("K{$row}:K{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }

      // Number format untuk kolom uang (G, H, J, L)
      $sheet->getStyle("G2:L{$lastRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Number format untuk kolom Progress (I)
      $sheet->getStyle("I2:I{$lastRow}")->getNumberFormat()
        ->setFormatCode('#,##0.00');

      // Date format untuk kolom tanggal (M, N, Q)
      $sheet->getStyle("M2:N{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy');
      $sheet->getStyle("Q2:Q{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy hh:mm');
    }

    // Total row (jika ada data)
    if ($lastRow > 1) {
      $totalRow = $lastRow + 1;

      // Set empty cells
      $sheet->setCellValue("A{$totalRow}", '');
      $sheet->setCellValue("B{$totalRow}", '');
      $sheet->setCellValue("C{$totalRow}", '');
      $sheet->setCellValue("D{$totalRow}", '');
      $sheet->setCellValue("E{$totalRow}", '');
      $sheet->setCellValue("F{$totalRow}", 'TOTAL');
      $sheet->setCellValue("I{$totalRow}", '');
      $sheet->setCellValue("J{$totalRow}", '');
      $sheet->setCellValue("K{$totalRow}", '');
      $sheet->setCellValue("M{$totalRow}", '');
      $sheet->setCellValue("N{$totalRow}", '');
      $sheet->setCellValue("O{$totalRow}", '');
      $sheet->setCellValue("P{$totalRow}", '');
      $sheet->setCellValue("Q{$totalRow}", '');

      // Total calculations untuk kolom Target, Saldo, Sisa Target, Setoran/Bulan
      $sheet->setCellValue("G{$totalRow}", "=SUM(G2:G{$lastRow})");
      $sheet->setCellValue("H{$totalRow}", "=SUM(H2:H{$lastRow})");
      $sheet->setCellValue("J{$totalRow}", "=SUM(J2:J{$lastRow})");
      $sheet->setCellValue("L{$totalRow}", "=SUM(L2:L{$lastRow})");

      // Set alignment untuk kolom TOTAL
      $sheet->getStyle("F{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

      // Total row styling
      $sheet->getStyle("A{$totalRow}:Q{$totalRow}")->applyFromArray([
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

      // Number format untuk total
      $sheet->getStyle("G{$totalRow}:H{$totalRow}")->getNumberFormat()
        ->setFormatCode('#,##0');
      $sheet->getStyle("J{$totalRow}:J{$totalRow}")->getNumberFormat()
        ->setFormatCode('#,##0');
      $sheet->getStyle("L{$totalRow}:L{$totalRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Right align untuk kolom total
      $sheet->getStyle("G{$totalRow}:H{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
      $sheet->getStyle("J{$totalRow}:J{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
      $sheet->getStyle("L{$totalRow}:L{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    return [];
  }

  public function title(): string
  {
    $statusLabel = match ($this->status) {
      'saving' => 'Sedang Menabung',
      'target_reached' => 'Target Tercapai',
      'booking_requested' => 'Booking Dipesan',
      'booking_processed' => 'Booking Diproses',
      'booking_completed' => 'Booking Selesai',
      'cancelled' => 'Dibatalkan',
      default => 'Semua Status',
    };

    return "Rekening Tabungan - {$statusLabel}";
  }
}
