<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperative_period_snapshots', function (Blueprint $table) {
            $table->string('condition_classification', 40)->nullable()->after('system_usage_level');
            $table->json('condition_dimensions')->nullable()->after('condition_classification');
            $table->index(
                ['reporting_period_id', 'condition_classification'],
                'coop_period_snapshots_period_condition_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('cooperative_period_snapshots', function (Blueprint $table) {
            $table->dropIndex('coop_period_snapshots_period_condition_idx');
            $table->dropColumn(['condition_classification', 'condition_dimensions']);
        });
    }
};
