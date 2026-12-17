<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tarif 0 berarti tanpa jasa simpanan, sehingga koperasi lain tidak terpengaruh.
        Schema::table('saving_types', function (Blueprint $table) {
            $table->decimal('interest_rate', 5, 2)->default(0)->after('counts_for_shu_capital');
            $table->string('interest_basis', 20)->default('daily_average')->after('interest_rate');
            $table->string('interest_payout', 20)->default('to_balance')->after('interest_basis');
        });
    }

    public function down(): void
    {
        Schema::table('saving_types', function (Blueprint $table) {
            $table->dropColumn(['interest_rate', 'interest_basis', 'interest_payout']);
        });
    }
};
