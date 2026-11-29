<?php

namespace App\Support;

/**
 * Susunan menu pindah panel. Ubah kelompok, urutan, nama, dan ikon di sini.
 */
class PanelSwitchMenu
{
    /**
     * Judul kelompok => [id panel => [nama, ikon]], sesuai urutan tampil.
     *
     * @var array<string, array<string, array{label: string, icon: string}>>
     */
    private const GROUPS = [
        'Pimpinan' => [
            'pimpinan' => ['label' => 'Dashboard Pimpinan', 'icon' => 'heroicon-o-chart-bar'],
        ],
        'Dinas' => [
            'superadmin' => ['label' => 'Dinas · KDKMP', 'icon' => 'heroicon-o-building-library'],
            'superadmin-umum' => ['label' => 'Dinas · Koperasi Eksisting', 'icon' => 'heroicon-o-building-library'],
        ],
        'Koperasi' => [
            'admin' => ['label' => 'Koperasi · KDKMP', 'icon' => 'heroicon-o-building-storefront'],
            'koperasi' => ['label' => 'Koperasi · Eksisting', 'icon' => 'heroicon-o-building-storefront'],
        ],
        'Sistem' => [
            'ops' => ['label' => 'Ops', 'icon' => 'heroicon-o-wrench-screwdriver'],
        ],
    ];

    /**
     * Urutkan id panel menurut menu. Panel yang belum terdaftar diletakkan di akhir.
     *
     * @param  array<int, string>  $panelIds
     * @return array<int, string>
     */
    public static function sort(array $panelIds): array
    {
        $known = array_keys(array_merge(...array_values(self::GROUPS)));

        return array_values([
            ...array_intersect($known, $panelIds),
            ...array_diff($panelIds, $known),
        ]);
    }

    /**
     * Kelompokkan panel yang boleh diakses; kelompok tanpa panel tidak ditampilkan.
     *
     * @param  array<string, string|null>  $panels  id panel => URL
     * @return array<string, array<string, string|null>>
     */
    public static function group(array $panels): array
    {
        $groups = [];

        foreach (self::GROUPS as $heading => $items) {
            foreach (array_keys($items) as $id) {
                if (array_key_exists($id, $panels)) {
                    $groups[$heading][$id] = $panels[$id];
                    unset($panels[$id]);
                }
            }
        }

        if ($panels !== []) {
            $groups['Lainnya'] = $panels;
        }

        return $groups;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array_map(fn (array $item): string => $item['label'], array_merge(...array_values(self::GROUPS)));
    }

    /**
     * @return array<string, string>
     */
    public static function icons(): array
    {
        return array_map(fn (array $item): string => $item['icon'], array_merge(...array_values(self::GROUPS)));
    }
}
