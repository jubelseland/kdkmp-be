<?php

namespace App\Filament\Concerns;

use App\Filament\Navigation\CooperativeMenu;
use Filament\Facades\Filament;

/**
 * Untuk data milik platform (dipakai bersama semua koperasi) yang dikelola di panel Dinas.
 *
 * Di panel pengelola koperasi menunya hilang dan alamatnya ditolak, termasuk untuk superadmin
 * yang melewati pengecekan izin. Di panel lain aturan akses biasa tetap berlaku.
 */
trait HiddenFromCooperativePanels
{
    public static function canAccess(): bool
    {
        if (in_array(Filament::getCurrentPanel()?->getId(), CooperativeMenu::PANELS, true)) {
            return false;
        }

        return parent::canAccess();
    }
}
