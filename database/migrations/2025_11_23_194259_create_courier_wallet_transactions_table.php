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
        Schema::create('courier_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('courier_wallet_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['credit', 'debit']); // Tipe transaksi
            $table->decimal('amount', 15, 2); // Jumlah transaksi
            $table->decimal('balance_before', 15, 2); // Saldo sebelum transaksi
            $table->decimal('balance_after', 15, 2); // Saldo setelah transaksi
            $table->string('reference_type')->nullable(); // Tipe referensi (order, withdrawal, dll)
            $table->unsignedBigInteger('reference_id')->nullable(); // ID referensi (order_id, withdrawal_id, dll)
            $table->string('description')->nullable(); // Deskripsi transaksi
            $table->text('notes')->nullable(); // Catatan tambahan
            $table->timestamps();

            // Index untuk performa
            $table->index(['courier_id', 'created_at']);
            $table->index(['courier_wallet_id', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courier_wallet_transactions');
    }
};
