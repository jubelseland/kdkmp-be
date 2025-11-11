<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Update cash_flow_category untuk akun-akun yang bertransaksi dengan Kas
     */
    public function up(): void
    {
        // Update cash_flow_category sesuai template augment.md
        $updates = [
            // Operasional
            '112' => 'Operasional', // Piutang Usaha (penyaluran & penerimaan pinjaman)
            '411' => 'Operasional', // Penjualan Barang Dagangan Gerai Sembako
            '412' => 'Operasional', // Penjualan Obat Apotek
            '413' => 'Operasional', // Penjualan Hasil Pertanian Logistik
            '414' => 'Operasional', // Pendapatan Jasa USP
            '521' => 'Operasional', // Beban Operasional
            '522' => 'Operasional', // Beban Pemasaran
            '523' => 'Operasional', // Beban Administrasi & Umum
            '524' => 'Operasional', // Beban Perkoperasian
            
            // Investasi
            '121' => 'Investasi',   // Peralatan (pembelian/penjualan aset tetap)
            
            // Pendanaan
            '211' => 'Pendanaan',   // Simpanan Sukarela
            '221' => 'Pendanaan',   // Utang Bank
            '311' => 'Pendanaan',   // Simpanan Pokok
            '312' => 'Pendanaan',   // Simpanan Wajib
        ];

        foreach ($updates as $code => $category) {
            DB::table('chart_of_accounts')
                ->where('code', $code)
                ->update(['cash_flow_category' => $category]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Set back to null
        $codes = ['112', '121', '211', '221', '311', '312', '411', '412', '413', '414', '521', '522', '523', '524'];
        
        DB::table('chart_of_accounts')
            ->whereIn('code', $codes)
            ->update(['cash_flow_category' => null]);
    }
};

