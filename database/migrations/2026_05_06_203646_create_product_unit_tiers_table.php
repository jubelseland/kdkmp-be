<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_unit_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity')->comment('Minimum qty (dalam satuan ini) untuk mendapat harga ini');
            $table->decimal('price', 15, 2)->comment('Harga per unit saat min_quantity terpenuhi');
            $table->decimal('member_price', 15, 2)->nullable()->comment('Harga anggota per unit saat min_quantity terpenuhi');
            $table->timestamps();

            $table->index(['product_unit_id', 'min_quantity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_tiers');
    }
};
