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
        Schema::create('program_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_account_id')->constrained('program_accounts')->cascadeOnDelete();
            $table->foreignId('program_obligation_id')->nullable()->constrained('program_obligations')->nullOnDelete();
            $table->string('reference_number', 50)->unique()->comment('Nomor referensi transaksi');
            $table->enum('transaction_type', [
                'deposit',      // Setoran/pembayaran tagihan
                'withdrawal',   // Penarikan
                'booking',      // Booking (penggunaan saldo untuk booking)
                'refund'        // Pengembalian dana
            ])->comment('Jenis transaksi');
            $table->decimal('amount', 15, 2)->comment('Jumlah transaksi');
            $table->decimal('balance_before', 15, 2)->comment('Saldo sebelum transaksi');
            $table->decimal('balance_after', 15, 2)->comment('Saldo setelah transaksi');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->string('transfer_proof')->nullable()->comment('Bukti transfer (path file)');
            $table->enum('confirmation_status', ['pending', 'confirmed', 'rejected'])->default('pending')->comment('Status konfirmasi');
            $table->text('rejection_reason')->nullable()->comment('Alasan penolakan');
            $table->text('description')->nullable()->comment('Deskripsi transaksi');
            $table->date('transaction_date')->comment('Tanggal transaksi');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete()->comment('Admin yang memproses');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['cooperative_id', 'program_account_id'], 'prog_trans_coop_account_idx');
            $table->index(['program_account_id', 'program_obligation_id'], 'prog_trans_account_oblig_idx');
            $table->index(['cooperative_id', 'confirmation_status'], 'prog_trans_coop_status_idx');
            $table->index(['cooperative_id', 'transaction_type'], 'prog_trans_coop_type_idx');
            $table->index('transaction_date', 'prog_trans_date_idx');
            $table->index('reference_number', 'prog_trans_ref_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('program_transactions');
    }
};
