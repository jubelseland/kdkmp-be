<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Change unique constraints from global to composite (cooperative_id + field) for multi-tenant safety
     * This prevents duplicate entry errors when different cooperatives use the same auto-generated numbers
     */
    public function up(): void
    {
        // Helper function to safely drop unique constraint
        $safeDropUnique = function ($table, $column) {
            try {
                DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$column}`");
            } catch (\Exception $e) {
                // Index might not exist or have different name, continue
            }
        };

        // 1. journal_entries.journal_number
        $safeDropUnique('journal_entries', 'journal_number');
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'journal_number'], 'journal_entries_coop_journal_number_unique');
        });

        // SKIP: saving_accounts - Already has composite unique from 2025_11_10_135850 migration

        // 2. saving_transactions.reference_number
        $safeDropUnique('saving_transactions', 'reference_number');
        Schema::table('saving_transactions', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'reference_number'], 'saving_transactions_coop_reference_unique');
        });

        // 3. saving_withdrawals.bank_reference_number
        $safeDropUnique('saving_withdrawals', 'bank_reference_number');
        Schema::table('saving_withdrawals', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'bank_reference_number'], 'saving_withdrawals_coop_bank_ref_unique');
        });

        // 4. loans.loan_number
        $safeDropUnique('loans', 'loan_number');
        Schema::table('loans', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'loan_number'], 'loans_coop_loan_number_unique');
        });

        // 5. loan_payments.reference_number
        $safeDropUnique('loan_payments', 'reference_number');
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'reference_number'], 'loan_payments_coop_reference_unique');
        });

        // 6. orders.order_number
        $safeDropUnique('orders', 'order_number');
        Schema::table('orders', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'order_number'], 'orders_coop_order_number_unique');
        });

        // 7. orders.tracking_number
        $safeDropUnique('orders', 'tracking_number');
        Schema::table('orders', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'tracking_number'], 'orders_coop_tracking_number_unique');
        });

        // 8. member_resignations.resignation_number
        $safeDropUnique('member_resignations', 'resignation_number');
        Schema::table('member_resignations', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'resignation_number'], 'member_resignations_coop_resignation_unique');
        });

        // 9. courier_withdrawals.withdrawal_number
        $safeDropUnique('courier_withdrawals', 'withdrawal_number');
        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'withdrawal_number'], 'courier_withdrawals_coop_withdrawal_unique');
        });

        // 10. program_transactions.reference_number
        $safeDropUnique('program_transactions', 'reference_number');
        Schema::table('program_transactions', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'reference_number'], 'program_transactions_coop_reference_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore original global unique constraints

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropUnique('journal_entries_coop_journal_number_unique');
            $table->unique('journal_number');
        });

        Schema::table('saving_accounts', function (Blueprint $table) {
            $table->dropUnique('saving_accounts_coop_account_number_unique');
            $table->unique('account_number');
        });

        Schema::table('saving_transactions', function (Blueprint $table) {
            $table->dropUnique('saving_transactions_coop_reference_unique');
            $table->unique('reference_number');
        });

        Schema::table('saving_withdrawals', function (Blueprint $table) {
            $table->dropUnique('saving_withdrawals_coop_bank_ref_unique');
            $table->unique('bank_reference_number');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropUnique('loans_coop_loan_number_unique');
            $table->unique('loan_number');
        });

        Schema::table('loan_payments', function (Blueprint $table) {
            $table->dropUnique('loan_payments_coop_reference_unique');
            $table->unique('reference_number');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_coop_order_number_unique');
            $table->unique('order_number');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_coop_tracking_number_unique');
            $table->unique('tracking_number');
        });

        Schema::table('member_resignations', function (Blueprint $table) {
            $table->dropUnique('member_resignations_coop_resignation_unique');
            $table->unique('resignation_number');
        });

        Schema::table('courier_withdrawals', function (Blueprint $table) {
            $table->dropUnique('courier_withdrawals_coop_withdrawal_unique');
            $table->unique('withdrawal_number');
        });

        Schema::table('program_transactions', function (Blueprint $table) {
            $table->dropUnique('program_transactions_coop_reference_unique');
            $table->unique('reference_number');
        });
    }
};
