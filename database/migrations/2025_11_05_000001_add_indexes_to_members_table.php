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
        Schema::table('members', function (Blueprint $table) {
            // Composite index untuk query filtering by cooperative dan status
            // Digunakan di: member list, active members, dll
            $table->index(['cooperative_id', 'membership_status'], 'idx_members_coop_status');
            
            // Composite index untuk query member by cooperative dan user
            // Digunakan di: API authentication, member profile
            $table->index(['cooperative_id', 'user_id'], 'idx_members_coop_user');
            
            // Index untuk search by phone number
            // Digunakan di: member search, verification
            $table->index('phone', 'idx_members_phone');
            
            // Index untuk search by NIK
            // Digunakan di: member verification, duplicate check
            $table->index('nik', 'idx_members_nik');
            
            // Index untuk join date queries
            // Digunakan di: reports, member statistics
            $table->index('join_date', 'idx_members_join_date');
            
            // Index untuk full name search (untuk LIKE queries)
            // Note: Untuk full-text search yang lebih baik, pertimbangkan Laravel Scout
            $table->index('full_name', 'idx_members_full_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropIndex('idx_members_coop_status');
            $table->dropIndex('idx_members_coop_user');
            $table->dropIndex('idx_members_phone');
            $table->dropIndex('idx_members_nik');
            $table->dropIndex('idx_members_join_date');
            $table->dropIndex('idx_members_full_name');
        });
    }
};

