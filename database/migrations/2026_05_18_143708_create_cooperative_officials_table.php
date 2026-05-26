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
        Schema::create('cooperative_officials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('nik', 20);
            $table->string('name');
            $table->string('npwp', 30)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('board_role', 20);
            $table->string('position');
            $table->string('gender', 20)->nullable();
            $table->timestamp('synced_from_simkopdes_at')->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'nik', 'board_role'], 'cooperative_officials_coop_nik_role_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cooperative_officials');
    }
};
