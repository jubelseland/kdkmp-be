<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('program_transactions', function (Blueprint $table) {
      // Drop global unique constraint
      $table->dropUnique(['reference_number']);

      // Add composite unique constraint (per cooperative)
      $table->unique(['cooperative_id', 'reference_number'], 'program_transactions_coop_ref_unique');
    });
  }

  public function down(): void
  {
    Schema::table('program_transactions', function (Blueprint $table) {
      $table->dropUnique('program_transactions_coop_ref_unique');
      $table->unique(['reference_number']);
    });
  }
};
