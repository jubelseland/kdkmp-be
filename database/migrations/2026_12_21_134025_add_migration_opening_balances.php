<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table): void {
            $table->date('migration_cutoff_date')->nullable();
        });

        Schema::table('saving_accounts', function (Blueprint $table): void {
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->timestamp('opening_imported_at')->nullable();
        });

        Schema::table('saving_obligations', function (Blueprint $table): void {
            $table->decimal('opening_paid_amount', 15, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('cooperatives', fn (Blueprint $table) => $table->dropColumn('migration_cutoff_date'));
        Schema::table('saving_accounts', fn (Blueprint $table) => $table->dropColumn(['opening_balance', 'opening_imported_at']));
        Schema::table('saving_obligations', fn (Blueprint $table) => $table->dropColumn('opening_paid_amount'));
    }
};
