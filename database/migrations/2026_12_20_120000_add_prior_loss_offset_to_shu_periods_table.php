<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_periods', function (Blueprint $table): void {
            $table->decimal('prior_loss_offset', 15, 2)->default(0)->after('tax_amount');
        });
    }

    public function down(): void
    {
        Schema::table('shu_periods', function (Blueprint $table): void {
            $table->dropColumn('prior_loss_offset');
        });
    }
};
