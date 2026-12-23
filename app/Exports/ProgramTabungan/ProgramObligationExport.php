<?php

namespace App\Exports\ProgramTabungan;

use Illuminate\Support\Collection;
use App\Models\ProgramObligation;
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

class ProgramObligationExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths
{
  protected int $cooperativeId;
  protected ?string $status = null;
  protected ?string $startDate = null;
  protected ?string $endDate = null;

  public function __construct(int $cooperativeId, ?string $status = null, ?string $startDate = null, ?string $endDate = null)
  {
    $this->cooperativeId = $cooperativeId;
    $this->status = $status;
    $this->startDate = $startDate;
    $this->endDate = $endDate;
  }

  public function collection(): Collection
  {
    $query = ProgramObligation::with([
      'programAccount.member',
      'programAccount.programPackage',
    ])
      ->where('cooperative_id', $this->cooperativeId)
      ->orderBy('due_date', 'asc')
      ->orderBy('installment_number', 'asc');

    // Filter by status
    if ($this->status) {
      $query->where('status', $this->status);
    }

    // Filter by date range (due_date)
    if ($this->startDate) {
      $query->whereDate('due_date', '>=', $this->startDate);
    }

    if ($this->endDate) {
      $query->whereDate('due_date', '<=', $this->endDate);
    }

    return $query->get();
  }

  public function headings(): array
  {
    return [
      'No',
      'Nomor Rekening',
      'Nama Anggota',
      'Paket Tabungan',
      'Angsuran ke-',
      'Periode',
      'Jumlah Tagihan',
      'Sudah Dibayar',
      'Sisa Tagihan',
      'Jatuh Tempo',
      'Status',
      'Tanggal Lunas',
    ];
  }

  public function map($obligation): array
  {
    static $rowNumber = 0;
    $rowNumber++;

    $statusLabel = match ($obligation->status) {
      'pending' => 'Belum Dibayar',
      'paid' => 'Lunas',
      'overdue' => 'Terlambat',
      default => $obligation->status,
    };

    // Pastikan nilai uang adalah numeric untuk perhitungan total
    $obligatedAmount = is_numeric($obligation->obligated_amount) ? (float) $obligation->obligated_amount : 0;
    $paidAmount = is_numeric($obligation->paid_amount) ? (float) $obligation->paid_amount : 0;
    $remainingAmount = is_numeric($obligation->remaining_amount) ? (float) $obligation->remaining_amount : 0;

    // Format nama anggota dengan nomor anggota
    $memberName = $obligation->programAccount->member->full_name ?? '-';
    $memberNumber = $obligation->programAccount->member->member_number ?? null;
    $memberDisplay = $memberNumber ? "{$memberName} - {$memberNumber}" : $memberName;

    return [
      $rowNumber,
      $obligation->programAccount->account_number ?? '-',
      $memberDisplay,
      $obligation->programAccount->programPackage->name ?? '-',
      $obligation->installment_number,
      $obligation->period_label,
      $obligatedAmount,
      $paidAmount,
      $remainingAmount,
      $obligation->due_date ? Carbon::parse($obligation->due_date)->format('d/m/Y') : '-',
      $statusLabel,
      $obligation->paid_off_date ? Carbon::parse($obligation->paid_off_date)->format('d/m/Y') : '-',
    ];
  }

  public function columnWidths(): array
  {
    return [
      'A' => 8,   // No
      'B' => 20,  // Nomor Rekening
      'C' => 30,  // Nama Anggota
      'D' => 30,  // Paket Tabungan
      'E' => 15,  // Angsuran ke-
      'F' => 20,  // Periode
      'G' => 18,  // Jumlah Tagihan
      'H' => 18,  // Sudah Dibayar
      'I' => 18,  // Sisa Tagihan
      'J' => 15,  // Jatuh Tempo
      'K' => 15,  // Status
      'L' => 15,  // Tanggal Lunas
    ];
  }

  public function styles(Worksheet $sheet): ?array
  {
    // Header styling - Background merah dengan teks putih
    $sheet->getStyle('A1:L1')->applyFromArray([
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
        $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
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

        // Center align untuk kolom No, Angsuran, Status
        $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("E{$row}:E{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("K{$row}:K{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }

      // Number format untuk kolom uang (G, H, I)
      $sheet->getStyle("G2:I{$lastRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Date format untuk kolom tanggal (J, L)
      $sheet->getStyle("J2:J{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy');
      $sheet->getStyle("L2:L{$lastRow}")->getNumberFormat()
        ->setFormatCode('dd/mm/yyyy');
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
      $sheet->setCellValue("J{$totalRow}", '');
      $sheet->setCellValue("K{$totalRow}", '');
      $sheet->setCellValue("L{$totalRow}", '');

      // Total calculations menggunakan formula SUM
      // Pastikan range mencakup semua data rows (row 2 sampai lastRow)
      $sheet->setCellValue("G{$totalRow}", "=SUM(G2:G{$lastRow})");
      $sheet->setCellValue("H{$totalRow}", "=SUM(H2:H{$lastRow})");
      $sheet->setCellValue("I{$totalRow}", "=SUM(I2:I{$lastRow})");

      // Set alignment untuk kolom TOTAL
      $sheet->getStyle("F{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

      // Total row styling
      $sheet->getStyle("A{$totalRow}:L{$totalRow}")->applyFromArray([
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

      // Number format untuk total (kolom G, H, I)
      $sheet->getStyle("G{$totalRow}:I{$totalRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Right align untuk kolom total
      $sheet->getStyle("G{$totalRow}:I{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    return [];
  }

  public function title(): string
  {
    $statusLabel = match ($this->status) {
      'pending' => 'Belum Dibayar',
      'paid' => 'Lunas',
      'overdue' => 'Terlambat',
      default => 'Semua',
    };

    $periodLabel = 'Semua Periode';
    if ($this->startDate && $this->endDate) {
      $start = Carbon::parse($this->startDate)->format('d/m/Y');
      $end = Carbon::parse($this->endDate)->format('d/m/Y');
      $periodLabel = "{$start} - {$end}";
    } elseif ($this->startDate) {
      $start = Carbon::parse($this->startDate)->format('d/m/Y');
      $periodLabel = "Dari {$start}";
    } elseif ($this->endDate) {
      $end = Carbon::parse($this->endDate)->format('d/m/Y');
      $periodLabel = "Sampai {$end}";
    }

    return "Jadwal Tagihan - {$statusLabel} ({$periodLabel})";
  }
}
