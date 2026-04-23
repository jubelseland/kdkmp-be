<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan cooperative_id nullable ke shu_allocation_types.
     *
     * Semantik:
     *   cooperative_id = NULL  → Tipe alokasi SHU global (bawaan sistem, 9 kategori default)
     *   cooperative_id = <id>  → Tipe alokasi SHU tambahan milik koperasi tertentu (koperasi umum)
     */
    public function up(): void
    {
        Schema::table('shu_allocation_types', function (Blueprint $table) {
            $table->foreignId('cooperative_id')
                ->nullable()
                ->after('id')
                ->constrained('cooperatives')
                ->nullOnDelete()
                ->comment('NULL = tipe alokasi global; terisi = tipe alokasi milik koperasi tertentu');

            $table->index('cooperative_id');
        });

        // Drop uniqueness pada code (sudah ada dari create migration)
        // dan ganti dengan logic validation di aplikasi agar mendukung
        // code yang sama antara global dan per-koperasi.
        Schema::table('shu_allocation_types', function (Blueprint $table) {
            $table->dropUnique(['code']);
        });
    }

    public function down(): void
    {
        Schema::table('shu_allocation_types', function (Blueprint $table) {
            $table->dropForeign(['cooperative_id']);
            $table->dropIndex(['cooperative_id']);
            $table->dropColumn('cooperative_id');

            $table->unique('code');
        });
    }
};
