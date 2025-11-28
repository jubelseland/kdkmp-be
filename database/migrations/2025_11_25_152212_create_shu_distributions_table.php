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
        Schema::create('shu_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained('cooperatives')->cascadeOnDelete();
            $table->foreignId('shu_period_id')->constrained('shu_periods')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->decimal('jasa_modal_amount', 15, 2)->default(0)->comment('Pembagian berdasarkan simpanan');
            $table->decimal('jasa_usaha_amount', 15, 2)->default(0)->comment('Pembagian berdasarkan transaksi');
            $table->decimal('total_amount', 15, 2)->default(0)->comment('Total yang diterima anggota');
            $table->enum('status', ['pending', 'approved', 'paid', 'cancelled'])->default('pending')->comment('Status pembagian');
            $table->timestamp('approved_at')->nullable()->comment('Tanggal persetujuan');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete()->comment('User yang menyetujui');
            $table->timestamp('paid_at')->nullable()->comment('Tanggal pembayaran');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete()->comment('User yang membayar');
            $table->text('notes')->nullable()->comment('Catatan');
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('cooperative_id');
            $table->index('shu_period_id');
            $table->index('member_id');
            $table->index('status');
            $table->unique(['shu_period_id', 'member_id'], 'unique_period_member');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_distributions');
    }
};
