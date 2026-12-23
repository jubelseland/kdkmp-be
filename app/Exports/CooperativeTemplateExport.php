<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CooperativeTemplateExport implements Export, WithMultipleSheets
{
    /**
     * @return array<int, CooperativeTemplateDataSheet|TemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new CooperativeTemplateDataSheet,
            new TemplateGuideSheet(
                ['Isi lembar "Data Koperasi", satu baris per koperasi.', 'Lembar isian dibiarkan kosong; lihat contoh di bagian bawah.'],
                [
                    ['nama_koperasi', 'Ya', 'Koperasi Maju Bersama', 'Nama resmi koperasi'],
                    ['nik', 'Tidak', '3201234567890123', 'Nomor induk koperasi; dipakai untuk mengenali data yang sudah ada'],
                    ['nomor_badan_hukum', 'Tidak', '1234/BH/2024', 'Dipakai bila nik kosong'],
                    ['desa_kelurahan', 'Tidak', 'Kosambi', 'Nama atau kode desa/kelurahan'],
                    ['alamat', 'Tidak', 'Jl. Raya Kosambi No. 123', 'Alamat lengkap'],
                    ['no_telepon', 'Tidak', '081234567890', 'Angka saja'],
                    ['email', 'Tidak', 'info@koperasi.example', 'Alamat email yang sah'],
                    ['tanggal_berdiri', 'Tidak', '2024-01-15', 'Format YYYY-MM-DD'],
                ],
                ['File' => '.xls / .xlsx'],
                [
                    ['Koperasi Serba Usaha Sejahtera', '3201234567890123', '1234/BH/2024', 'Kosambi', 'Jl. Raya Kosambi No. 123', '02112345678', 'info@koperasi.example', '2024-01-15'],
                    ['Koperasi Maju Bersama', '3201234567890456', '5678/BH/2024', '3201232001', 'Jl. Sudirman No. 10', '081234567890', 'kontak@koperasi.example', '2023-12-01'],
                ],
            ),
        ];
    }
}
