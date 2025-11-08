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
        Schema::table('saving_transactions', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: transaction list, pending confirmations, admin dashboard
            $table->index(['cooperative_id', 'confirmation_status'], 'idx_saving_trans_coop_status');
            
            // Composite index untuk query transactions by account dan date
            // Digunakan di: transaction history, account statement
            $table->index(['saving_account_id', 'transaction_date'], 'idx_saving_trans_account_date');
            
            // Composite index untuk query by account dan status
            // Digunakan di: pending transactions per account
            $table->index(['saving_account_id', 'confirmation_status'], 'idx_saving_trans_account_status');
            
            // Index untuk transaction type filtering
            // Digunakan di: reports by transaction type
            $table->index('transaction_type', 'idx_saving_trans_type');
            
            // Index untuk transaction date queries
            // Digunakan di: date range reports, monthly statements
            $table->index('transaction_date', 'idx_saving_trans_date');
            
            // Index untuk processed_by queries
            // Digunakan di: admin activity reports
            $table->index('processed_by', 'idx_saving_trans_processed_by');
            
            // Composite index untuk cooperative dan date range queries
            // Digunakan di: cooperative financial reports
            $table->index(['cooperative_id', 'transaction_date'], 'idx_saving_trans_coop_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_transactions', function (Blueprint $table) {
            $table->dropIndex('idx_saving_trans_coop_status');
            $table->dropIndex('idx_saving_trans_account_date');
            $table->dropIndex('idx_saving_trans_account_status');
            $table->dropIndex('idx_saving_trans_type');
            $table->dropIndex('idx_saving_trans_date');
            $table->dropIndex('idx_saving_trans_processed_by');
            $table->dropIndex('idx_saving_trans_coop_date');
        });
    }
};

