<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shu_migration_contributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->decimal('trade_amount', 15, 2)->default(0);
            $table->decimal('loan_interest_amount', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['member_id', 'period_year']);
            $table->index(['cooperative_id', 'period_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shu_migration_contributions');
    }
};
