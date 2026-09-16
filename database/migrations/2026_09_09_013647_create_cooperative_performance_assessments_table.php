<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperative_performance_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporting_period_id')->constrained()->cascadeOnDelete();
            $table->date('assessed_at')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('mvp_score_percent', 8, 2)->nullable()->comment('Rata-rata skor% 6 indikator MVP');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'reporting_period_id'], 'coop_perf_assess_coop_period_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_performance_assessments');
    }
};
