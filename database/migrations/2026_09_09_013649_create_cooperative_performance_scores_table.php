<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperative_performance_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id');
            $table->string('indicator', 64);
            $table->decimal('numerator', 18, 2);
            $table->decimal('denominator', 18, 2);
            $table->decimal('ratio_percent', 12, 4);
            $table->unsignedTinyInteger('credit_score');
            $table->string('category', 32);
            $table->string('metric_source', 20)->default('manual');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->foreign('assessment_id', 'coop_perf_scores_assessment_fk')
                ->references('id')
                ->on('cooperative_performance_assessments')
                ->cascadeOnDelete();
            $table->unique(['assessment_id', 'indicator'], 'coop_perf_scores_assessment_indicator_uq');
            $table->index('indicator', 'coop_perf_scores_indicator_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_performance_scores');
    }
};
