<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Belanja kredit anggota (fase 3): pelunasan dengan potong gaji.
 *
 * Alur usulan A10: koperasi mengekspor daftar tagihan per pemberi kerja, pemberi kerja memotong gaji,
 * lalu koperasi mengimpor hasil potongannya. Satu daftar (batch) hanya bisa diimpor sekali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_credit_payroll_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('batch_number', 40);
            $table->string('employer_name', 150);
            $table->date('due_until');
            $table->string('status', 20)->default('exported');
            $table->decimal('total_billed', 15, 2)->default(0);
            $table->decimal('total_deducted', 15, 2)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('imported_at')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'batch_number']);
            $table->index(['cooperative_id', 'status']);
        });

        Schema::create('member_credit_payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('member_credit_payroll_batches', indexName: 'mr_payroll_item_batch_fk')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->decimal('billed_amount', 15, 2);
            $table->decimal('deducted_amount', 15, 2)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('member_receivable_payments', indexName: 'mr_payroll_item_payment_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['batch_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_credit_payroll_items');
        Schema::dropIfExists('member_credit_payroll_batches');
    }
};
