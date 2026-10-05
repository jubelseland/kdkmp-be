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
        Schema::table('cooperative_monitoring_findings', function (Blueprint $table) {
            $table->string('evidence_path')->nullable()->after('completed_by');
            $table->string('evidence_original_name')->nullable()->after('evidence_path');
            $table->text('evidence_notes')->nullable()->after('evidence_original_name');
            $table->timestamp('evidence_uploaded_at')->nullable()->after('evidence_notes');
            $table->unsignedBigInteger('evidence_uploaded_by')->nullable()->after('evidence_uploaded_at');

            $table->foreign('evidence_uploaded_by', 'coop_mon_findings_evidence_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperative_monitoring_findings', function (Blueprint $table) {
            $table->dropForeign('coop_mon_findings_evidence_by_fk');
            $table->dropColumn([
                'evidence_path',
                'evidence_original_name',
                'evidence_notes',
                'evidence_uploaded_at',
                'evidence_uploaded_by',
            ]);
        });
    }
};
