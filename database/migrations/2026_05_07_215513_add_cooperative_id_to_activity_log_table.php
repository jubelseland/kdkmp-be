<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection(config('activitylog.database_connection'))
            ->table(config('activitylog.table_name'), function (Blueprint $table): void {
                $table->foreignId('cooperative_id')
                    ->nullable()
                    ->after('causer_id')
                    ->constrained('cooperatives')
                    ->nullOnDelete();

                $table->index('cooperative_id');
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection(config('activitylog.database_connection'))
            ->table(config('activitylog.table_name'), function (Blueprint $table): void {
                $table->dropIndex(['cooperative_id']);
                $table->dropConstrainedForeignId('cooperative_id');
            });
    }
};
