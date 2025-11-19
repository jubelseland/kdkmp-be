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
        Schema::create('program_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_account_id')->constrained('program_accounts')->cascadeOnDelete();
            $table->integer('installment_number')->comment('Nomor urut angsuran (1, 2, 3, ...)');
            $table->integer('period_year')->comment('Tahun periode (contoh: 2025)');
            $table->integer('period_month')->comment('Bulan periode (1-12)');
            $table->decimal('obligated_amount', 15, 2)->comment('Jumlah yang wajib dibayar');
            $table->decimal('paid_amount', 15, 2)->default(0)->comment('Jumlah yang sudah dibayar');
            $table->decimal('remaining_amount', 15, 2)->comment('Jumlah sisa yang harus dibayar');
            $table->date('due_date')->comment('Tanggal jatuh tempo pembayaran');
            $table->enum('status', ['pending', 'paid', 'overdue'])->default('pending')->comment('Status tagihan');
            $table->date('paid_off_date')->nullable()->comment('Tanggal lunas');
            $table->timestamps();
            $table->softDeletes();

            // Index untuk performa
            $table->index(['cooperative_id', 'program_account_id'], 'prog_oblig_coop_account_idx');
            $table->index(['program_account_id', 'installment_number'], 'prog_oblig_account_installment_idx');
            $table->index(['program_account_id', 'period_year', 'period_month'], 'prog_oblig_account_period_idx');
            $table->index(['cooperative_id', 'status'], 'prog_oblig_coop_status_idx');
            $table->index('due_date', 'prog_oblig_due_date_idx');

            // Unique constraint: satu tagihan per bulan per program account
            $table->unique(['program_account_id', 'period_year', 'period_month'], 'prog_oblig_unique_period');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('program_obligations');
    }
};
