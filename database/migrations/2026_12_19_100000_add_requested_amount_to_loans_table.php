<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->decimal('requested_amount', 15, 2)->nullable()->after('amount');
        });

        DB::table('loans')->whereNull('requested_amount')->update(['requested_amount' => DB::raw('amount')]);
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('requested_amount');
        });
    }
};
