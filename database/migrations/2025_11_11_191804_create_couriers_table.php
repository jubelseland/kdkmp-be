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
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('nik', 20);
            $table->string('phone', 20);
            $table->enum('vehicle_type', ['motorcycle', 'bicycle', 'car']);
            $table->string('vehicle_number', 20)->nullable();
            $table->string('vehicle_brand', 100)->nullable();
            $table->year('vehicle_year')->nullable();
            $table->string('photo', 255)->nullable();
            $table->string('ktp', 255);
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('total_deliveries')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['cooperative_id', 'code']);
            $table->unique(['cooperative_id', 'nik']);
            $table->unique('user_id');
            $table->index(['cooperative_id', 'is_active']);
            $table->index(['cooperative_id', 'is_available']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('couriers');
    }
};
