<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('delivery_settings', function (Blueprint $table) {
            $table->boolean('auto_assign_enabled')
                ->default(false)
                ->after('courier_share_percentage')
                ->comment('Aktifkan auto assign driver untuk koperasi ini');
            $table->string('auto_assign_mode', 50)
                ->default('round_robin')
                ->after('auto_assign_enabled')
                ->comment('Mode auto assign driver. Saat ini: round_robin');
        });

        DB::table('delivery_settings')->update([
            'auto_assign_enabled' => false,
            'auto_assign_mode' => 'round_robin',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('delivery_settings', function (Blueprint $table) {
            $table->dropColumn(['auto_assign_enabled', 'auto_assign_mode']);
        });
    }
};
