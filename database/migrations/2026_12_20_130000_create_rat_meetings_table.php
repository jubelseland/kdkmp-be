<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rat_meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->foreignId('shu_period_id')->nullable()->constrained('shu_periods')->nullOnDelete();
            $table->string('meeting_type', 20)->default('tahunan');
            $table->string('mode', 20)->default('tatap_muka');
            $table->string('title');
            $table->dateTime('scheduled_at');
            $table->string('location')->nullable();
            $table->string('online_url')->nullable();
            $table->string('board_report_path')->nullable();
            $table->string('supervisor_report_path')->nullable();
            $table->string('work_plan_path')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('announced_at')->nullable();
            $table->foreignId('announced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['cooperative_id', 'fiscal_year']);
            $table->index(['cooperative_id', 'status']);
        });

        Schema::create('rat_meeting_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rat_meeting_id')->constrained()->cascadeOnDelete();
            $table->string('material_type', 40);
            $table->string('title');
            $table->json('payload');
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['rat_meeting_id', 'material_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rat_meeting_materials');
        Schema::dropIfExists('rat_meetings');
    }
};
