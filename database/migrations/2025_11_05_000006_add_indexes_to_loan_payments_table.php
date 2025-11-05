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
        Schema::table('loan_payments', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: payment list, pending confirmations, admin dashboard
            $table->index(['cooperative_id', 'status'], 'idx_loan_payments_coop_status');
            
            // Composite index untuk query payments by loan dan status
            // Digunakan di: loan payment history, pending payments per loan
            $table->index(['loan_id', 'status'], 'idx_loan_payments_loan_status');
            
            // Index untuk loan_id queries
            // Digunakan di: payment history per loan
            $table->index('loan_id', 'idx_loan_payments_loan');
            
            // Index untuk loan_schedule_id queries
            // Digunakan di: payment tracking per schedule
            $table->index('loan_schedule_id', 'idx_loan_payments_schedule');
            
            // Index untuk payment_date queries
            // Digunakan di: date range reports, monthly statements
            $table->index('payment_date', 'idx_loan_payments_payment_date');
            
            // Index untuk processed_by queries
            // Digunakan di: admin activity reports
            $table->index('processed_by', 'idx_loan_payments_processed_by');
            
            // Composite index untuk cooperative dan payment date
            // Digunakan di: cooperative payment reports
            $table->index(['cooperative_id', 'payment_date'], 'idx_loan_payments_coop_date');
            
            // Composite index untuk loan dan payment date
            // Digunakan di: loan payment timeline
            $table->index(['loan_id', 'payment_date'], 'idx_loan_payments_loan_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->dropIndex('idx_loan_payments_coop_status');
            $table->dropIndex('idx_loan_payments_loan_status');
            $table->dropIndex('idx_loan_payments_loan');
            $table->dropIndex('idx_loan_payments_schedule');
            $table->dropIndex('idx_loan_payments_payment_date');
            $table->dropIndex('idx_loan_payments_processed_by');
            $table->dropIndex('idx_loan_payments_coop_date');
            $table->dropIndex('idx_loan_payments_loan_date');
        });
    }
};

