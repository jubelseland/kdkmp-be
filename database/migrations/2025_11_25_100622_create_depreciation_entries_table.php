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
        Schema::create('depreciation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete(); // Link ke jurnal yang dibuat
            $table->date('depreciation_date'); // Tanggal penyusutan
            $table->decimal('depreciation_amount', 15, 2); // Jumlah penyusutan
            $table->decimal('accumulated_depreciation_before', 15, 2); // Akumulasi sebelum
            $table->decimal('accumulated_depreciation_after', 15, 2); // Akumulasi setelah
            $table->decimal('book_value_before', 15, 2); // Nilai buku sebelum
            $table->decimal('book_value_after', 15, 2); // Nilai buku setelah
            $table->integer('period_month'); // Bulan ke-berapa (1-12)
            $table->integer('period_year'); // Tahun
            $table->timestamps();

            // Indexes
            $table->index('fixed_asset_id');
            $table->index('journal_entry_id');
            $table->index(['period_year', 'period_month']);
            $table->index('depreciation_date');

            // Unique constraint: satu aset tidak boleh punya 2 penyusutan di bulan/tahun yang sama
            $table->unique(['fixed_asset_id', 'period_year', 'period_month'], 'unique_depreciation_period');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('depreciation_entries');
    }
};
