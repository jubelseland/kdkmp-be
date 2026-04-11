<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan cooperative_id nullable ke chart_of_accounts.
     *
     * Semantik:
     *   cooperative_id = NULL  → COA global (bawaan sistem, bisa dipakai semua koperasi)
     *   cooperative_id = <id>  → COA tambahan milik koperasi tertentu (koperasi umum)
     *
     * Uniqueness dikendalikan di application-level (validasi Filament/Form),
     * karena MySQL menganggap NULL ≠ NULL sehingga unique constraint composite
     * tidak melindungi duplikat di baris NULL.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->foreignId('cooperative_id')
                ->nullable()
                ->after('id')
                ->constrained('cooperatives')
                ->nullOnDelete()
                ->comment('NULL = COA global; terisi = COA milik koperasi tertentu');

            $table->index('cooperative_id');
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropForeign(['cooperative_id']);
            $table->dropIndex(['cooperative_id']);
            $table->dropColumn('cooperative_id');
        });
    }
};
