<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_interest_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->decimal('total_gross', 15, 2);
            $table->decimal('total_tax', 15, 2);
            $table->decimal('total_net', 15, 2);
            $table->json('details');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Satu bulan hanya boleh diproses sekali.
            $table->unique(['cooperative_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_interest_runs');
    }
};
