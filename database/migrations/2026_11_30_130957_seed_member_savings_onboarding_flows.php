<?php

use Database\Seeders\MemberSavingsOnboardingSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Memasang panduan "Anggota & Simpanan" saat deploy, karena server hanya menjalankan
 * `migrate`, bukan `db:seed`. Setelah terpasang, isinya dikelola Dinas lewat panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new MemberSavingsOnboardingSeeder)->run();
    }

    public function down(): void
    {
        MemberSavingsOnboardingSeeder::remove();
    }
};
