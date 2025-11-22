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
        Schema::create('courier_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained()->cascadeOnDelete();
            $table->string('withdrawal_number')->unique(); // Nomor referensi penarikan
            $table->decimal('amount', 15, 2); // Jumlah penarikan
            $table->text('notes')->nullable(); // Catatan kurir
            $table->string('bank_name', 100); // Nama bank tujuan
            $table->string('account_number', 50); // Nomor rekening
            $table->string('account_holder_name', 255); // Nama pemegang rekening
            $table->enum('status', ['requested', 'approved', 'rejected', 'disbursed', 'cancelled'])->default('requested');
            $table->date('request_date'); // Tanggal permintaan
            $table->date('approval_date')->nullable(); // Tanggal persetujuan
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete(); // Yang menyetujui
            $table->text('approval_notes')->nullable(); // Catatan persetujuan/penolakan
            $table->date('disbursement_date')->nullable(); // Tanggal pencairan
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete(); // Yang mencairkan
            $table->string('bank_reference_number')->nullable(); // Nomor referensi transfer bank
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courier_withdrawals');
    }
};
