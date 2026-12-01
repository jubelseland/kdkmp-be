<?php

use Database\Seeders\StorePosOnboardingSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Memasang panduan "Toko & Kasir" saat deploy, karena server hanya menjalankan
 * `migrate`, bukan `db:seed`. Setelah terpasang, isinya dikelola Dinas lewat panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new StorePosOnboardingSeeder)->run();
    }

    public function down(): void
    {
        StorePosOnboardingSeeder::remove();
    }
};
