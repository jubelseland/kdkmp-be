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
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn([
                'cooperative_form',
                'cooperative_kind',
                'branch_count',
            ]);

            $table->string('bank_name')->nullable()->after('members_female');
            $table->string('bank_account_holder_name')->nullable()->after('bank_account_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name',
                'bank_account_holder_name',
            ]);

            $table->string('cooperative_form')->nullable()->after('business_license_number')
                ->comment('Bentuk koperasi (snapshot kunjungan)');
            $table->string('cooperative_kind')->nullable()->after('cooperative_form')
                ->comment('Jenis koperasi (snapshot kunjungan)');
            $table->unsignedTinyInteger('branch_count')->nullable()->after('npwp');
        });
    }
};
