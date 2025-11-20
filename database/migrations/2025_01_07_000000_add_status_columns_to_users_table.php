<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->string('status')->default('pending')->after('password');
      $table->foreignId('approved_by')->nullable()->after('status')->constrained('users');
      $table->timestamp('approved_at')->nullable()->after('approved_by');
    });

    DB::table('users')->update([
      'status' => 'approved',
      'approved_at' => Carbon::now(),
    ]);
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->dropConstrainedForeignId('approved_by');
      $table->dropColumn(['status', 'approved_at']);
    });
  }
};
