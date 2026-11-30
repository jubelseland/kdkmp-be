<?php

use App\Filament\Navigation\CooperativeMenu;
use Database\Seeders\CooperativeOnboardingSeeder;
use Illuminate\Database\Migrations\Migration;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingFlow;

/**
 * Memasang panduan "Persiapan Koperasi" saat deploy, karena server hanya menjalankan
 * `migrate`, bukan `db:seed`. Setelah terpasang, isinya dikelola Dinas lewat panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new CooperativeOnboardingSeeder)->run();
    }

    public function down(): void
    {
        $keys = array_map(CooperativeOnboardingSeeder::flowKey(...), CooperativeMenu::PANELS);

        // Hapus lewat model agar langkahnya ikut terhapus (cascade) dan cache panduan dibersihkan.
        OnboardingFlow::query()->whereIn('key', $keys)->get()->each->delete();
    }
};
