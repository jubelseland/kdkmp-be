<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MemberTemplateGuideSheet implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Petunjuk';
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [
            ['Kolom bertanda * wajib diisi. Hapus baris contoh (baris 2–4) sebelum mengunggah — jika tidak, NIK contoh bisa bentrok (duplikat).'],
            ['Baris kosong di bawah data akan diabaikan otomatis oleh sistem.'],
            [''],
            ['Kolom', 'Wajib?', 'Format / Contoh', 'Catatan'],
            ['Nama Lengkap *', 'Ya', 'Budi Santoso', 'Nama sesuai identitas'],
            ['Jenis Kelamin *', 'Ya', 'L atau P', 'Juga diterima: Laki-laki, Perempuan, male, female'],
            ['NIK *', 'Ya', '3201234567890001', '16 digit angka, unik per koperasi. Awali dengan tanda \' di Excel agar tidak berubah format'],
            ['No. Telepon *', 'Ya', '081234567890', 'Angka saja; jika diawali 8 akan ditambah 0 di depan'],
            ['Email', 'Tidak', 'budi@example.com', 'Kosongkan untuk dibuat otomatis: namatanpaspaasi@kdkmp.co.id'],
            ['Password', 'Tidak', 'password123', 'Minimal 6 karakter. Kosong = sandi acak; anggota membuat sandi lewat lupa kata sandi'],
            ['Tempat Lahir', 'Tidak', 'Jakarta', ''],
            ['Tanggal Lahir', 'Tidak', '1990-05-15', 'Format YYYY-MM-DD'],
            ['Tanggal Bergabung', 'Tidak', '2024-01-15', 'Format tanggal Excel (YYYY-MM-DD) — serial number Excel didukung'],
            ['Alamat', 'Tidak', 'Jl. Merdeka No. 123', ''],
            ['Pekerjaan', 'Tidak', 'Karyawan Swasta', 'Pilih dari dropdown; daftar lengkap di sheet Pilihan'],
            ['Pendidikan', 'Tidak', 'Sarjana (S1/D4)', 'Pilih dari dropdown; daftar lengkap di sheet Pilihan'],
            ['Penghasilan Bulanan', 'Tidak', '5000000', 'Angka tanpa pemisah ribuan'],
            ['Nama Kontak Darurat', 'Tidak', 'Ani Santoso', ''],
            ['No. Telepon Kontak Darurat', 'Tidak', '081298765432', 'Opsional'],
            [''],
            ['Setelah import', '', '', 'Semua anggota berstatus Pending. Setujui lewat menu Data Anggota → tab menunggu persetujuan.'],
            ['Ubah email/password', '', '', 'Admin dapat mengubahnya lewat Data Anggota → Edit → tab Data Akun'],
            ['NIK duplikat', '', '', 'Baris tersebut gagal; baris lain tetap diproses'],
            ['File upload', '', '', 'Format .xls / .xlsx, maksimal 5 MB. Isi sheet "Data Anggota" saja'],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 32,
            'B' => 10,
            'C' => 36,
            'D' => 48,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FEF3C7'],
            ],
        ]);

        $sheet->getStyle('A3:D3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DC2626'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->getStyle('A4:A17')->applyFromArray([
            'font' => ['bold' => true],
        ]);

        $sheet->getStyle('B4:B17')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        return [];
    }
}
