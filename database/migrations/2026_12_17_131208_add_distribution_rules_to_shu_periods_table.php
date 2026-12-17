<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_periods', function (Blueprint $table) {
            $table->json('distribution_rules')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('shu_periods', function (Blueprint $table) {
            $table->dropColumn('distribution_rules');
        });
    }
};
