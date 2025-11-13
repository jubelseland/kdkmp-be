<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Tambahkan field category untuk mapping ke laporan keuangan
            // Contoh: Aset Lancar, Aset Tetap, Kewajiban Jk Pendek, Modal, Pendapatan, HPP, Beban
            $table->string('category', 100)->nullable()->after('account_type');

            // Tambahkan field cash_flow_category untuk Laporan Arus Kas
            // Nilai: Operasional, Investasi, Pendanaan, atau null
            $table->string('cash_flow_category', 50)->nullable()->after('category');

            // Index untuk performa query laporan
            $table->index(['cooperative_id', 'category'], 'idx_coa_category');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_coa_category');
            $table->dropColumn(['category', 'cash_flow_category']);
        });
    }
};
