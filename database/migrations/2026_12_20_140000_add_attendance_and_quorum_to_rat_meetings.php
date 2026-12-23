<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rat_meetings', function (Blueprint $table): void {
            $table->decimal('quorum_percentage', 5, 2)->default(50)->after('online_url');
            $table->decimal('adjourned_quorum_percentage', 5, 2)->nullable()->after('quorum_percentage');
            $table->unsignedTinyInteger('session_number')->default(1)->after('status');
            $table->timestamp('started_at')->nullable()->after('announced_by');
            $table->foreignId('started_by')->nullable()->after('started_at')->constrained('users')->nullOnDelete();
            $table->dateTime('first_session_scheduled_at')->nullable()->after('started_by');
            $table->unsignedInteger('first_session_present_count')->nullable()->after('first_session_scheduled_at');
            $table->timestamp('adjourned_at')->nullable()->after('first_session_present_count');
            $table->text('adjournment_reason')->nullable()->after('adjourned_at');
        });

        Schema::create('rat_meeting_attendees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rat_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('member_number')->nullable();
            $table->string('member_name');
            $table->string('status', 20)->default('invited');
            $table->string('attendance_mode', 20)->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rat_meeting_id', 'member_id']);
            $table->index(['rat_meeting_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rat_meeting_attendees');

        Schema::table('rat_meetings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('started_by');
            $table->dropColumn([
                'quorum_percentage', 'adjourned_quorum_percentage', 'session_number', 'started_at',
                'first_session_scheduled_at', 'first_session_present_count', 'adjourned_at', 'adjournment_reason',
            ]);
        });
    }
};
