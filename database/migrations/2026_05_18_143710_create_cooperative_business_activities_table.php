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
        Schema::create('cooperative_business_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('kbli_code', 20);
            $table->text('title');
            $table->string('business_type', 50)->nullable();
            $table->string('business_type_pmk49', 50)->nullable();
            $table->string('business_phone', 20)->nullable();
            $table->unsignedBigInteger('monthly_sales_average')->nullable();
            $table->unsignedSmallInteger('business_duration_months')->nullable();
            $table->timestamp('synced_from_simkopdes_at')->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'kbli_code'], 'cooperative_business_activities_coop_kbli_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cooperative_business_activities');
    }
};
