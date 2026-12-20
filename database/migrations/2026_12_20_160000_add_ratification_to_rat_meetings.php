<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rat_meetings', function (Blueprint $table): void {
            $table->timestamp('ratified_at')->nullable()->after('started_by');
            $table->foreignId('ratified_by')->nullable()->after('ratified_at')->constrained('users')->nullOnDelete();
            $table->date('meeting_date')->nullable()->after('ratified_by');
            $table->string('chairperson_name')->nullable()->after('meeting_date');
            $table->string('secretary_name')->nullable()->after('chairperson_name');
            $table->json('ratification_outcome')->nullable()->after('secretary_name');
        });
    }

    public function down(): void
    {
        Schema::table('rat_meetings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ratified_by');
            $table->dropColumn(['ratified_at', 'meeting_date', 'chairperson_name', 'secretary_name', 'ratification_outcome']);
        });
    }
};
