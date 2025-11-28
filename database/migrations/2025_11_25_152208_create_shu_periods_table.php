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
        Schema::create('shu_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->integer('period_year')->comment('Tahun periode (contoh: 2024)');
            $table->date('period_start_date')->comment('Tanggal mulai periode');
            $table->date('period_end_date')->comment('Tanggal akhir periode');
            $table->decimal('total_revenue', 15, 2)->default(0)->comment('Total pendapatan');
            $table->decimal('total_cogs', 15, 2)->default(0)->comment('Total HPP');
            $table->decimal('total_expense', 15, 2)->default(0)->comment('Total beban');
            $table->decimal('shu_before_tax', 15, 2)->default(0)->comment('SHU sebelum pajak (income_before_tax)');
            $table->decimal('tax_amount', 15, 2)->default(0)->comment('Pajak badan 0,5% dari omset');
            $table->decimal('shu_amount', 15, 2)->default(0)->comment('Jumlah SHU yang dihitung (net_income setelah pajak)');
            $table->enum('status', ['draft', 'calculated', 'distributed', 'closed'])->default('draft')->comment('Status periode SHU');
            $table->timestamp('calculated_at')->nullable()->comment('Tanggal perhitungan');
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete()->comment('User yang menghitung');
            $table->text('notes')->nullable()->comment('Catatan');
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('cooperative_id');
            $table->index('period_year');
            $table->index('status');
            $table->unique(['cooperative_id', 'period_year'], 'unique_cooperative_period');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_periods');
    }
};
