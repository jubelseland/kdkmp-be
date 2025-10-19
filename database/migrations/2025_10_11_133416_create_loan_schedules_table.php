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
        Schema::create('loan_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->integer('installment_number'); // Nomor angsuran (1, 2, 3, dst)
            $table->date('due_date'); // Tanggal jatuh tempo angsuran
            $table->decimal('principal_amount', 15, 2); // Pokok angsuran
            $table->decimal('interest_amount', 15, 2); // Bunga angsuran
            $table->decimal('total_amount', 15, 2); // Total angsuran
            $table->decimal('paid_amount', 15, 2)->default(0); // Jumlah yang sudah dibayar
            $table->decimal('remaining_amount', 15, 2); // Sisa yang belum dibayar
            $table->enum('status', ['pending', 'paid', 'overdue', 'partial'])->default('pending');
            $table->date('paid_date')->nullable(); // Tanggal dibayar
            $table->decimal('penalty_fee', 15, 2)->default(0); // Total denda keterlambatan
            $table->decimal('penalty_paid', 15, 2)->default(0); // Denda yang sudah dibayar
            $table->decimal('penalty_remaining', 15, 2); // Sisa denda yang belum dibayar
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loan_schedules');
    }
};
