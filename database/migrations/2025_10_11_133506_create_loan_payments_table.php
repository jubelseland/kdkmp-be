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
        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('reference_number')->unique(); // Nomor pembayaran unik
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();

            $table->decimal('amount', 15, 2); // Jumlah pembayaran
            $table->decimal('principal_payment', 15, 2)->default(0); // Pembayaran pokok
            $table->decimal('interest_payment', 15, 2)->default(0); // Pembayaran bunga
            $table->decimal('late_fee_payment', 15, 2)->default(0); // Pembayaran denda

            $table->string('transfer_proof')->nullable(); // Bukti transfer
            $table->date('payment_date'); // Tanggal pembayaran

            $table->enum('status', ['pending', 'confirmed', 'rejected'])->default('pending');
            $table->text('notes')->nullable(); // Catatan aproval pembayaran
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loan_payments');
    }
};
