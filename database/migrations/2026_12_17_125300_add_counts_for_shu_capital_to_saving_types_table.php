<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Default true agar pembagian SHU tetap sama sampai koperasi mengubahnya.
        Schema::table('saving_types', function (Blueprint $table) {
            $table->boolean('counts_for_shu_capital')->default(true)->after('is_withdrawable');
        });
    }

    public function down(): void
    {
        Schema::table('saving_types', function (Blueprint $table) {
            $table->dropColumn('counts_for_shu_capital');
        });
    }
};
