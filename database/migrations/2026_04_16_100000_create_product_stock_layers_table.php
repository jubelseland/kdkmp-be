<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Lapisan stok FIFO per produk (satu baris = satu batch masuk dengan qty sisa + harga pokok).
     */
    public function up(): void
    {
        Schema::create('product_stock_layers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity_remaining');
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamps();

            $table->index(['product_id', 'opened_at']);
            $table->index(['product_id', 'id']);
        });

        if (Schema::hasTable('products')) {
            $now = now();
            $rows = DB::table('products')
                ->where('stock_quantity', '>', 0)
                ->get(['id', 'cooperative_id', 'stock_quantity', 'purchase_price', 'created_at', 'updated_at']);

            foreach ($rows as $row) {
                $openedAt = $row->updated_at ?? $row->created_at ?? $now;
                DB::table('product_stock_layers')->insert([
                    'product_id' => $row->id,
                    'cooperative_id' => $row->cooperative_id,
                    'quantity_remaining' => (int) $row->stock_quantity,
                    'unit_cost' => max(0, (float) ($row->purchase_price ?? 0)),
                    'inventory_item_id' => null,
                    'opened_at' => $openedAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        Schema::table('order_details', function (Blueprint $table) {
            $table->decimal('cost_price', 15, 2)->nullable()->after('subtotal');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });

        Schema::dropIfExists('product_stock_layers');
    }
};
