<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class MemberTemplateExport implements FromArray, WithHeadings, WithStyles, WithColumnWidths
{
  /**
   * Return sample data for template
   */
  public function array(): array
  {
    return [
      [
        'Budi Santoso',
        'L',
        "'3201234567890001", // Prefix ' agar ditampilkan sebagai text
        "'081234567890",
        'budi.santoso@example.com',
        'password123',
        'Jakarta',
        '1990-05-15',
        '2024-01-15',
        'Jl. Merdeka No. 123, Jakarta Pusat',
        'Karyawan Swasta',
        'S1',
        '5000000',
        'Ani Santoso',
        "'081298765432",
      ],
      [
        'Siti Nurhaliza',
        'P',
        "'3201234567890002",
        "'082345678901",
        'siti.nurhaliza@example.com',
        'password123',
        'Bandung',
        '1992-08-20',
        '2024-02-10',
        'Jl. Sudirman No. 456, Bandung',
        'Wiraswasta',
        'S1',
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
        'PNS',
        'S2',
        '8000000',
        'Fatimah Rizki',
        "'083476543210",
      ],
    ];
  }

  /**
   * Define column headings
   */
  public function headings(): array
  {
    return [
      'nama_lengkap',
      'jenis_kelamin',
      'nik',
      'no_telepon',
      'email',
      'password',
      'tempat_lahir',
      'tanggal_lahir',
      'tanggal_bergabung',
      'alamat',
      'pekerjaan',
      'pendidikan',
      'penghasilan_bulanan',
      'nama_kontak_darurat',
      'no_telepon_kontak_darurat',
    ];
  }

  /**
   * Define column widths
   */
  public function columnWidths(): array
  {
    return [
      'A' => 25,  // Nama Lengkap
      'B' => 20,  // Jenis Kelamin
      'C' => 20,  // NIK
      'D' => 18,  // No. Telepon
      'E' => 30,  // Email
      'F' => 15,  // Password
      'G' => 20,  // Tempat Lahir
      'H' => 18,  // Tanggal Lahir
      'I' => 18,  // Tanggal Bergabung
      'J' => 40,  // Alamat
      'K' => 20,  // Pekerjaan
      'L' => 15,  // Pendidikan
      'M' => 20,  // Penghasilan Bulanan
      'N' => 25,  // Nama Kontak Darurat
      'O' => 25,  // No. Telepon Kontak Darurat
    ];
  }

  /**
   * Apply styles to the worksheet
   */
  public function styles(Worksheet $sheet)
  {
    // Header row styling - Background merah dengan teks putih (sama seperti export)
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

    // Set row height for header
    $sheet->getRowDimension(1)->setRowHeight(25);

    // Data rows styling (sample data rows 2-4)
    for ($row = 2; $row <= 4; $row++) {
      $fillColor = $row % 2 == 0 ? 'F9FAFB' : 'FFFFFF'; // Light gray alternating (sama seperti export)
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

    // Format kolom NIK (C) dan No. Telepon (D, O) sebagai TEXT agar tidak jadi scientific notation
    $sheet->getStyle('C:C')->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
    $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
    $sheet->getStyle('O:O')->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);

    return [];
  }
}
