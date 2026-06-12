<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Koperasi umum boleh tanpa pemetaan desa (village_id null).
     */
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `cooperatives` MODIFY `village_id` BIGINT UNSIGNED NULL');
        } else {
            Schema::table('cooperatives', function (Blueprint $table) {
                $table->unsignedBigInteger('village_id')->nullable()->change();
            });
        }

        Schema::table('cooperatives', function (Blueprint $table) {
            $table->foreign('village_id')
                ->references('id')
                ->on('villages')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('cooperatives')->whereNull('village_id')->exists()) {
            throw new RuntimeException(
                'Tidak bisa rollback: ada baris cooperatives dengan village_id NULL. Isi village_id terlebih dahulu.'
            );
        }

        Schema::table('cooperatives', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `cooperatives` MODIFY `village_id` BIGINT UNSIGNED NOT NULL');
        } else {
            Schema::table('cooperatives', function (Blueprint $table) {
                $table->unsignedBigInteger('village_id')->nullable(false)->change();
            });
        }

        Schema::table('cooperatives', function (Blueprint $table) {
            $table->foreign('village_id')
                ->references('id')
                ->on('villages')
                ->cascadeOnDelete();
        });
    }
};
