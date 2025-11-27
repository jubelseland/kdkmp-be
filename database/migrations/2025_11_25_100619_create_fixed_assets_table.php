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
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('asset_code')->unique(); // Kode aset unik (contoh: ASET-001)
            $table->string('asset_name'); // Nama aset
            $table->enum('asset_type', [
                'peralatan',
                'mesin',
                'kendaraan',
                'bangunan',
                'tanah',
                'lainnya'
            ])->default('lainnya'); // Jenis aset
            $table->date('purchase_date'); // Tanggal perolehan
            $table->decimal('purchase_price', 15, 2); // Nilai perolehan (harga beli)
            $table->enum('payment_method_type', ['cash', 'bank', 'utang'])->default('cash')->comment('Metode pembayaran pembelian aset');
            $table->enum('depreciation_method', [
                'straight_line' // Metode garis lurus
            ])->default('straight_line'); // Metode penyusutan
            $table->integer('useful_life_value'); // Nilai umur ekonomis
            $table->enum('useful_life_unit', [
                'years',  // Tahun
                'months'  // Bulan
            ])->default('years'); // Unit umur ekonomis (tahun atau bulan)
            $table->decimal('residual_value', 15, 2)->default(0); // Nilai residu
            $table->decimal('current_book_value', 15, 2); // Nilai buku saat ini
            $table->decimal('accumulated_depreciation', 15, 2)->default(0); // Akumulasi penyusutan
            $table->foreignId('chart_of_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete(); // Akun aset (1201, 1203, 1205, 1207, dll)
            $table->foreignId('depreciation_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete(); // Akun beban penyusutan (5216, 5217, 5218, 5219, dll)
            $table->foreignId('accumulation_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete(); // Akun akumulasi penyusutan (1202, 1204, 1206, 1208, dll)
            $table->enum('status', [
                'active',            // Aktif (masih digunakan)
                'fully_depreciated', // Sudah habis disusutkan
                'disposed',          // Dijual/dilepas
                'sold'               // Terjual
            ])->default('active');
            $table->text('notes')->nullable(); // Catatan
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('cooperative_id');
            $table->index('asset_code');
            $table->index('asset_type');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
