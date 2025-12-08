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
        Schema::table('saving_types', function (Blueprint $table) {
            // Hapus unique constraint pada code yang lama
            $table->dropUnique(['code']);

            // Tambahkan composite unique index pada cooperative_id dan code
            $table->unique(['cooperative_id', 'code'], 'saving_types_cooperative_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_types', function (Blueprint $table) {
            // Hapus composite unique index
            $table->dropUnique('saving_types_cooperative_code_unique');

            // Kembalikan unique constraint pada code saja
            $table->unique('code');
        });
    }
};
