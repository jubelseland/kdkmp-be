<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('program_obligations', function (Blueprint $table) {
      // Drop unique constraint that doesn't account for soft deletes
      $table->dropUnique('prog_oblig_unique_period');
    });

    // Note: Application-level validation should be added to prevent duplicates
    // while properly ignoring soft-deleted records
  }

  public function down(): void
  {
    Schema::table('program_obligations', function (Blueprint $table) {
      $table->unique(['program_account_id', 'period_year', 'period_month'], 'prog_oblig_unique_period');
    });
  }
};
