<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('loan_payments', function (Blueprint $table) {
      // Drop the existing global unique constraint
      $table->dropUnique(['reference_number']);

      // Add a new composite unique constraint (unique per cooperative)
      $table->unique(['cooperative_id', 'reference_number']);
    });
  }

  public function down(): void
  {
    Schema::table('loan_payments', function (Blueprint $table) {
      $table->dropUnique(['cooperative_id', 'reference_number']);
      $table->unique(['reference_number']);
    });
  }
};
