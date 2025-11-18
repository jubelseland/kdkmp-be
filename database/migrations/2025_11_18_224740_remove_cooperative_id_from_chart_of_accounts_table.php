<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Remove cooperative_id column from chart_of_accounts table
     * to make COA global (shared across all cooperatives)
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Drop foreign key constraint first
            // Laravel creates constraint name as: chart_of_accounts_cooperative_id_foreign
            $table->dropForeign(['cooperative_id']);

            // Drop indexes that include cooperative_id
            // Note: Laravel creates index names automatically, we need to drop by column names
            $table->dropIndex(['cooperative_id', 'code']);
            $table->dropIndex(['cooperative_id', 'account_type']);

            // Drop index from add_category_fields migration if exists
            // Check if index exists before dropping
            $indexExists = DB::select("SHOW INDEX FROM chart_of_accounts WHERE Key_name = 'idx_coa_category'");
            if (!empty($indexExists)) {
                $table->dropIndex('idx_coa_category');
            }

            // Drop the column
            $table->dropColumn('cooperative_id');

            // Add new indexes without cooperative_id for better performance
            $table->index('code');
            $table->index('account_type');
            $table->index(['category'], 'idx_coa_category_global');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Drop new indexes
            $table->dropIndex(['code']);
            $table->dropIndex(['account_type']);
            $table->dropIndex('idx_coa_category_global');

            // Add cooperative_id column back
            $table->foreignId('cooperative_id')->nullable()->after('id');

            // Add foreign key constraint
            $table->foreign('cooperative_id')->references('id')->on('cooperatives')->cascadeOnDelete();

            // Add indexes back
            $table->index(['cooperative_id', 'code']);
            $table->index(['cooperative_id', 'account_type']);
            $table->index(['cooperative_id', 'category'], 'idx_coa_category');
        });
    }
};
