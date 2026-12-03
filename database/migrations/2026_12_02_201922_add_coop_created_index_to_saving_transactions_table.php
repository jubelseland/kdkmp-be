<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dua indeks untuk halaman Transaksi Simpanan (angka dari 300 ribu transaksi dalam satu koperasi):
     *
     * - idx_saving_trans_coop_created: daftar difilter per koperasi dan diurutkan terbaru
     *   (created_at desc, id desc). Tanpa indeks, tiap halaman mengurutkan semua transaksi koperasi
     *   (sekitar 1,5 detik); dengan indeks sekitar 2 milidetik.
     * - idx_saving_trans_coop_status_cover: menutup kolom yang dibaca badge tab dan kartu statistik
     *   (jumlah per status, total setoran dan penarikan), sehingga dihitung dari indeks saja
     *   (sekitar 0,9 detik menjadi 0,1 detik per query).
     */
    public function up(): void
    {
        Schema::table('saving_transactions', function (Blueprint $table) {
            $table->index(['cooperative_id', 'created_at', 'id'], 'idx_saving_trans_coop_created');
            $table->index(
                ['cooperative_id', 'confirmation_status', 'deleted_at', 'transaction_type', 'amount'],
                'idx_saving_trans_coop_status_cover',
            );
        });
    }

    public function down(): void
    {
        Schema::table('saving_transactions', function (Blueprint $table) {
            $table->dropIndex('idx_saving_trans_coop_created');
            $table->dropIndex('idx_saving_trans_coop_status_cover');
        });
    }
};
