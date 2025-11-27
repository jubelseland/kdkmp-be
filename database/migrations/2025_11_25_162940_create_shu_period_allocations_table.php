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
        Schema::create('shu_period_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shu_period_id')->constrained('shu_periods')->cascadeOnDelete();
            $table->foreignId('shu_allocation_type_id')->nullable()->constrained('shu_allocation_types')->nullOnDelete();
            $table->foreignId('chart_of_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->string('allocation_name');
            $table->string('allocation_code')->nullable();
            $table->enum('allocation_type', ['wajib', 'opsional'])->default('wajib');
            $table->decimal('percentage', 5, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->integer('order')->default(0);
            $table->timestamps();

            $table->index(['shu_period_id', 'allocation_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shu_period_allocations');
    }
};
