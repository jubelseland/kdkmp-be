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
        Schema::table('saving_accounts', function (Blueprint $table) {
            // Composite index untuk query accounts by cooperative dan saving type
            // Digunakan di: account list by type, reports by saving type
            $table->index(['cooperative_id', 'saving_type_id'], 'idx_saving_accounts_coop_type');
            
            // Index untuk member_id queries
            // Digunakan di: member account list, member profile
            $table->index('member_id', 'idx_saving_accounts_member');
            
            // Composite index untuk member dan saving type
            // Digunakan di: check if member has specific saving type account
            $table->index(['member_id', 'saving_type_id'], 'idx_saving_accounts_member_type');
            
            // Index untuk cooperative queries
            // Digunakan di: cooperative account statistics
            $table->index('cooperative_id', 'idx_saving_accounts_coop');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_saving_accounts_coop_type');
            $table->dropIndex('idx_saving_accounts_member');
            $table->dropIndex('idx_saving_accounts_member_type');
            $table->dropIndex('idx_saving_accounts_coop');
        });
    }
};

