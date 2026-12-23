<?php

namespace App\Support;

use App\Livewire\Actions\Logout;
use Filament\Facades\Filament;
use Filament\Panel;

/**
 * Tautan ke panel lain harus memuat halaman penuh, bukan lewat SPA: Livewire mempertahankan
 * stylesheet dan variabel warna panel sebelumnya, sehingga warnanya terbawa ke panel tujuan.
 */
final class PanelSpaExceptions
{
    /**
     * Pola URL semua panel selain panel yang diberikan.
     *
     * @return array<int, string>
     */
    public static function for(string $panelId): array
    {
        return collect(Filament::getPanels())
            ->reject(fn (Panel $panel): bool => $panel->getId() === $panelId)
            ->flatMap(function (Panel $panel): array {
                $url = url($panel->getPath());

                return [$url, "{$url}/*", "{$url}?*"];
            })
            // Logo panel menuju beranda publik, yang juga harus dimuat penuh.
            ->push(Logout::homeUrlWithTrailingSlash(), rtrim(Logout::homeUrlWithTrailingSlash(), '/'))
            ->values()
            ->all();
    }
}
