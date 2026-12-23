<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rat_agenda_items', function (Blueprint $table): void {
            $table->string('voting_status', 10)->nullable()->after('decided_by');
            $table->timestamp('voting_opened_at')->nullable()->after('voting_status');
            $table->timestamp('voting_closed_at')->nullable()->after('voting_opened_at');
            $table->unsignedInteger('ballots_for')->default(0)->after('voting_closed_at');
            $table->unsignedInteger('ballots_against')->default(0)->after('ballots_for');
            $table->unsignedInteger('ballots_abstain')->default(0)->after('ballots_against');
        });
    }

    public function down(): void
    {
        Schema::table('rat_agenda_items', function (Blueprint $table): void {
            $table->dropColumn(['voting_status', 'voting_opened_at', 'voting_closed_at', 'ballots_for', 'ballots_against', 'ballots_abstain']);
        });
    }
};
