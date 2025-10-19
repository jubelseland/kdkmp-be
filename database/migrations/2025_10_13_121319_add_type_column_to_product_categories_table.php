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
        Schema::table('product_categories', function (Blueprint $table) {
            $table->enum('type', ['grocery', 'pharmacy', 'general'])->default('general')->after('cooperative_id');
            $table->index(['cooperative_id', 'type']);
            $table->index(['type', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropIndex(['cooperative_id', 'type']);
            $table->dropIndex(['type', 'is_active']);
            $table->dropColumn('type');
        });
    }
};
