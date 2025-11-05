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
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: withdrawal list, pending approvals, admin dashboard
            $table->index(['cooperative_id', 'status'], 'idx_saving_withdrawals_coop_status');
            
            // Composite index untuk query withdrawals by member dan status
            // Digunakan di: member withdrawal history, pending withdrawals per member
            $table->index(['member_id', 'status'], 'idx_saving_withdrawals_member_status');
            
            // Index untuk saving_account_id queries
            // Digunakan di: withdrawal history per account
            $table->index('saving_account_id', 'idx_saving_withdrawals_account');
            
            // Index untuk request_date queries
            // Digunakan di: date range reports, monthly statements
            $table->index('request_date', 'idx_saving_withdrawals_request_date');
            
            // Index untuk approval_date queries
            // Digunakan di: approval reports, processing time analysis
            $table->index('approval_date', 'idx_saving_withdrawals_approval_date');
            
            // Index untuk disbursement_date queries
            // Digunakan di: disbursement reports, cash flow analysis
            $table->index('disbursement_date', 'idx_saving_withdrawals_disbursement_date');
            
            // Composite index untuk cooperative dan request date
            // Digunakan di: cooperative withdrawal reports
            $table->index(['cooperative_id', 'request_date'], 'idx_saving_withdrawals_coop_request');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            $table->dropIndex('idx_saving_withdrawals_coop_status');
            $table->dropIndex('idx_saving_withdrawals_member_status');
            $table->dropIndex('idx_saving_withdrawals_account');
            $table->dropIndex('idx_saving_withdrawals_request_date');
            $table->dropIndex('idx_saving_withdrawals_approval_date');
            $table->dropIndex('idx_saving_withdrawals_disbursement_date');
            $table->dropIndex('idx_saving_withdrawals_coop_request');
        });
    }
};

