<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    // 1. Saving Transactions
    Schema::table('saving_transactions', function (Blueprint $table) {
      $table->dropUnique(['reference_number']);
      $table->unique(['cooperative_id', 'reference_number'], 'saving_transactions_coop_ref_unique');
    });

    // 2. Saving Withdrawals
    Schema::table('saving_withdrawals', function (Blueprint $table) {
      $table->dropUnique(['bank_reference_number']);
      $table->unique(['cooperative_id', 'bank_reference_number'], 'saving_withdrawals_coop_ref_unique');
    });

    // 3. Member Resignations
    Schema::table('member_resignations', function (Blueprint $table) {
      $table->dropUnique(['resignation_number']);
      $table->unique(['cooperative_id', 'resignation_number'], 'member_resignations_coop_ref_unique');
    });

    // 4. Courier Withdrawals
    Schema::table('courier_withdrawals', function (Blueprint $table) {
      $table->dropUnique(['withdrawal_number']);
      $table->unique(['cooperative_id', 'withdrawal_number'], 'courier_withdrawals_coop_ref_unique');
    });

    // 5. Inventories
    Schema::table('inventories', function (Blueprint $table) {
      $table->dropUnique(['reference_number']);
      $table->unique(['cooperative_id', 'reference_number'], 'inventories_coop_ref_unique');
    });
  }

  public function down(): void
  {
    Schema::table('saving_transactions', function (Blueprint $table) {
      $table->dropUnique('saving_transactions_coop_ref_unique');
      $table->unique(['reference_number']);
    });

    Schema::table('saving_withdrawals', function (Blueprint $table) {
      $table->dropUnique('saving_withdrawals_coop_ref_unique');
      $table->unique(['bank_reference_number']);
    });

    Schema::table('member_resignations', function (Blueprint $table) {
      $table->dropUnique('member_resignations_coop_ref_unique');
      $table->unique(['resignation_number']);
    });

    Schema::table('courier_withdrawals', function (Blueprint $table) {
      $table->dropUnique('courier_withdrawals_coop_ref_unique');
      $table->unique(['withdrawal_number']);
    });

    Schema::table('inventories', function (Blueprint $table) {
      $table->dropUnique('inventories_coop_ref_unique');
      $table->unique(['reference_number']);
    });
  }
};
