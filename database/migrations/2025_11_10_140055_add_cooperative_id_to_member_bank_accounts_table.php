<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            // Add cooperative_id column
            $table->foreignId('cooperative_id')->after('id')->nullable()->constrained()->cascadeOnDelete();
        });

        // Populate cooperative_id from member relationship
        DB::statement('
            UPDATE member_bank_accounts mba
            INNER JOIN members m ON mba.member_id = m.id
            SET mba.cooperative_id = m.cooperative_id
        ');

        // Make cooperative_id NOT NULL after populating data
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            $table->foreignId('cooperative_id')->nullable(false)->change();
        });

        // Add composite unique constraint: cooperative_id + account_number + bank_name
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            $table->unique(['cooperative_id', 'account_number', 'bank_name'], 'uniq_member_bank_account_per_coop');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            // Drop unique constraint first
            $table->dropUnique('uniq_member_bank_account_per_coop');

            // Drop foreign key and column
            $table->dropForeign(['cooperative_id']);
            $table->dropColumn('cooperative_id');
        });
    }
};
