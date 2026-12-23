<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rat_meeting_attendees', function (Blueprint $table): void {
            $table->string('rsvp', 20)->nullable()->after('status');
            $table->timestamp('rsvp_at')->nullable()->after('rsvp');
        });
    }

    public function down(): void
    {
        Schema::table('rat_meeting_attendees', function (Blueprint $table): void {
            $table->dropColumn(['rsvp', 'rsvp_at']);
        });
    }
};
