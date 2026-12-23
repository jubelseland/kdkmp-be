<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rat_agenda_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rat_meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('order')->default(0);
            $table->string('code', 40)->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('requires_decision')->default(false);
            $table->boolean('is_special_decision')->default(false);
            $table->decimal('special_threshold_percentage', 5, 2)->nullable();
            $table->string('decision_method', 20)->nullable();
            $table->unsignedInteger('present_count')->nullable();
            $table->unsignedInteger('votes_for')->nullable();
            $table->unsignedInteger('votes_against')->nullable();
            $table->unsignedInteger('votes_abstain')->nullable();
            $table->string('result', 20)->nullable();
            $table->text('minutes')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['rat_meeting_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rat_agenda_items');
    }
};
