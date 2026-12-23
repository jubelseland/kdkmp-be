<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kartu stok: satu baris per perubahan stok produk toko resmi. Baris tidak pernah diedit atau dihapus;
     * koreksi muncul sebagai baris baru. Baris pertama tiap produk adalah saldo awal.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('opening, in, out, adjustment, pos_sale, order, return, cancel, delete, restore');
            $table->integer('quantity_change')->comment('Dalam satuan dasar; positif = masuk, negatif = keluar');
            $table->integer('balance_after')->comment('Stok produk setelah perubahan');
            $table->nullableMorphs('reference');
            $table->string('reference_number', 100)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'occurred_at', 'id']);
            $table->index(['cooperative_id', 'type']);
        });

        // Saldo awal: stok produk toko resmi yang sudah ada saat fitur dipasang.
        DB::table('products')
            ->join('stores', 'stores.id', '=', 'products.store_id')
            ->where('stores.is_official', true)
            ->where('products.stock_quantity', '>', 0)
            ->whereNull('products.deleted_at')
            ->select('products.id', 'products.cooperative_id', 'products.store_id', 'products.stock_quantity')
            ->orderBy('products.id')
            ->chunk(500, function ($rows): void {
                $now = now();
                DB::table('stock_movements')->insert($rows->map(fn ($row): array => [
                    'cooperative_id' => $row->cooperative_id,
                    'store_id' => $row->store_id,
                    'product_id' => $row->id,
                    'type' => 'opening',
                    'quantity_change' => (int) $row->stock_quantity,
                    'balance_after' => (int) $row->stock_quantity,
                    'note' => 'Saldo awal saat kartu stok dipasang',
                    'occurred_at' => $now,
                    'created_at' => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
