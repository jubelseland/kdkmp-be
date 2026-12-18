<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_allocation_settings', function (Blueprint $table) {
            $table->string('resigned_member_policy', 20)->default('include')->after('capital_balance_method');
        });

        // Pengaturan yang sudah ada tetap berperilaku seperti sebelumnya: anggota keluar tidak mendapat Jasa Modal.
        DB::table('shu_allocation_settings')->update(['resigned_member_policy' => 'exclude']);
    }

    public function down(): void
    {
        Schema::table('shu_allocation_settings', function (Blueprint $table) {
            $table->dropColumn('resigned_member_policy');
        });
    }
};
