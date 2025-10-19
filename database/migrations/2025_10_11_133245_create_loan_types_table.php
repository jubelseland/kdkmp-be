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
        Schema::create('loan_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // Nama jenis pinjaman
            $table->string('code')->unique(); // Kode unik jenis pinjaman
            $table->decimal('min_amount', 15, 2); // Jumlah minimum pinjaman
            $table->decimal('max_amount', 15, 2); // Jumlah maksimum pinjaman
            $table->decimal('interest_rate', 8, 4); // Tingkat bunga per bulan (desimal)
            $table->decimal('admin_fee', 15, 2); // Biaya administrasi
            $table->decimal('penalty_rate', 8, 4)->default(0.00); // Denda keterlambatan per bulan (default 0%)
            $table->json('required_documents'); // Dokumen yang diperlukan (JSON array)
            $table->text('description')->nullable(); // Deskripsi jenis pinjaman
            $table->boolean('is_active')->default(true); // Status aktif
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loan_types');
    }
};
