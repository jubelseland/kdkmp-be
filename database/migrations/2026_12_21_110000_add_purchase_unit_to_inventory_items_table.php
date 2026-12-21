<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Barang masuk dalam satuan beli (dus, karung). `quantity` dan `cost_price` tetap dalam satuan dasar;
     * kolom baru menyimpan apa yang tertulis di nota beserta isi satuan saat itu. Baris lama dibiarkan kosong.
     */
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->foreignId('product_unit_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
            $table->string('unit_label', 100)->nullable()->after('product_unit_id')->comment('Satuan beli saat dicatat');
            $table->unsignedInteger('unit_conversion_factor')->default(1)->after('unit_label')->comment('Isi satuan beli (pcs) saat dicatat');
            $table->unsignedInteger('unit_quantity')->nullable()->after('unit_conversion_factor')->comment('Jumlah dalam satuan beli');
            $table->decimal('unit_cost_price', 15, 2)->nullable()->after('unit_quantity')->comment('Harga per satuan beli sesuai nota');
            $table->decimal('line_total', 15, 2)->nullable()->after('unit_cost_price')->comment('Nilai baris sesuai nota; dasar jurnal dan lapisan FIFO');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
            $table->dropColumn(['unit_label', 'unit_conversion_factor', 'unit_quantity', 'unit_cost_price', 'line_total']);
        });
    }
};
