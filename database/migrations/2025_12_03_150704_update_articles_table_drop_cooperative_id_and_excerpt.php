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
        Schema::table('articles', function (Blueprint $table) {
            // Hapus kolom yang tidak lagi digunakan (dengan pengecekan agar idempotent)
            if (Schema::hasColumn('articles', 'cooperative_id')) {
                // Ini akan menghapus foreign key + kolom sekaligus jika masih ada
                $table->dropConstrainedForeignId('cooperative_id');
            }

            if (Schema::hasColumn('articles', 'excerpt')) {
                $table->dropColumn('excerpt');
            }

            // Ubah kolom category menjadi string tanpa batasan 50 karakter
            $table->string('category')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            // Tambahkan kembali kolom yang dihapus
            if (!Schema::hasColumn('articles', 'cooperative_id')) {
                $table->foreignId('cooperative_id')
                    ->nullable()
                    ->constrained('cooperatives')
                    ->cascadeOnDelete();
            }

            if (!Schema::hasColumn('articles', 'excerpt')) {
                $table->text('excerpt')->nullable();
            }

            // Kembalikan kolom category ke panjang awal (50)
            $table->string('category', 50)->change();

            // Tambahkan kembali index yang sebelumnya ada
            $table->index(['cooperative_id', 'is_published']);
        });
    }
};
