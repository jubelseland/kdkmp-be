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
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->string('assignment_letter_number')->nullable()->after('visit_date')
                ->comment('No. Surat Perintah / SP monev');
            $table->date('lhp_date')->nullable()->after('assignment_letter_number')
                ->comment('Tanggal LHP terbit');
            $table->date('follow_up_due_at')->nullable()->after('lhp_date')
                ->comment('Batas tindak lanjut = lhp_date + 90 hari');
            $table->json('attendees')->nullable()->after('officer_name')
                ->comment('Pengurus/pengawas hadir: [{name, role}]');
            $table->json('monev_team')->nullable()->after('attendees')
                ->comment('Tim monev: [{name}] max 4');
            $table->string('pad_number')->nullable()->after('monev_team');
            $table->string('business_license_number')->nullable()->after('pad_number')
                ->comment('Izin usaha simpan pinjam / sejenis');
            $table->string('cooperative_form')->nullable()->after('business_license_number')
                ->comment('Bentuk koperasi (snapshot kunjungan)');
            $table->string('cooperative_kind')->nullable()->after('cooperative_form')
                ->comment('Jenis koperasi (snapshot kunjungan)');
            $table->string('npwp', 32)->nullable()->after('cooperative_kind');
            $table->unsignedTinyInteger('branch_count')->nullable()->after('npwp');
            $table->unsignedInteger('members_male')->nullable()->after('branch_count');
            $table->unsignedInteger('members_female')->nullable()->after('members_male');
            $table->string('bank_account_number')->nullable()->after('members_female');
            $table->decimal('shu_override', 18, 2)->nullable()->after('capital_override')
                ->comment('SHU hasil kunjungan (manual)');
            $table->json('findings')->nullable()->after('shu_override')
                ->comment('Temuan & rekomendasi: [{aspect, finding, recommendation}]');

            $table->index('follow_up_due_at', 'coop_monitorings_follow_up_due_idx');
            $table->index('lhp_date', 'coop_monitorings_lhp_date_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperative_monitorings', function (Blueprint $table) {
            $table->dropIndex('coop_monitorings_follow_up_due_idx');
            $table->dropIndex('coop_monitorings_lhp_date_idx');
            $table->dropColumn([
                'assignment_letter_number',
                'lhp_date',
                'follow_up_due_at',
                'attendees',
                'monev_team',
                'pad_number',
                'business_license_number',
                'cooperative_form',
                'cooperative_kind',
                'npwp',
                'branch_count',
                'members_male',
                'members_female',
                'bank_account_number',
                'shu_override',
                'findings',
            ]);
        });
    }
};
