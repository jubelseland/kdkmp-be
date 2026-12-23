<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_periods', function (Blueprint $table): void {
            $table->date('rat_date')->nullable()->after('period_end_date');
        });
    }

    public function down(): void
    {
        Schema::table('shu_periods', function (Blueprint $table): void {
            $table->dropColumn('rat_date');
        });
    }
};
