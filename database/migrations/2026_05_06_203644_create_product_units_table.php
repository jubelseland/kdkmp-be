<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100)->comment('Label tampilan, mis. "Dus (24 pcs)"');
            $table->string('unit', 50)->comment('Kode satuan, mis. "dus"');
            $table->unsignedInteger('conversion_factor')->default(1)->comment('Berapa base unit dalam 1 satuan ini');
            $table->decimal('selling_price', 15, 2)->default(0)->comment('Harga jual tetap untuk satuan ini');
            $table->decimal('member_selling_price', 15, 2)->nullable()->comment('Harga anggota untuk satuan ini (opsional)');
            $table->boolean('is_default')->default(false)->comment('Satuan utama yang ditampilkan di POS/storefront');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'is_active']);
            $table->index(['product_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
