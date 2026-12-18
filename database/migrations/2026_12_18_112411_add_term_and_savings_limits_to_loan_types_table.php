<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_term_months')->nullable(); // Tenor minimum (null = tanpa batas khusus)
            $table->unsignedSmallInteger('max_term_months')->nullable(); // Tenor maksimum (null = tanpa batas khusus)
            $table->decimal('max_savings_multiplier', 8, 2)->nullable(); // Plafon = kelipatan total simpanan anggota (null = nonaktif)
        });
    }

    public function down(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->dropColumn(['min_term_months', 'max_term_months', 'max_savings_multiplier']);
        });
    }
};
