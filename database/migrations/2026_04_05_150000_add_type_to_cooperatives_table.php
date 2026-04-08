<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->enum('type', ['kdkmp', 'umum'])
                ->default('kdkmp')
                ->after('status')
                ->comment('Jenis koperasi: kdkmp = Koperasi Merah Putih, umum = Koperasi Umum/Swasta');

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
