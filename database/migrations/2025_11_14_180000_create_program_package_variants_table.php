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
    Schema::create('program_package_variants', function (Blueprint $table) {
      $table->id();
      $table->foreignId('program_package_id')->constrained('program_packages')->cascadeOnDelete();
      $table->string('name');
      $table->decimal('price', 15, 2);
      $table->timestamps();

      $table->index('program_package_id');
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('program_package_variants');
  }
};
