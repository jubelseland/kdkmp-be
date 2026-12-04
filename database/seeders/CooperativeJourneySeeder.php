<?php

namespace Database\Seeders;

use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Navigation\CooperativeSettings;
use Filament\Facades\Filament;
use Illuminate\Database\Seeder;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingFlow;

/**
 * Dasar seeder panduan onboarding untuk panel pengelola koperasi.
 *
 * Satu flow per panel karena tujuan langkah disimpan sebagai nama rute Filament,
 * dan nama rute memuat id panel (filament.koperasi.* vs filament.admin.*).
 * Aman dijalankan berulang: flow dan langkah diperbarui berdasarkan kuncinya.
 */
abstract class CooperativeJourneySeeder extends Seeder
{
    public const FLOW_KEY_PREFIX = '';

    /**
     * Atribut flow selain kunci dan panel: judul, deskripsi, ikon, urutan.
     *
     * @return array<string, mixed>
     */
    abstract protected function flowAttributes(): array;

    /**
     * Langkah berurutan untuk satu panel.
     *
     * @return array<int, array<string, mixed>>
     */
    abstract protected function steps(string $panelId): array;

    public function run(): void
    {
        foreach (CooperativeMenu::PANELS as $panelId) {
            $this->seedFlow($panelId);
        }
    }

    public static function flowKey(string $panelId): string
    {
        return static::FLOW_KEY_PREFIX.'-'.$panelId;
    }

    /**
     * Hapus flow ini di semua panel; langkahnya ikut terhapus (cascade).
     */
    public static function remove(): void
    {
        $keys = array_map(static::flowKey(...), CooperativeMenu::PANELS);

        // Lewat model agar cache definisi panduan ikut dibersihkan.
        OnboardingFlow::query()->whereIn('key', $keys)->get()->each->delete();
    }

    protected function resourceRoute(string $panelId, string $resource): string
    {
        // Halaman setelan berada di dalam cluster Pengaturan, yang menambah awalan nama rute.
        $setting = collect(CooperativeSettings::classes())
            ->first(fn (string $class): bool => $class::getSlug() === $resource);

        if ($setting) {
            return $setting::getRouteBaseName(Filament::getPanel($panelId)).'.index';
        }

        return "filament.{$panelId}.resources.{$resource}.index";
    }

    /**
     * Tahap tur yang memperkenalkan tabel sebuah halaman daftar.
     *
     * Yang disorot kepala tabel (judul dan toolbar), bukan seluruh tabel: tabel panjang lebih
     * tinggi dari layar, sehingga popover tidak muat di atas, bawah, atau samping dan terdorong
     * ke pojok menutupi sidebar. Baris judul kolom juga tidak dipakai karena di layar sempit
     * lebih lebar dari wadahnya, dan tur akan menggeser tabel ke samping untuk memusatkannya.
     *
     * @param  array<string, string>  $title
     * @param  array<string, string>  $body
     * @return array<string, mixed>
     */
    protected function tableTourStop(string $route, array $title, array $body): array
    {
        return [
            'route' => $route,
            'target' => 'custom',
            'selector' => '.fi-ta-header-ctn',
            'title' => $title,
            'body' => $body,
            'placement' => 'bottom',
        ];
    }

    private function seedFlow(string $panelId): void
    {
        $flow = OnboardingFlow::query()->updateOrCreate(
            ['key' => static::flowKey($panelId)],
            [
                'is_active' => true,
                'is_dismissible' => true,
                ...$this->flowAttributes(),
                'panel_id' => $panelId,
            ],
        );

        foreach ($this->steps($panelId) as $order => $step) {
            $flow->steps()->updateOrCreate(
                ['key' => $step['key']],
                [...$step, 'sort_order' => $order, 'is_active' => true],
            );
        }
    }
}
