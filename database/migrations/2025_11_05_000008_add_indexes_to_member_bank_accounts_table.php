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
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            // Index untuk member_id queries
            // Digunakan di: member bank account list
            $table->index('member_id', 'idx_member_bank_accounts_member');
            
            // Composite index untuk member dan is_active
            // Digunakan di: active bank accounts per member
            $table->index(['member_id', 'is_active'], 'idx_member_bank_accounts_member_active');
            
            // Composite index untuk member dan is_primary
            // Digunakan di: finding primary bank account per member
            $table->index(['member_id', 'is_primary'], 'idx_member_bank_accounts_member_primary');
            
            // Index untuk is_active queries
            // Digunakan di: filtering active accounts
            $table->index('is_active', 'idx_member_bank_accounts_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_bank_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_member_bank_accounts_member');
            $table->dropIndex('idx_member_bank_accounts_member_active');
            $table->dropIndex('idx_member_bank_accounts_member_primary');
            $table->dropIndex('idx_member_bank_accounts_active');
        });
    }
};

