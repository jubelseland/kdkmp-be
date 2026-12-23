<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SavingTransactionTemplateExport implements Export, WithMultipleSheets
{
    /**
     * @return array<int, SavingTransactionTemplateDataSheet|TemplateGuideSheet>
     */
    public function sheets(): array
    {
        return [
            new SavingTransactionTemplateDataSheet,
            new TemplateGuideSheet(
                ['Isi lembar "Transaksi Simpanan", satu baris per transaksi.', 'Lembar isian dibiarkan kosong; lihat contoh di bagian bawah.'],
                [
                    ['no_rekening', 'Ya', '2025003001', 'Nomor rekening simpanan yang sudah ada di koperasi ini'],
                    ['jenis_transaksi', 'Ya', 'sukarela', 'pokok, wajib, sukarela, atau penarikan'],
                    ['jumlah', 'Ya', '50000', 'Angka rupiah tanpa "Rp"'],
                    ['metode_pembayaran', 'Ya', 'cash', 'cash, bank_transfer, qris, ewallet, atau other; harus aktif di Metode Pembayaran'],
                    ['tanggal_transaksi', 'Ya', '2026-04-21', 'Format YYYY-MM-DD'],
                    ['deskripsi', 'Tidak', 'Setoran via transfer', 'Keterangan transaksi'],
                ],
                [
                    'Unggah ulang' => 'Transaksi yang sama persis dengan yang sudah ada ditolak.',
                    'File' => '.xls / .xlsx',
                ],
                [
                    ['2025003001', 'sukarela', '50000', 'bank_transfer', '2026-04-21', 'Setoran via transfer'],
                    ['2025003002', 'penarikan', '10000', 'cash', '2026-04-21', 'Penarikan tunai'],
                ],
            ),
        ];
    }
}
