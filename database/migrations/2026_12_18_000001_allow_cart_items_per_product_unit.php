<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keranjang member boleh berisi produk yang sama dengan satuan berbeda (1 pcs + 1 karton).
 * Unique lama (member_id, product_id) menolak baris kedua, dan karena Cart memakai soft delete,
 * baris yang sudah dicheckout pun tetap memblokir. Keunikan per satuan dijaga di CartService
 * (dengan kunci akun), bukan di indeks, karena indeks unik tidak bisa memperhitungkan soft delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique('carts_member_id_product_id_unique');
            $table->index(['member_id', 'product_id', 'product_unit_id'], 'carts_member_product_unit_index');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropIndex('carts_member_product_unit_index');
            $table->unique(['member_id', 'product_id'], 'carts_member_id_product_id_unique');
        });
    }
};
