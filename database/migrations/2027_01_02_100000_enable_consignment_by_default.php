<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Konsinyasi langsung aktif di semua koperasi, yang sudah ada maupun yang baru; super admin tetap bisa mematikannya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->boolean('consignment_enabled')->default(true)->change();
        });

        DB::table('cooperatives')->where('consignment_enabled', false)->update(['consignment_enabled' => true]);
    }

    /** Hanya nilai bawaannya yang kembali: koperasi yang sudah memakai konsinyasi tidak boleh kehilangan menunya. */
    public function down(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->boolean('consignment_enabled')->default(false)->change();
        });
    }
};
