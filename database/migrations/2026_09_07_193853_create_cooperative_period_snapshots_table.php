<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperative_period_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporting_period_id')->constrained()->cascadeOnDelete();
            $table->string('cooperative_status', 20);
            $table->unsignedInteger('members_count')->default(0);
            $table->unsignedInteger('pengurus_count')->default(0);
            $table->unsignedInteger('pengawas_count')->default(0);
            $table->unsignedInteger('linked_officials_count')->default(0);
            $table->decimal('business_volume', 18, 2)->nullable();
            $table->string('business_volume_source', 20)->default('unavailable');
            $table->decimal('assets', 18, 2)->nullable();
            $table->string('assets_source', 20)->default('unavailable');
            $table->decimal('capital', 18, 2)->nullable();
            $table->string('capital_source', 20)->default('unavailable');
            $table->string('system_usage_level', 40);
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['cooperative_id', 'reporting_period_id'], 'coop_period_snapshots_unique');
            $table->index(['reporting_period_id', 'cooperative_status'], 'coop_period_snapshots_period_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_period_snapshots');
    }
};
