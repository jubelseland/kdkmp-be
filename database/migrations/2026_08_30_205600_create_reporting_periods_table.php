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
        Schema::create('reporting_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter')->comment('1-4, lihat App\Enums\Quarter');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('open')->comment('open|locked, lihat App\Enums\ReportingPeriodStatus');
            $table->timestamps();

            $table->unique(['year', 'quarter']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reporting_periods');
    }
};
