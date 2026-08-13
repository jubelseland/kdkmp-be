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
        Schema::create('simkopdes_national_products', function (Blueprint $table) {
            $table->id();
            $table->string('product_code', 64)->unique();
            $table->string('name');
            $table->string('barcode', 64)->nullable();
            $table->timestamp('synced_from_simkopdes_at')->nullable();
            $table->timestamps();

            $table->index('name');
            $table->index('barcode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('simkopdes_national_products');
    }
};
