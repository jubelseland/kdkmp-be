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
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_type_id')->constrained()->cascadeOnDelete();
            $table->string('loan_number')->unique(); // Nomor pinjaman unik
            $table->decimal('amount', 15, 2); // Jumlah pinjaman
            $table->decimal('interest_rate', 8, 4); // Bunga per bulan (snapshot dari loan_type)
            $table->decimal('admin_fee', 15, 2); // Biaya admin (snapshot dari loan_type)
            $table->integer('term_months'); // Jangka waktu dalam bulan
            $table->decimal('total_loan_amount', 15, 2); // Total pinjaman (pokok + bunga)
            $table->foreignId('member_bank_account_id')->nullable()->constrained('member_bank_accounts')->nullOnDelete(); // Rekening pencairan
            $table->enum('status', ['pending', 'approved', 'rejected', 'active', 'completed', 'defaulted'])->default('pending');
            $table->date('application_date'); // Tanggal pengajuan
            $table->date('approval_date')->nullable(); // Tanggal disetujui
            $table->date('disbursement_date')->nullable(); // Tanggal pencairan
            $table->string('collateral_file')->nullable(); // File jaminan (PDF/gambar)
            $table->text('purpose')->nullable(); // Tujuan pinjaman
            $table->text('notes')->nullable(); // Catatan admin
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
