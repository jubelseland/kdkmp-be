<?php

namespace App\Exports;

use App\Models\Cooperative;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MemberTemplateExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly ?Cooperative $cooperative = null) {}

    /**
     * @return array<int, MemberTemplateDataSheet|TemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new MemberTemplateDataSheet($this->cooperative),
            $this->guide(),
        ];
    }

    private function guide(): TemplateGuideSheet
    {
        return new TemplateGuideSheet(
            [
                'Isi lembar "Data Anggota". Kolom bertanda * wajib diisi. Anggota yang sudah tercatat sudah terisi; lengkapi atau biarkan apa adanya.',
                'Baris dicocokkan lewat NIK: NIK yang sudah ada diperbarui, NIK baru ditambahkan.',
            ],
            [
                ['Nama Lengkap *', 'Ya', 'Budi Santoso', 'Nama sesuai identitas'],
                ['Jenis Kelamin *', 'Ya', 'L atau P', 'Juga diterima: Laki-laki, Perempuan'],
                ['NIK *', 'Ya', '3201234567890001', '16 digit angka'],
                ['No. Telepon *', 'Ya', '081234567890', 'Dipakai anggota untuk masuk aplikasi'],
                ['Alamat', 'Tidak', 'Jl. Merdeka No. 123', 'Kolom kosong tidak menghapus data lama'],
                ['Tanggal Bergabung', 'Tidak', '2024-01-15', 'Format YYYY-MM-DD'],
            ],
            [
                'Status' => 'Anggota baru menunggu persetujuan, kecuali saat unggah dipilih "Langsung aktifkan (tanpa persetujuan)".',
                'Kata sandi' => 'Anggota membuat sandi lewat "lupa kata sandi".',
                'File' => '.xls / .xlsx, maksimal 5 MB',
            ],
            [
                ['Budi Santoso', 'L', '3201234567890001', '081234567890', 'Jl. Merdeka No. 123', '2024-01-15'],
                ['Siti Aminah', 'P', '3201234567890002', '081298765432', 'Dusun Krajan RT 02/01', '2023-06-01'],
            ],
        );
    }
}
