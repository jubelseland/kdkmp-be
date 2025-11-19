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
        Schema::create('program_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_package_id')->constrained('program_packages')->cascadeOnDelete();
            $table->foreignId('program_package_variant_id')->nullable()->constrained('program_package_variants')->nullOnDelete();
            $table->string('account_number', 50)->comment('Nomor rekening program tabungan (format: UMRAH-2025-001)');
            $table->decimal('target_amount', 15, 2)->comment('Target nominal yang harus dicapai');
            $table->integer('tenor_months')->comment('Jangka waktu dalam bulan (12, 18, 24, 36, dll)');
            $table->decimal('monthly_deposit', 15, 2)->comment('Setoran per bulan');
            $table->date('start_date')->comment('Tanggal mulai program');
            $table->date('end_date')->comment('Tanggal selesai program');
            $table->decimal('balance', 15, 2)->default(0)->comment('Saldo saat ini');
            $table->enum('status', [
                'saving',              // Sedang menabung (masih ada tagihan belum lunas)
                'target_reached',      // Target tercapai (semua tagihan lunas)
                'booking_requested',    // Sudah ajukan booking
                'booking_processed',    // Admin sedang proses booking
                'booking_completed',    // Booking selesai
                'cancelled'             // Program dibatalkan
            ])->default('saving');
            $table->string('booking_number')->nullable()->comment('Nomor booking dari partner');
            $table->date('booking_date')->nullable()->comment('Tanggal booking');
            $table->text('booking_notes')->nullable()->comment('Catatan booking');
            $table->timestamps();
            $table->softDeletes();

            // Index untuk performa
            $table->index(['cooperative_id', 'member_id'], 'prog_acc_coop_member_idx');
            $table->index(['cooperative_id', 'program_package_id'], 'prog_acc_coop_package_idx');
            $table->index(['cooperative_id', 'status'], 'prog_acc_coop_status_idx');
            $table->index('account_number', 'prog_acc_account_number_idx');

            // Unique constraint: account_number harus unique per cooperative
            $table->unique(['cooperative_id', 'account_number'], 'prog_acc_account_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('program_accounts');
    }
};
