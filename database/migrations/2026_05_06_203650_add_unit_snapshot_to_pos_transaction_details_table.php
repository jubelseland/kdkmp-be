<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_transaction_details', function (Blueprint $table) {
            $table->foreignId('product_unit_id')
                ->nullable()
                ->after('sku')
                ->constrained('product_units')
                ->nullOnDelete();
            $table->string('unit_label', 100)
                ->nullable()
                ->after('product_unit_id')
                ->comment('Snapshot label satuan saat transaksi, mis. "Dus (24 pcs)"');
            $table->unsignedInteger('conversion_factor')
                ->default(1)
                ->after('unit_label')
                ->comment('Snapshot konversi ke base unit saat transaksi');
        });
    }

    public function down(): void
    {
        Schema::table('pos_transaction_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
            $table->dropColumn(['unit_label', 'conversion_factor']);
        });
    }
};
