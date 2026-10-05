<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * member_number dipakai sebagai customerNo VA BTN sehingga wajib unik lintas koperasi.
     */
    public function up(): void
    {
        $duplicates = DB::table('members')
            ->select('member_number')
            ->whereNotNull('member_number')
            ->groupBy('member_number')
            ->havingRaw('COUNT(*) > 1')
            ->limit(10)
            ->pluck('member_number');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'member_number duplikat ditemukan ('.$duplicates->implode(', ').'). '
                .'Jalankan `php artisan members:convert-numbers --reassign` terlebih dahulu.'
            );
        }

        Schema::table('members', function (Blueprint $table) {
            $table->unique('member_number');
            $table->dropUnique('uniq_member_number_per_coop');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'member_number'], 'uniq_member_number_per_coop');
            $table->dropUnique(['member_number']);
        });
    }
};
