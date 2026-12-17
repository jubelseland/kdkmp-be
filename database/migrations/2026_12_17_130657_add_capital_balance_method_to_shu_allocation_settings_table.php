<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_allocation_settings', function (Blueprint $table) {
            $table->string('capital_balance_method', 20)->default('period_end')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('shu_allocation_settings', function (Blueprint $table) {
            $table->dropColumn('capital_balance_method');
        });
    }
};
