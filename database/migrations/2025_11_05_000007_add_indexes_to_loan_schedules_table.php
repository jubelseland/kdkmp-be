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
        Schema::table('loan_schedules', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: schedule list, overdue schedules, admin dashboard
            $table->index(['cooperative_id', 'status'], 'idx_loan_schedules_coop_status');
            
            // Composite index untuk query schedules by loan dan status
            // Digunakan di: loan schedule tracking, pending schedules per loan
            $table->index(['loan_id', 'status'], 'idx_loan_schedules_loan_status');
            
            // Index untuk loan_id queries
            // Digunakan di: schedule list per loan
            $table->index('loan_id', 'idx_loan_schedules_loan');
            
            // Composite index untuk loan dan installment number
            // Digunakan di: finding specific installment, schedule ordering
            $table->index(['loan_id', 'installment_number'], 'idx_loan_schedules_loan_installment');
            
            // Index untuk due_date queries
            // Digunakan di: upcoming payments, overdue detection
            $table->index('due_date', 'idx_loan_schedules_due_date');
            
            // Composite index untuk status dan due_date
            // Digunakan di: overdue schedule queries, payment reminders
            $table->index(['status', 'due_date'], 'idx_loan_schedules_status_due');
            
            // Composite index untuk cooperative dan due_date
            // Digunakan di: cooperative payment calendar
            $table->index(['cooperative_id', 'due_date'], 'idx_loan_schedules_coop_due');
            
            // Index untuk status queries
            // Digunakan di: filtering by payment status
            $table->index('status', 'idx_loan_schedules_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loan_schedules', function (Blueprint $table) {
            $table->dropIndex('idx_loan_schedules_coop_status');
            $table->dropIndex('idx_loan_schedules_loan_status');
            $table->dropIndex('idx_loan_schedules_loan');
            $table->dropIndex('idx_loan_schedules_loan_installment');
            $table->dropIndex('idx_loan_schedules_due_date');
            $table->dropIndex('idx_loan_schedules_status_due');
            $table->dropIndex('idx_loan_schedules_coop_due');
            $table->dropIndex('idx_loan_schedules_status');
        });
    }
};

