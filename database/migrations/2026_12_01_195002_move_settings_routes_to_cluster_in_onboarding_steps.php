<?php

use App\Filament\Navigation\CooperativeMenu;
use Illuminate\Database\Migrations\Migration;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingStep;

/**
 * Halaman setelan pindah ke cluster Pengaturan sehingga nama rutenya berubah. Panduan onboarding
 * menyimpan nama rute di database, jadi langkah yang sudah ada disesuaikan tanpa menimpa isi lain
 * yang mungkin sudah diubah lewat panel.
 */
return new class extends Migration
{
    private const SLUGS = [
        'saving-types',
        'loan-types',
        'payment-methods',
        'chart-of-accounts',
        'shu-allocation-types',
        'shu-allocation-settings',
        'delivery-settings',
    ];

    public function up(): void
    {
        $this->rename('resources', 'configuration.resources');
    }

    public function down(): void
    {
        $this->rename('configuration.resources', 'resources');
    }

    private function rename(string $from, string $to): void
    {
        $routes = [];

        foreach (CooperativeMenu::PANELS as $panel) {
            foreach (self::SLUGS as $slug) {
                $routes["filament.{$panel}.{$from}.{$slug}."] = "filament.{$panel}.{$to}.{$slug}.";
            }
        }

        // Lewat model agar cache definisi panduan ikut dibersihkan.
        OnboardingStep::query()->get()->each(function (OnboardingStep $step) use ($routes): void {
            if ($step->cta_route !== null) {
                $step->cta_route = strtr($step->cta_route, $routes);
            }

            if ($step->tour_steps !== null) {
                $step->tour_steps = array_map(
                    fn (array $stop): array => isset($stop['route'])
                        ? [...$stop, 'route' => strtr($stop['route'], $routes)]
                        : $stop,
                    $step->tour_steps,
                );
            }

            if ($step->isDirty()) {
                $step->save();
            }
        });
    }
};
