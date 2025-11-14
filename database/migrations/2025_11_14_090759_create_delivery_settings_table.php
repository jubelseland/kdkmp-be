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
        Schema::create('delivery_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();
            $table->decimal('price_per_km', 10, 2)
                ->default(0)
                ->comment('Harga per kilometer (Rupiah)');
            $table->decimal('minimum_distance_km', 5, 2)
                ->default(0)
                ->comment('Jarak minimal untuk biaya minimal (km)');
            $table->decimal('minimum_fee', 10, 2)
                ->default(0)
                ->comment('Biaya minimal jika jarak < minimum_distance_km (Rupiah)');
            $table->decimal('weight_threshold_kg', 5, 2)
                ->default(0)
                ->comment('Threshold berat untuk charge tambahan (kg)');
            $table->decimal('additional_fee', 10, 2)
                ->default(0)
                ->comment('Charge tambahan jika berat > weight_threshold_kg (Rupiah)');
            $table->boolean('is_active')
                ->default(true);
            $table->timestamps();

            $table->index('cooperative_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('delivery_settings');
    }
};
