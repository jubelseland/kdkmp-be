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
        Schema::table('loans', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: loan list, pending approvals, active loans dashboard
            $table->index(['cooperative_id', 'status'], 'idx_loans_coop_status');
            
            // Composite index untuk query loans by member dan status
            // Digunakan di: member loan history, active loans per member
            $table->index(['member_id', 'status'], 'idx_loans_member_status');
            
            // Composite index untuk cooperative dan member
            // Digunakan di: member loan list in specific cooperative
            $table->index(['cooperative_id', 'member_id'], 'idx_loans_coop_member');
            
            // Index untuk loan type queries
            // Digunakan di: reports by loan type
            $table->index('loan_type_id', 'idx_loans_type');
            
            // Index untuk application date queries
            // Digunakan di: date range reports, monthly loan applications
            $table->index('application_date', 'idx_loans_application_date');
            
            // Index untuk disbursement date queries
            // Digunakan di: disbursement reports, cash flow analysis
            $table->index('disbursement_date', 'idx_loans_disbursement_date');
            
            // Composite index untuk status dan application date
            // Digunakan di: pending loans sorted by date
            $table->index(['status', 'application_date'], 'idx_loans_status_app_date');
            
            // Composite index untuk cooperative dan disbursement date
            // Digunakan di: cooperative cash flow reports
            $table->index(['cooperative_id', 'disbursement_date'], 'idx_loans_coop_disbursement');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex('idx_loans_coop_status');
            $table->dropIndex('idx_loans_member_status');
            $table->dropIndex('idx_loans_coop_member');
            $table->dropIndex('idx_loans_type');
            $table->dropIndex('idx_loans_application_date');
            $table->dropIndex('idx_loans_disbursement_date');
            $table->dropIndex('idx_loans_status_app_date');
            $table->dropIndex('idx_loans_coop_disbursement');
        });
    }
};

