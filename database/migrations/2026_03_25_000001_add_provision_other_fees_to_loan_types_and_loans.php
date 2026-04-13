<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->decimal('provision_fee_value', 15, 2)->default(0.00);
            $table->enum('provision_fee_type', ['nominal', 'percentage'])->default('nominal');

            $table->decimal('other_fee_value', 15, 2)->default(0.00);
            $table->enum('other_fee_type', ['nominal', 'percentage'])->default('nominal');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->decimal('provision_fee', 15, 2)->default(0.00);
            $table->decimal('other_fee', 15, 2)->default(0.00);
        });
    }

    public function down(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->dropColumn('provision_fee_value');
            $table->dropColumn('provision_fee_type');
            $table->dropColumn('other_fee_value');
            $table->dropColumn('other_fee_type');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('provision_fee');
            $table->dropColumn('other_fee');
        });
    }
};
