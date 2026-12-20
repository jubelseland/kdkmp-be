<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembayaran belanja (pesanan marketplace atau transaksi POS) dengan saldo simpanan anggota. Satu baris per
 * pembayaran: menautkan belanja ke rekening dan transaksi simpanan yang memotongnya, serta transaksi
 * pengembaliannya bila belanja batal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_balance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->morphs('payable');
            $table->foreignId('saving_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('saving_transaction_id')->constrained('saving_transactions')->restrictOnDelete();
            $table->foreignId('refund_saving_transaction_id')->nullable()->constrained('saving_transactions')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            // Satu belanja hanya boleh dibayar sekali dengan saldo simpanan.
            $table->unique(['payable_type', 'payable_id']);
            $table->index(['member_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_balance_payments');
    }
};
