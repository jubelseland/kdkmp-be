<?php

namespace App\Exports\ProgramTabungan;

use Illuminate\Support\Collection;
use App\Models\ProgramTransaction;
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

class ProgramTransactionExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithColumnWidths
{
  protected int $cooperativeId;
  protected ?string $transactionType = null;
  protected ?string $confirmationStatus = null;
  protected ?string $startDate = null;
  protected ?string $endDate = null;

  public function __construct(
    int $cooperativeId,
    ?string $transactionType = null,
    ?string $confirmationStatus = null,
    ?string $startDate = null,
    ?string $endDate = null
  ) {
    $this->cooperativeId = $cooperativeId;
    $this->transactionType = $transactionType;
    $this->confirmationStatus = $confirmationStatus;
    $this->startDate = $startDate;
    $this->endDate = $endDate;
  }

  public function collection(): Collection
  {
    $query = ProgramTransaction::with([
      'programAccount.member',
      'programAccount.programPackage.programType',
      'paymentMethod',
      'processedBy',
    ])
      ->where('cooperative_id', $this->cooperativeId)
      ->orderBy('transaction_date', 'desc')
      ->orderBy('created_at', 'desc');

    // Filter by transaction type
    if ($this->transactionType) {
      $query->where('transaction_type', $this->transactionType);
    }

    // Filter by confirmation status
    if ($this->confirmationStatus) {
      $query->where('confirmation_status', $this->confirmationStatus);
    }

    // Filter by date range (transaction_date)
    if ($this->startDate) {
      $query->whereDate('transaction_date', '>=', $this->startDate);
    }

    if ($this->endDate) {
      $query->whereDate('transaction_date', '<=', $this->endDate);
    }

    return $query->get();
  }

  public function headings(): array
  {
    return [
      'No',
      'No. Referensi',
      'No. Rekening',
      'Nama Anggota',
      'Jenis Program',
      'Paket Tabungan',
      'Tipe Transaksi',
      'Nominal',
      'Saldo Sebelum',
      'Saldo Sesudah',
      'Metode Pembayaran',
      'Status Konfirmasi',
      'Tanggal Transaksi',
      'Diproses Oleh',
      'Keterangan',
    ];
  }

  public function map($transaction): array
  {
    static $rowNumber = 0;
    $rowNumber++;

    $transactionTypeLabel = match ($transaction->transaction_type) {
      'deposit' => 'Setoran',
      'withdrawal' => 'Penarikan',
      'booking' => 'Booking',
      'refund' => 'Refund',
      default => $transaction->transaction_type,
    };

    $confirmationStatusLabel = match ($transaction->confirmation_status) {
      'pending' => 'Menunggu',
      'confirmed' => 'Disetujui',
      'rejected' => 'Ditolak',
      default => $transaction->confirmation_status,
    };

    // Format nama anggota dengan nomor anggota
    $memberName = $transaction->programAccount->member->full_name ?? '-';
    $memberNumber = $transaction->programAccount->member->member_number ?? null;
    $memberDisplay = $memberNumber ? "{$memberName} - {$memberNumber}" : $memberName;

    // Pastikan nilai uang adalah numeric
    $amount = is_numeric($transaction->amount) ? (float) $transaction->amount : 0;
    $balanceBefore = is_numeric($transaction->balance_before) ? (float) $transaction->balance_before : 0;
    $balanceAfter = is_numeric($transaction->balance_after) ? (float) $transaction->balance_after : 0;

    return [
      $rowNumber,
      $transaction->reference_number ?? '-',
      $transaction->programAccount->account_number ?? '-',
      $memberDisplay,
      $transaction->programAccount->programPackage->programType->name ?? '-',
      $transaction->programAccount->programPackage->name ?? '-',
      $transactionTypeLabel,
      $amount,
      $balanceBefore,
      $balanceAfter,
      $transaction->paymentMethod->name ?? '-',
      $confirmationStatusLabel,
      $transaction->transaction_date ? Carbon::parse($transaction->transaction_date)->format('d/m/Y H:i') : '-',
      $transaction->processedBy->name ?? '-',
      $transaction->description ?? '-',
    ];
  }

  public function columnWidths(): array
  {
    return [
      'A' => 8,   // No
      'B' => 20,  // No. Referensi
      'C' => 20,  // No. Rekening
      'D' => 30,  // Nama Anggota
      'E' => 20,  // Jenis Program
      'F' => 30,  // Paket Tabungan
      'G' => 15,  // Tipe Transaksi
      'H' => 18,  // Nominal
      'I' => 18,  // Saldo Sebelum
      'J' => 18,  // Saldo Sesudah
      'K' => 20,  // Metode Pembayaran
      'L' => 15,  // Status Konfirmasi
      'M' => 20,  // Tanggal Transaksi
      'N' => 25,  // Diproses Oleh
      'O' => 40,  // Keterangan
    ];
  }

  public function styles(Worksheet $sheet): ?array
  {
    // Header styling - Background merah dengan teks putih
    $sheet->getStyle('A1:O1')->applyFromArray([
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
        ]);

        // Center align untuk kolom No, Tipe Transaksi, Status
        $sheet->getStyle("A{$row}:A{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("G{$row}:G{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("L{$row}:L{$row}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }

      // Number format untuk kolom uang (H, I, J)
      $sheet->getStyle("H2:J{$lastRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Date format untuk kolom tanggal (M)
      $sheet->getStyle("M2:M{$lastRow}")->getNumberFormat()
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
      $sheet->setCellValue("G{$totalRow}", '');
      $sheet->setCellValue("K{$totalRow}", '');
      $sheet->setCellValue("L{$totalRow}", '');
      $sheet->setCellValue("M{$totalRow}", '');
      $sheet->setCellValue("N{$totalRow}", '');
      $sheet->setCellValue("O{$totalRow}", '');

      // Total calculations untuk kolom Nominal
      $sheet->setCellValue("H{$totalRow}", "=SUM(H2:H{$lastRow})");
      $sheet->setCellValue("I{$totalRow}", '');
      $sheet->setCellValue("J{$totalRow}", '');

      // Set alignment untuk kolom TOTAL
      $sheet->getStyle("F{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

      // Total row styling
      $sheet->getStyle("A{$totalRow}:O{$totalRow}")->applyFromArray([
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
      $sheet->getStyle("H{$totalRow}")->getNumberFormat()
        ->setFormatCode('#,##0');

      // Right align untuk kolom total
      $sheet->getStyle("H{$totalRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    return [];
  }

  public function title(): string
  {
    $typeLabel = match ($this->transactionType) {
      'deposit' => 'Setoran',
      'withdrawal' => 'Penarikan',
      'booking' => 'Booking',
      'refund' => 'Refund',
      default => 'Semua Tipe',
    };

    $statusLabel = match ($this->confirmationStatus) {
      'pending' => 'Menunggu',
      'confirmed' => 'Disetujui',
      'rejected' => 'Ditolak',
      default => 'Semua Status',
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

    return "Transaksi Tabungan - {$typeLabel} ({$statusLabel}) ({$periodLabel})";
  }
}
