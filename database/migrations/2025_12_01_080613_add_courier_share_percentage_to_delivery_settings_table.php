<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('delivery_settings', function (Blueprint $table) {
            $table->decimal('courier_share_percentage', 5, 2)
                ->default(100.00)
                ->after('additional_fee')
                ->comment('Persentase pembagian ongkir untuk kurir (0-100). Sisanya untuk koperasi. Default 100% untuk backward compatibility.');
        });

        // Set default 100% untuk existing records (backward compatibility)
        DB::table('delivery_settings')->update(['courier_share_percentage' => 100.00]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('delivery_settings', function (Blueprint $table) {
            $table->dropColumn('courier_share_percentage');
        });
    }
};
