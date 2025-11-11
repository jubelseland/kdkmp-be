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
        Schema::create('pos_transaction_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_transaction_id')->constrained()->cascadeOnDelete();

            // Product Info
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name')->comment('Snapshot nama produk');
            $table->string('sku', 100)->nullable()->comment('Snapshot SKU');

            // Quantity & Price
            $table->integer('quantity');
            $table->decimal('unit_price', 15, 2)->comment('Harga jual saat transaksi');
            $table->decimal('cost_price', 15, 2)->comment('HPP untuk hitung profit');

            // Discount & Total
            $table->decimal('discount_per_item', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->comment('quantity × (unit_price - discount)');
            $table->decimal('profit', 15, 2)->comment('(unit_price - cost_price) × quantity');

            // Timestamps
            $table->timestamps();

            // Indexes
            $table->index('pos_transaction_id');
            $table->index('product_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_transaction_details');
    }
};
